<?php
// Le regole della partita: moduli e posizioni in campo, Spin e respin, giocatori sceglibili, bonus
// (modificatore della difesa, bonus fisso, capitano), Top 11, e stato() che prepara la risposta per il telefono.
// Lo carica api.php con require: da solo non fa niente.

// Moduli disponibili: difensori-centrocampisti-attaccanti (+ il portiere)
const MODULI = ['3-4-3', '3-5-2', '4-3-3', '4-4-2', '4-5-1', '5-3-2', '5-4-1'];
const OPZIONI_MODULO = 3; // quanti moduli vengono proposti a ogni partita

// Gli 11 posti del modulo: [ruolo P/D/C/A, x %, y %], linea per linea da sinistra a destra
function formazione(string $modulo): array
{
    [$dif, $cen, $att] = array_map('intval', explode('-', $modulo));
    $x = [1 => [50], 2 => [35, 65], 3 => [20, 50, 80], 4 => [13, 37, 63, 87], 5 => [10, 30, 50, 70, 90]];
    $out = [];
    foreach ([['A', $att, 14], ['C', $cen, 42], ['D', $dif, 70]] as [$ruolo, $n, $y]) {
        for ($i = 0; $i < $n; $i++) {
            $esterno = $n >= 3 && ($i === 0 || $i === $n - 1);
            // piccolo sfalsamento per dare profondità: ali più basse, terzini più alti, centrali di centrocampo più bassi
            $dy = $ruolo === 'A' ? ($esterno ? 3 : 0) : ($ruolo === 'D' ? ($esterno ? -3 : 0) : ($esterno ? 0 : 3));
            $out[] = [$ruolo, $x[$n][$i], $y + $dy];
        }
    }
    $out[] = ['P', 50, 89];
    return $out;
}

// I moduli proposti a una partita: OPZIONI_MODULO moduli diversi presi a caso e poi mescolati, così nessun modulo
// esce sempre nello stesso posto (prima erano nell'ordine dell'elenco e il 3-4-3 era sempre il primo)
function moduli_proposti(): array
{
    $opzioni = array_values(array_intersect_key(MODULI, array_flip(array_rand(MODULI, OPZIONI_MODULO))));
    shuffle($opzioni);
    return $opzioni;
}

// $pool = id delle stagioni incluse nel gioco (es. "1,2,3"): se cambia, la partita in corso riparte da zero
function nuova_partita(string $pool): array
{
    return ['pool' => $pool,
            // moduli proposti, fissi per tutta la partita (in ordine casuale)
            'opzioni' => moduli_proposti(),
            'modulo' => null,                                         // scelto dall'utente tra le opzioni
            'formazione' => array_fill(0, 11, null), 'sorteggiata' => null,
            'capitano' => null, // id statistica del capitano, nominato durante il draft (una volta sola)
            'respin' => RESPIN_PER_PARTITA, // respin rimasti nella partita
            'respin_fatti' => [],            // tipi di respin già usati sul sorteggio corrente ('annata', 'squadra')
            'iniziata_id' => null, // id in partite_iniziate (statistiche d'uso), valorizzato alla scelta del modulo
            'gara' => null, // ['giorno' => "2026-10-12", 'tentativo' => 2] se la partita conta per la gara del giorno
            // ['id' => 7, 'partita' => 2, 'con' => "Sara", 'da_battere' => 82.15] se la partita vale per una sfida a un amico
            'sfida' => null,
            'partita_id' => null]; // id in tabella partite, valorizzato quando la formazione è completa e salvata
}

// Alternative per un respin: altre annate in gioco della stessa squadra, oppure altre squadre della stessa annata
function alternative_respin(array $p, string $tipo): array
{
    $s = $p['sorteggiata'];
    if ($tipo === 'annata') {
        $ids = array_map('intval', explode(',', $p['pool']));
        $st = db()->prepare('SELECT DISTINCT stagione_id FROM statistiche WHERE squadra_id = ? AND stagione_id <> ? AND stagione_id IN ('
            . implode(',', array_fill(0, count($ids), '?')) . ')');
        $st->execute(array_merge([$s['squadra'], $s['stagione']], $ids));
    } else {
        $st = db()->prepare('SELECT DISTINCT squadra_id FROM statistiche WHERE stagione_id = ? AND squadra_id <> ?');
        $st->execute([$s['stagione'], $s['squadra']]);
    }
    return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
}

// Respin usabile: c'è un sorteggio in attesa, restano respin, quel tipo non è già stato usato su questo sorteggio
// e c'è almeno un'alternativa (es. il Carpi ha una sola annata)
function respin_possibile(array $p, string $tipo): bool
{
    return $p['sorteggiata'] !== null && $p['respin'] > 0 && !in_array($tipo, $p['respin_fatti'], true)
        && alternative_respin($p, $tipo);
}

// Righe statistiche (giocatore + squadra) indicizzate per id
function carica_statistiche(string $where, array $params): array
{
    $st = db()->prepare(
        'SELECT s.id, s.giocatore_id, g.nome, sq.nome AS squadra, st.codice AS stagione, s.ruolo, s.presenze, s.media_voto, s.fantamedia
         FROM statistiche s JOIN giocatori g ON g.id = s.giocatore_id JOIN squadre sq ON sq.id = s.squadra_id
         JOIN stagioni st ON st.id = s.stagione_id
         WHERE ' . $where . ' ORDER BY s.fantamedia DESC, g.nome');
    $st->execute($params);
    $out = [];
    foreach ($st as $r) {
        $r['media_voto'] = (float) $r['media_voto'];
        $r['fantamedia'] = (float) $r['fantamedia'];
        $out[(int) $r['id']] = $r;
    }
    return $out;
}

function giocatori_in_formazione(array $p): array
{
    $ids = array_values(array_filter($p['formazione']));
    return $ids ? carica_statistiche('s.id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids) : [];
}

function giocatori_sorteggiati(array $p): array
{
    return carica_statistiche('s.stagione_id = ? AND s.squadra_id = ? AND s.presenze >= ?',
        [$p['sorteggiata']['stagione'], $p['sorteggiata']['squadra'], MIN_PRESENZE]);
}

function slot_libero(array $p, string $ruolo): ?int
{
    if ($p['modulo'] === null) {
        return null;
    }
    foreach (formazione($p['modulo']) as $i => $f) {
        if ($f[0] === $ruolo && $p['formazione'][$i] === null) {
            return $i;
        }
    }
    return null;
}

// Sceglibile se c'è un posto libero per il suo ruolo e non è già in formazione (anche con un'altra squadra)
function sceglibile(array $p, array $g, array $in_campo): bool
{
    return slot_libero($p, $g['ruolo']) !== null && !in_array($g['giocatore_id'], array_column($in_campo, 'giocatore_id'));
}

function completa(array $p): bool
{
    return !in_array(null, $p['formazione'], true);
}

// Bonus a fasce: il valore della fascia più alta raggiunta (0 sotto la prima soglia). $centesimi = MV x 100
function bonus_fascia(int $centesimi, array $soglie, array $bonus): int
{
    $out = 0;
    foreach ($soglie as $i => $soglia) {
        if ($centesimi >= (int) round($soglia * 100)) {
            $out = $bonus[$i];
        }
    }
    return $out;
}

// Bonus capitano in base alla sua MV (SOGLIE_CAPITANO / BONUS_CAPITANO in config.php)
function bonus_capitano(float $media_voto): int
{
    return bonus_fascia((int) round($media_voto * 100), SOGLIE_CAPITANO, BONUS_CAPITANO);
}

// Bonus fisso del modulo, sempre: difesa a 3 e difesa a 5 (BONUS_DIFESA_A_3 / BONUS_DIFESA_A_5 in config.php)
function bonus_fisso(?string $modulo): int
{
    $dif = $modulo !== null ? (int) explode('-', $modulo)[0] : 0;
    return $dif === 3 ? BONUS_DIFESA_A_3 : ($dif === 5 ? BONUS_DIFESA_A_5 : 0);
}

// Modificatore difesa: media delle MV di portiere + 3 migliori difensori schierati, troncata a 2 decimali.
// Bonus BONUS_DIFESA dalle soglie SOGLIE_DIFESA (config.php). Vale solo con almeno 4 difensori (moduli 4-x-x e 5-x-x).
// Restituisce null finché non è schierato nessun portiere o difensore.
function modificatore_difesa(array $p, array $in_campo): ?array
{
    $portiere = [];
    $difensori = [];
    foreach (array_filter($p['formazione']) as $id) {
        $centesimi = (int) round($in_campo[$id]['media_voto'] * 100); // interi: niente errori di arrotondamento
        if ($in_campo[$id]['ruolo'] === 'P') {
            $portiere[] = $centesimi;
        } elseif ($in_campo[$id]['ruolo'] === 'D') {
            $difensori[] = $centesimi;
        }
    }
    if (!$portiere && !$difensori) {
        return null;
    }
    rsort($difensori);
    $voti = array_merge($portiere, array_slice($difensori, 0, 3));
    $media = intdiv(array_sum($voti), count($voti)); // in centesimi, troncata
    $bonus = bonus_fascia($media, SOGLIE_DIFESA, BONUS_DIFESA);
    $prossima = null; // prossima soglia da raggiungere, per il suggerimento nel calcolatore
    foreach (SOGLIE_DIFESA as $i => $soglia) {
        if ($media < (int) round($soglia * 100)) {
            $prossima = ['soglia' => $soglia, 'bonus' => BONUS_DIFESA[$i]];
            break;
        }
    }
    $attivo = (int) explode('-', $p['modulo'])[0] >= 4;
    return ['attivo' => $attivo, 'media' => $media / 100, 'bonus' => $attivo ? $bonus : 0, 'prossima' => $prossima,
            'portiere' => count($portiere), 'difensori' => min(3, count($difensori))];
}

// Il giocatore è uno dei Top 11 (config.php)? $stagione nel formato "2015-16" o "2015/16"
function top11(string $nome, string $squadra, string $stagione): bool
{
    if (!defined('TOP_11')) {
        return false;
    }
    $chiave = strtolower($nome . '|' . $squadra . '|' . str_replace('/', '-', $stagione));
    foreach (TOP_11 as $t) {
        if (strtolower(implode('|', $t)) === $chiave) {
            return true;
        }
    }
    return false;
}

// "2015-16" → "2015/16"
function annata(string $codice): string
{
    return str_replace('-', '/', $codice);
}

// $stagione = etichetta delle stagioni in gioco, es. "dal 2015/16 al 2025/26"
function stato(array $p, string $stagione, ?array $utente): array
{
    $in_campo = giocatori_in_formazione($p);
    $slot = [];
    $totale = 0.0;
    foreach ($p['modulo'] !== null ? formazione($p['modulo']) : [] as $i => $f) {
        $g = $p['formazione'][$i] !== null ? $in_campo[$p['formazione'][$i]] : null;
        $totale += $g ? $g['fantamedia'] : 0;
        $slot[] = ['ruolo' => $f[0], 'x' => $f[1], 'y' => $f[2],
                   'giocatore' => $g ? ['nome' => $g['nome'], 'squadra' => $g['squadra'], 'stagione' => annata($g['stagione']),
                                        'media_voto' => $g['media_voto'], 'fantamedia' => $g['fantamedia'],
                                        'capitano' => $p['formazione'][$i] === $p['capitano'],
                                        'top11' => top11($g['nome'], $g['squadra'], $g['stagione'])] : null];
    }
    $capitano = null;
    if ($p['capitano'] !== null && isset($in_campo[$p['capitano']])) {
        $c = $in_campo[$p['capitano']];
        $capitano = ['nome' => $c['nome'], 'media_voto' => $c['media_voto'], 'bonus' => bonus_capitano($c['media_voto'])];
    }
    $modificatore = modificatore_difesa($p, $in_campo);
    $fisso = bonus_fisso($p['modulo']);
    // punteggio = fantamedie + bonus (modificatore provvisorio finché la difesa non è completa)
    $punteggio = $totale + ($modificatore ? $modificatore['bonus'] : 0) + $fisso + ($capitano ? $capitano['bonus'] : 0);

    $sorteggiata = null;
    $puo_sorteggiare = $p['modulo'] !== null && !completa($p);
    if ($p['sorteggiata'] !== null) {
        $lista = [];
        $st = db()->prepare('SELECT nome FROM squadre WHERE id = ?');
        $st->execute([$p['sorteggiata']['squadra']]);
        $nome = $st->fetchColumn(); // letto subito: alcune configurazioni MySQL non accettano altre query con un risultato in sospeso
        $st->closeCursor();
        $st = db()->prepare('SELECT codice FROM stagioni WHERE id = ?');
        $st->execute([$p['sorteggiata']['stagione']]);
        $codice_stagione = $st->fetchColumn();
        $st->closeCursor();
        foreach (giocatori_sorteggiati($p) as $g) {
            $lista[] = ['id' => $g['id'], 'nome' => $g['nome'], 'ruolo' => $g['ruolo'], 'presenze' => (int) $g['presenze'],
                        'media_voto' => $g['media_voto'], 'fantamedia' => $g['fantamedia'],
                        'bonus_capitano' => bonus_capitano($g['media_voto']),
                        'top11' => top11($g['nome'], $g['squadra'], $g['stagione']),
                        'sceglibile' => sceglibile($p, $g, $in_campo)];
        }
        $sorteggiata = ['nome' => $nome, 'stagione' => annata($codice_stagione), 'giocatori' => $lista];
        // caso limite: nessuno sceglibile → si può risorteggiare
        $puo_sorteggiare = !in_array(true, array_column($lista, 'sceglibile'), true);
    }

    // Finché il modulo non è scelto, le opzioni con le posizioni per l'anteprima
    $opzioni = [];
    foreach ($p['modulo'] === null ? $p['opzioni'] : [] as $codice) {
        $opzioni[] = ['codice' => $codice, 'slot' => array_map(function ($f) {
            return ['ruolo' => $f[0], 'x' => $f[1], 'y' => $f[2]];
        }, formazione($codice))];
    }

    $gara = gara($utente, $p); // prima della classifica: chiude le settimane finite, da cui dipendono le "settimane vinte"
    $sfida = sfida($utente, $p);
    return ['utente' => $utente ? $utente['nome'] : null, 'campo' => campo_utente($utente),
            'modulo' => $p['modulo'], 'opzioni' => $opzioni,
            'classifica' => !empty($p['partita_id']) ? classifica($p['partita_id']) : null, 'gara' => $gara,
            'sfida' => $sfida,
            'stagione' => $stagione, 'slot' => $slot, 'totale' => round($totale, 2), 'completa' => completa($p),
            'punteggio' => round($punteggio, 2), 'modificatore' => $modificatore, 'bonus_fisso' => $fisso,
            'capitano' => $capitano,
            // all'ultimo giocatore, se il capitano non è stato nominato, lo diventa per forza
            'capitano_obbligato' => $p['capitano'] === null && count(array_keys($p['formazione'], null, true)) === 1,
            'puo_sorteggiare' => $puo_sorteggiare, 'sorteggiata' => $sorteggiata,
            'respin' => ['rimasti' => $p['respin'], 'annata' => respin_possibile($p, 'annata'),
                         'squadra' => respin_possibile($p, 'squadra')]];
}
