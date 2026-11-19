<?php
// API del gioco. La partita vive nella sessione PHP: il server applica le regole, la pagina si limita a mostrarle.
//   GET  api.php?azione=stato
//   POST azione=avvio (apertura/refresh della pagina: se l'utente è registrato riparte da una partita nuova)
//   POST azione=esci (il telefono dimentica il nome utente: si torna alla registrazione)
//   POST azione=registra&nome=<nome> | azione=modulo&codice=<es. 4-3-3> | azione=sorteggia
//        azione=respin&tipo=annata|squadra | azione=scegli&id=<id statistica>[&capitano=1] | azione=nuova
//   GET  api.php?azione=rosa&id=<id partita> (rosa di una partita della classifica)
//   GET  api.php?azione=classifica (top 10 di sempre, record dell'utente e gara del giorno e della settimana,
//        consultabili in qualsiasi momento)
//   Sfida a un amico: GET azione=sfida_info&codice=<codice> (cosa c'è dietro un codice o un link, anche da non registrati)
//        POST azione=sfida_crea | sfida_accetta&codice= | sfida_rifiuta&codice= | sfida_lascia | sfida_rivincita&id= | sfida_visto&id=
//        POST azione=registra&nome=<nome>&sfida=<codice> registra chi arriva dal link di una sfida e lo fa entrare nella sfida
require __DIR__ . '/inc/db.php';

// Moduli disponibili: difensori-centrocampisti-attaccanti (+ il portiere)
const MODULI = ['3-4-3', '3-5-2', '4-3-3', '4-4-2', '4-5-1', '5-3-2', '5-4-1'];
const OPZIONI_MODULO = 3; // quanti moduli vengono proposti a ogni partita
// Gara del giorno: una partita iniziata poco prima di mezzanotte conta se finisce entro questi secondi dopo la mezzanotte.
// Passato questo tempo la giornata (e la domenica la settimana) non cambia più
const GARA_TOLLERANZA = 1800;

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

header('Content-Type: application/json; charset=utf-8');
session_start();

class ErroreGioco extends Exception {}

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

// Utente riconosciuto dal cookie, oppure null se non si è ancora registrato su questo dispositivo
function utente_corrente(): ?array
{
    $token = $_COOKIE['utente'] ?? '';
    if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/', $token)) {
        return null;
    }
    $st = db()->prepare('SELECT id, nome FROM utenti WHERE token_hash = ?');
    $st->execute([hash('sha256', $token)]);
    return $st->fetch() ?: null;
}

function registra(string $nome): array
{
    $nome = trim(preg_replace('/\s+/u', ' ', $nome));
    if (!preg_match('/^[\p{L}\p{N} _.\-]{2,20}$/u', $nome)) {
        throw new ErroreGioco('Il nome deve avere da 2 a 20 caratteri tra lettere, numeri, spazi e _ . -');
    }
    $token = bin2hex(random_bytes(32));
    try {
        db()->prepare('INSERT INTO utenti (nome, token_hash, creato_il) VALUES (?, ?, NOW())')->execute([$nome, hash('sha256', $token)]);
    } catch (PDOException $e) {
        if ((int) ($e->errorInfo[1] ?? 0) === 1062) { // chiave duplicata
            throw new ErroreGioco('Il nome "' . $nome . '" è già stato preso, scegline un altro');
        }
        throw $e;
    }
    setcookie('utente', $token, ['expires' => time() + 10 * 365 * 86400, 'path' => '/', 'httponly' => true,
                                 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off']);
    return ['id' => (int) db()->lastInsertId(), 'nome' => $nome];
}

// Codice del dispositivo: un secondo cookie a caso che resta anche dopo "Cambia nome utente". Serve solo alle
// statistiche d'uso (quanti dispositivi diversi ci sono dietro agli utenti registrati): nel database si salva solo
// l'hash, accanto all'utente, la prima volta che lo si vede su quel dispositivo.
function collega_dispositivo(int $utente_id): void
{
    try {
        $token = $_COOKIE['dispositivo'] ?? '';
        if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/', $token)) {
            $token = bin2hex(random_bytes(32));
            setcookie('dispositivo', $token, ['expires' => time() + 10 * 365 * 86400, 'path' => '/', 'httponly' => true,
                                              'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off']);
        }
        db()->prepare('UPDATE utenti SET dispositivo_hash = ? WHERE id = ? AND dispositivo_hash IS NULL')
            ->execute([hash('sha256', $token), $utente_id]);
    } catch (Throwable $e) {
        error_log(NOME_APP . ' dispositivo: ' . $e); // le statistiche non devono mai bloccare il gioco
    }
}

// ===== Classifica: un solo punteggio per utente, cioè la sua squadra migliore
// (a parità di punteggio vale la partita più vecchia, sia tra utenti diversi sia tra le partite dello stesso utente)

// Condizione SQL: la partita p è il record del suo utente
const SQL_RECORD = 'NOT EXISTS (SELECT 1 FROM partite q WHERE q.utente_id = p.utente_id
                    AND (q.totale > p.totale OR (q.totale = p.totale AND q.id < p.id)))';

// Top 10 dei record personali; 'mia' evidenzia la riga dell'utente indicato. $vinte = settimane di gara vinte da ogni utente
function top_utenti(int $uid, array $vinte = []): array
{
    $giornate = gara_giornate_vinte();
    $top = db()->query(
        'SELECT p.id, p.utente_id, u.nome, p.totale, p.modulo,
                EXISTS (SELECT 1 FROM partite_giocatori pg WHERE pg.partita_id = p.id) AS con_rosa
         FROM partite p JOIN utenti u ON u.id = p.utente_id
         WHERE ' . SQL_RECORD . '
         ORDER BY p.totale DESC, p.id ASC LIMIT 10')->fetchAll();
    $out = [];
    foreach ($top as $i => $r) {
        $out[] = ['id' => (int) $r['id'], 'posizione' => $i + 1, 'nome' => $r['nome'], 'totale' => (float) $r['totale'],
                  'modulo' => $r['modulo'], 'con_rosa' => (bool) $r['con_rosa'], 'mia' => (int) $r['utente_id'] === $uid,
                  'vinte' => $vinte[(int) $r['utente_id']] ?? 0, 'giornate' => $giornate[(int) $r['utente_id']] ?? 0];
    }
    return $out;
}

// Posizione tra gli utenti che avrebbe il punteggio indicato (conta i record degli ALTRI utenti che lo battono)
function posizione_tra_utenti(int $uid, $totale, int $partita_id): int
{
    $st = db()->prepare('SELECT 1 + COUNT(*) FROM partite p
                         WHERE p.utente_id <> ? AND (p.totale > ? OR (p.totale = ? AND p.id < ?)) AND ' . SQL_RECORD);
    $st->execute([$uid, $totale, $totale, $partita_id]);
    return (int) $st->fetchColumn();
}

// Record personale dell'utente con la sua posizione, oppure null se non ha partite finite
function record_utente(int $uid): ?array
{
    $st = db()->prepare('SELECT id, totale, modulo FROM partite WHERE utente_id = ? ORDER BY totale DESC, id ASC LIMIT 1');
    $st->execute([$uid]);
    $r = $st->fetch();
    $st->closeCursor();
    if (!$r) {
        return null;
    }
    return ['id' => (int) $r['id'], 'totale' => (float) $r['totale'], 'modulo' => $r['modulo'],
            'posizione' => posizione_tra_utenti($uid, $r['totale'], (int) $r['id'])];
}

// Record di ogni modulo (a parità di punteggio vale la partita più vecchia); con $uid anche il record dell'utente per modulo
function record_per_modulo(int $uid, array $vinte = []): array
{
    $righe = db()->query(
        'SELECT p.id, p.utente_id, p.modulo, p.totale, u.nome,
                EXISTS (SELECT 1 FROM partite_giocatori pg WHERE pg.partita_id = p.id) AS con_rosa
         FROM partite p JOIN utenti u ON u.id = p.utente_id
         WHERE NOT EXISTS (SELECT 1 FROM partite q WHERE q.modulo = p.modulo
                           AND (q.totale > p.totale OR (q.totale = p.totale AND q.id < p.id)))
         ORDER BY p.totale DESC')->fetchAll();
    $miei = [];
    if ($uid) {
        $st = db()->prepare('SELECT modulo, MAX(totale) AS totale FROM partite WHERE utente_id = ? GROUP BY modulo');
        $st->execute([$uid]);
        foreach ($st->fetchAll() as $r) {
            $miei[$r['modulo']] = (float) $r['totale'];
        }
    }
    $giornate = gara_giornate_vinte();
    $out = [];
    foreach ($righe as $r) {
        $out[] = ['id' => (int) $r['id'], 'modulo' => $r['modulo'], 'totale' => (float) $r['totale'], 'nome' => $r['nome'],
                  'con_rosa' => (bool) $r['con_rosa'], 'mio' => $miei[$r['modulo']] ?? null,
                  'vinte' => $vinte[(int) $r['utente_id']] ?? 0, 'giornate' => $giornate[(int) $r['utente_id']] ?? 0];
    }
    return $out;
}

// Posizione di una partita tra TUTTE le partite di sempre (nomi ripetuti) e numero totale di partite
function posizione_all_time($totale, int $partita_id): array
{
    $st = db()->prepare('SELECT 1 + SUM(totale > ? OR (totale = ? AND id < ?)), COUNT(*) FROM partite');
    $st->execute([$totale, $totale, $partita_id]);
    [$posizione, $partite] = $st->fetch(PDO::FETCH_NUM);
    $st->closeCursor();
    return ['posizione' => (int) $posizione, 'partite' => (int) $partite];
}

// Fine partita: top 10, posizione della partita appena giocata (come se fosse il record) e record personale
function classifica(int $partita_id): ?array
{
    $st = db()->prepare('SELECT utente_id, totale, modulo FROM partite WHERE id = ?');
    $st->execute([$partita_id]);
    $mia = $st->fetch();
    $st->closeCursor();
    if (!$mia) {
        return null; // partita cancellata nel frattempo (es. classifica azzerata)
    }
    $uid = (int) $mia['utente_id'];
    $record = record_utente($uid);
    $vinte = gara_settimane_vinte();
    // record di ogni modulo e, tra questi, quello del modulo giocato (può essere proprio questa partita)
    $per_modulo = record_per_modulo($uid, $vinte);
    $record_modulo = null;
    foreach ($per_modulo as $r) {
        if ($r['modulo'] === $mia['modulo']) {
            $record_modulo = ['nome' => $r['nome'], 'totale' => $r['totale'], 'e_questa' => $r['id'] === $partita_id];
        }
    }
    return ['top' => top_utenti($uid, $vinte),
            'mia' => ['posizione' => posizione_tra_utenti($uid, $mia['totale'], $partita_id), 'totale' => (float) $mia['totale'],
                      'modulo' => $mia['modulo'], 'e_record' => $record && $record['id'] === $partita_id,
                      'all_time' => posizione_all_time($mia['totale'], $partita_id)],
            'record' => $record, 'record_modulo' => $record_modulo, 'per_modulo' => $per_modulo];
}

// Classifica consultabile in qualsiasi momento (pulsante sotto i moduli)
function classifica_generale(?array $utente, array $p): array
{
    $uid = $utente ? (int) $utente['id'] : 0;
    $gara = gara($utente, $p, true); // prima del resto: chiude le settimane finite, da cui dipendono le "settimane vinte"
    $vinte = gara_settimane_vinte();
    return ['classifica_generale' => ['top' => top_utenti($uid, $vinte), 'record' => $uid ? record_utente($uid) : null,
                                      'per_modulo' => record_per_modulo($uid, $vinte)],
            'gara' => $gara];
}

// ===== Gara del giorno e della settimana (regole e costanti in config.php)
// Ogni giorno contano le prime PARTITE_GARA_AL_GIORNO partite di ogni utente, da quando sceglie il modulo. Il suo punteggio
// migliore tra quelle entra nella classifica del giorno; i primi prendono PUNTI_GARA, che si sommano dal lunedì alla domenica.
// Giorni e settimane seguono l'ora italiana, qualunque sia l'orario del server: per questo il giorno di gara viene
// scritto nel database (colonna gara_giorno) nel momento in cui la partita inizia.

function gara_fuso(): DateTimeZone
{
    return new DateTimeZone('Europe/Rome');
}

function gara_adesso(): DateTimeImmutable
{
    return new DateTimeImmutable('now', gara_fuso());
}

// Lunedì della settimana in cui cade il momento indicato, es. "2026-10-12"
function gara_lunedi(DateTimeImmutable $quando): string
{
    return $quando->modify('-' . ((int) $quando->format('N') - 1) . ' days')->format('Y-m-d');
}

// Tentativi di gara già usati dall'utente nel giorno indicato (partite iniziate che contano per la gara)
function gara_tentativi_fatti(int $uid, string $giorno): int
{
    $st = db()->prepare('SELECT COUNT(*) FROM partite_iniziate WHERE utente_id = ? AND gara_giorno = ?');
    $st->execute([$uid, $giorno]);
    $n = (int) $st->fetchColumn();
    $st->closeCursor();
    return $n;
}

// La partita di gara migliore di ogni utente in ognuno dei giorni tra $dal e $al (compresi):
// [giorno => righe dalla migliore alla peggiore]. A parità di punteggio sta davanti chi l'ha fatto prima.
function gara_migliori(string $dal, string $al): array
{
    $st = db()->prepare(
        'SELECT p.id, p.utente_id, u.nome, p.totale, p.modulo, p.gara_giorno,
                EXISTS (SELECT 1 FROM partite_giocatori pg WHERE pg.partita_id = p.id) AS con_rosa
         FROM partite p JOIN utenti u ON u.id = p.utente_id
         WHERE p.gara_giorno BETWEEN ? AND ?
           AND NOT EXISTS (SELECT 1 FROM partite q WHERE q.utente_id = p.utente_id AND q.gara_giorno = p.gara_giorno
                           AND (q.totale > p.totale OR (q.totale = p.totale AND q.id < p.id)))
         ORDER BY p.gara_giorno, p.totale DESC, p.id ASC');
    $st->execute([$dal, $al]);
    $giorni = [];
    foreach ($st->fetchAll() as $r) {
        $giorni[$r['gara_giorno']][] = $r;
    }
    return $giorni;
}

// Classifica a punti di una settimana, dalle classifiche dei suoi giorni (quelle di gara_migliori): i primi di ogni giorno
// prendono PUNTI_GARA. Ordine: punti, poi giornate vinte, poi miglior punteggio della settimana, poi chi è registrato da più tempo.
// 'oggi' = punti presi nel giorno $oggi.
function gara_punti_settimana(array $giorni, string $oggi = ''): array
{
    $out = [];
    foreach ($giorni as $giorno => $righe) {
        foreach (array_slice($righe, 0, count(PUNTI_GARA)) as $i => $r) {
            $uid = (int) $r['utente_id'];
            if (!isset($out[$uid])) {
                $out[$uid] = ['utente_id' => $uid, 'nome' => $r['nome'], 'punti' => 0, 'vittorie' => 0, 'migliore' => 0.0, 'oggi' => 0];
            }
            $out[$uid]['punti'] += PUNTI_GARA[$i];
            $out[$uid]['vittorie'] += $i === 0 ? 1 : 0;
            $out[$uid]['migliore'] = max($out[$uid]['migliore'], (float) $r['totale']);
            if ((string) $giorno === $oggi) {
                $out[$uid]['oggi'] = PUNTI_GARA[$i];
            }
        }
    }
    $out = array_values($out);
    usort($out, function ($a, $b) {
        return [$b['punti'], $b['vittorie'], $b['migliore'], $a['utente_id']] <=> [$a['punti'], $a['vittorie'], $a['migliore'], $b['utente_id']];
    });
    return $out;
}

// Chiude le settimane finite: salva in gara_settimane chi ha vinto ognuna (da lì si contano le "settimane vinte").
// Una settimana si chiude GARA_TOLLERANZA secondi dopo la mezzanotte di domenica, quando non può più cambiare.
function gara_chiudi_settimane(DateTimeImmutable $ora): void
{
    $ultima = db()->query('SELECT MAX(lunedi) FROM gara_settimane')->fetchColumn();
    $lunedi = $ultima ? new DateTimeImmutable($ultima . ' +7 days', gara_fuso())
                      : new DateTimeImmutable(gara_lunedi(new DateTimeImmutable(GARA_INIZIO, gara_fuso())), gara_fuso());
    while ($lunedi->modify('+7 days')->getTimestamp() + GARA_TOLLERANZA <= $ora->getTimestamp()) {
        $classifica = gara_punti_settimana(gara_migliori($lunedi->format('Y-m-d'), $lunedi->modify('+6 days')->format('Y-m-d')));
        db()->prepare('INSERT IGNORE INTO gara_settimane (lunedi, utente_id, punti, chiusa_il) VALUES (?, ?, ?, NOW())')
            ->execute([$lunedi->format('Y-m-d'), $classifica ? $classifica[0]['utente_id'] : null,
                       $classifica ? $classifica[0]['punti'] : 0]);
        $lunedi = $lunedi->modify('+7 days');
    }
}

// Settimane vinte da ogni utente: [id utente => quante]
function gara_settimane_vinte(): array
{
    $out = [];
    $righe = db()->query('SELECT utente_id, COUNT(*) AS n FROM gara_settimane WHERE utente_id IS NOT NULL GROUP BY utente_id')->fetchAll();
    foreach ($righe as $r) {
        $out[(int) $r['utente_id']] = (int) $r['n'];
    }
    return $out;
}

// Chiude le giornate finite: salva in gara_giornate chi ha vinto ognuna, cioè il primo della classifica di quel giorno
// (a parità di punteggio chi l'ha fatto prima). Una giornata si chiude GARA_TOLLERANZA secondi dopo la mezzanotte, quando
// non può più cambiare, e vale anche se quel giorno ha giocato una persona sola. La prima volta chiude tutte le giornate
// dall'inizio della gara.
function gara_chiudi_giornate(DateTimeImmutable $ora): void
{
    $ultima = db()->query('SELECT MAX(giorno) FROM gara_giornate')->fetchColumn();
    $giorno = new DateTimeImmutable($ultima ? $ultima . ' +1 day' : GARA_INIZIO, gara_fuso());
    while ($giorno->modify('+1 day')->getTimestamp() + GARA_TOLLERANZA <= $ora->getTimestamp()) {
        $st = db()->prepare('SELECT utente_id, totale FROM partite WHERE gara_giorno = ? ORDER BY totale DESC, id ASC LIMIT 1');
        $st->execute([$giorno->format('Y-m-d')]);
        $r = $st->fetch();
        $st->closeCursor();
        db()->prepare('INSERT IGNORE INTO gara_giornate (giorno, utente_id, totale, chiusa_il) VALUES (?, ?, ?, NOW())')
            ->execute([$giorno->format('Y-m-d'), $r ? $r['utente_id'] : null, $r ? $r['totale'] : 0]);
        $giorno = $giorno->modify('+1 day');
    }
}

// Giornate vinte da ogni utente: [id utente => quante] (badge azzurro accanto al nome). Prima chiude le giornate finite.
// Se qualcosa va storto (es. file caricati ma admin.php non ancora aperto, quindi tabella mancante) non mostra nessun
// badge, senza bloccare il gioco.
function gara_giornate_vinte(): array
{
    static $out = null;
    if ($out !== null) {
        return $out;
    }
    $out = [];
    try {
        gara_chiudi_giornate(gara_adesso());
        $righe = db()->query('SELECT utente_id, COUNT(*) AS n FROM gara_giornate WHERE utente_id IS NOT NULL GROUP BY utente_id')->fetchAll();
        foreach ($righe as $r) {
            $out[(int) $r['utente_id']] = (int) $r['n'];
        }
    } catch (Throwable $e) {
        $out = [];
        error_log(NOME_APP . ' giornate vinte: ' . $e);
    }
    return $out;
}

// Quello che la pagina mostra della gara. Durante la partita basta sapere se conta ('tentativo'); sotto i moduli, a fine
// partita e nella schermata delle classifiche ($tutto) arrivano anche classifica di oggi, classifica della settimana,
// tentativi usati e secondi che mancano alla fine della settimana. $p = partita in sessione.
function gara(?array $utente, array $p, bool $tutto = false): ?array
{
    if (!$utente) {
        return null;
    }
    $ora = gara_adesso();
    $oggi = $ora->format('Y-m-d');
    $base = ['iniziata' => $oggi >= GARA_INIZIO, 'tentativi' => PARTITE_GARA_AL_GIORNO, 'punti' => PUNTI_GARA,
             'tentativo' => null, 'di_ieri' => false];
    if (!$base['iniziata']) { // la gara non è ancora partita: si mostra solo il conto alla rovescia
        $inizio = new DateTimeImmutable(GARA_INIZIO, gara_fuso());
        return $base + ['secondi' => $inizio->getTimestamp() - $ora->getTimestamp(), 'giorno' => GARA_INIZIO];
    }
    if ($p['gara'] !== null) {
        // tentativo = numero del tentativo di oggi; una partita iniziata prima di mezzanotte vale per la gara di ieri
        if ($p['gara']['giorno'] === $oggi) {
            $base['tentativo'] = $p['gara']['tentativo'];
        } else {
            $base['di_ieri'] = true;
        }
    }
    if (!$tutto && $p['modulo'] !== null && empty($p['partita_id'])) {
        return $base;
    }

    $uid = (int) $utente['id'];
    gara_chiudi_settimane($ora);
    $vinte = gara_settimane_vinte();
    $giornate = gara_giornate_vinte();
    $lunedi = gara_lunedi($ora);
    $giorni = gara_migliori($lunedi, $oggi);

    $oggi_righe = [];
    $mia_oggi = null;
    foreach ($giorni[$oggi] ?? [] as $i => $r) {
        $riga = ['id' => (int) $r['id'], 'posizione' => $i + 1, 'nome' => $r['nome'], 'totale' => (float) $r['totale'],
                 'modulo' => $r['modulo'], 'punti' => PUNTI_GARA[$i] ?? 0, 'vinte' => $vinte[(int) $r['utente_id']] ?? 0,
                 'giornate' => $giornate[(int) $r['utente_id']] ?? 0, 'con_rosa' => (bool) $r['con_rosa'], 'mia' => (int) $r['utente_id'] === $uid];
        if ($riga['mia']) {
            $mia_oggi = $riga;
        }
        if ($i < 10) {
            $oggi_righe[] = $riga;
        }
    }

    $settimana = gara_punti_settimana($giorni, $oggi);
    $sett_righe = [];
    $mia_sett = null;
    foreach ($settimana as $i => $r) {
        $riga = ['posizione' => $i + 1, 'nome' => $r['nome'], 'punti' => $r['punti'], 'oggi' => $r['oggi'],
                 'vinte' => $vinte[$r['utente_id']] ?? 0, 'giornate' => $giornate[$r['utente_id']] ?? 0,
                 'mia' => $r['utente_id'] === $uid];
        if ($riga['mia']) {
            $mia_sett = $riga + ['al_primo' => $settimana[0]['punti'] - $r['punti']];
        }
        if ($i < 10) {
            $sett_righe[] = $riga;
        }
    }

    // il lunedì si ricorda chi ha vinto la settimana appena finita
    $scorsa = null;
    if ($ora->format('N') === '1') {
        $st = db()->prepare('SELECT u.nome, g.punti FROM gara_settimane g JOIN utenti u ON u.id = g.utente_id WHERE g.lunedi = ?');
        $st->execute([$ora->modify('-7 days')->format('Y-m-d')]);
        $r = $st->fetch();
        $st->closeCursor();
        if ($r) {
            $scorsa = ['nome' => $r['nome'], 'punti' => (int) $r['punti']];
        }
    }

    $fine = new DateTimeImmutable($lunedi . ' +7 days', gara_fuso()); // mezzanotte tra domenica e lunedì
    return $base + ['secondi' => $fine->getTimestamp() - $ora->getTimestamp(), 'giorno' => $oggi,
                    'fatti' => gara_tentativi_fatti($uid, $oggi), 'oggi' => $oggi_righe, 'mia_oggi' => $mia_oggi,
                    // la partita appena finita è il mio punteggio migliore di oggi: la sua riga viene cerchiata
                    'questa' => $mia_oggi !== null && !empty($p['partita_id']) && $mia_oggi['id'] === $p['partita_id'],
                    'settimana' => $sett_righe, 'mia_settimana' => $mia_sett, 'scorsa' => $scorsa];
}

// ===== Sfida a un amico (uno contro uno)
// Chi crea una sfida riceve un codice (e un link) da mandare a un amico. Ognuno dei due gioca PARTITE_SFIDA partite, le
// prossime che fa da quando la sfida è sua (da quando si sceglie il modulo, anche se poi la partita viene lasciata a
// metà), e vale la migliore. Sono partite normali: contano anche per la gara e per i record. Una sfida alla volta a
// testa. Si chiude appena il risultato è certo, quando uno dei due la lascia, oppure da sola alla scadenza.
// Le partite di una sfida sono le righe di partite_iniziate con il suo sfida_id.

// Un codice sfida come lo si scrive a mano o lo si legge in un link: tutto maiuscolo e senza spazi
function sfida_codice_pulito(string $codice): string
{
    $codice = (string) preg_replace('/\s+/u', '', $codice);
    return function_exists('mb_strtoupper') ? mb_strtoupper($codice, 'UTF-8') : strtoupper($codice);
}

// Scadenza di sicurezza: la mezzanotte alla fine di domani (ora italiana), in secondi Unix
function sfida_scadenza(): int
{
    return (new DateTimeImmutable(gara_adesso()->format('Y-m-d') . ' +2 days', gara_fuso()))->getTimestamp();
}

// Sfide che rispettano la condizione, dalla più recente, con i nomi di chi c'entra
function sfida_elenco(string $dove, array $parametri, int $limite): array
{
    $st = db()->prepare(
        'SELECT s.*, UNIX_TIMESTAMP(s.chiusa_il) AS chiusa_ts, c.nome AS creatore_nome, a.nome AS avversario_nome,
                i.nome AS invitato_nome, d.nome AS attore_nome
         FROM sfide s JOIN utenti c ON c.id = s.creatore_id
         LEFT JOIN utenti a ON a.id = s.avversario_id LEFT JOIN utenti i ON i.id = s.invitato_id
         LEFT JOIN utenti d ON d.id = s.chiusa_da
         WHERE ' . $dove . ' ORDER BY s.id DESC LIMIT ' . $limite);
    $st->execute($parametri);
    return $st->fetchAll();
}

function sfida_trova(string $dove, array $parametri): ?array
{
    $righe = sfida_elenco($dove, $parametri, 1);
    return $righe ? $righe[0] : null;
}

function sfida_e_aperta(array $s): bool
{
    return $s['stato'] === 'attesa' || $s['stato'] === 'corso';
}

// Partite di sfida di ogni giocatore: [id utente => ['iniziate' => n, 'finite' => n, 'migliore' => punteggio o null]]
function sfida_partite(int $sfida_id): array
{
    $st = db()->prepare('SELECT i.utente_id, COUNT(*) AS iniziate, COUNT(i.partita_id) AS finite, MAX(p.totale) AS migliore
                         FROM partite_iniziate i LEFT JOIN partite p ON p.id = i.partita_id
                         WHERE i.sfida_id = ? GROUP BY i.utente_id');
    $st->execute([$sfida_id]);
    $out = [];
    foreach ($st->fetchAll() as $r) {
        $out[(int) $r['utente_id']] = ['iniziate' => (int) $r['iniziate'], 'finite' => (int) $r['finite'],
                                       'migliore' => $r['migliore'] !== null ? (float) $r['migliore'] : null];
    }
    return $out;
}

// Chiude una sfida, solo se è ancora aperta (se due richieste arrivano insieme vale la prima). $stato 'finita' con
// $vincitore = id di chi ha vinto oppure null per il pari; $stato 'annullata' = nessun risultato. $attore = chi l'ha
// chiusa con un'azione sua (elimina, abbandona, rifiuta): lui sa già com'è finita, l'altro lo legge alla prossima apertura.
function sfida_chiudi(array $s, string $stato, string $fine, ?int $vincitore, array $partite, ?int $attore = null): void
{
    $c = (int) $s['creatore_id'];
    $a = $s['avversario_id'] !== null ? (int) $s['avversario_id'] : 0;
    db()->prepare("UPDATE sfide SET stato = ?, fine = ?, vincitore_id = ?, chiusa_da = ?, chiusa_il = NOW(),
                          migliore_creatore = ?, migliore_avversario = ?, visto_creatore = ?, visto_avversario = ?
                   WHERE id = ? AND stato IN ('attesa', 'corso')")
        ->execute([$stato, $fine, $vincitore, $attore, $partite[$c]['migliore'] ?? null, $a ? ($partite[$a]['migliore'] ?? null) : null,
                   $attore === $c ? 1 : 0, $a && $attore === $a ? 1 : 0, $s['id']]);
}

// Porta avanti una sfida aperta e restituisce la riga aggiornata: segna se chi fa la richiesta ($io) ha finito le sue
// partite, e chiude la sfida se è scaduta o se il risultato è ormai certo. $viva = $io ha una partita di questa sfida in
// corso proprio adesso (allora non ha ancora finito, anche se le ha iniziate tutte).
function sfida_aggiorna(array $s, int $io = 0, bool $viva = false): array
{
    if (!sfida_e_aperta($s)) {
        return $s;
    }
    $partite = sfida_partite((int) $s['id']);
    $c = (int) $s['creatore_id'];
    $a = $s['avversario_id'] !== null ? (int) $s['avversario_id'] : 0;
    foreach ([[$c, 'fatto_creatore'], [$a, 'fatto_avversario']] as $lato) {
        if ($lato[0] && $lato[0] === $io && !$s[$lato[1]] && !$viva && ($partite[$io]['iniziate'] ?? 0) >= PARTITE_SFIDA) {
            db()->prepare('UPDATE sfide SET ' . $lato[1] . ' = 1 WHERE id = ?')->execute([$s['id']]);
            $s[$lato[1]] = 1;
        }
    }
    $mc = $partite[$c]['migliore'] ?? null;
    $ma = $a ? ($partite[$a]['migliore'] ?? null) : null;
    $scaduta = time() >= (int) $s['scade'];
    $tutti = $s['fatto_creatore'] && $s['fatto_avversario'];
    if ($s['stato'] === 'attesa') {
        if (!$scaduta) {
            return $s;
        }
        sfida_chiudi($s, 'annullata', 'scaduta', null, $partite); // nessuno l'ha accettata in tempo
    } elseif ($tutti || $scaduta) {
        // hanno finito tutti e due, oppure è scaduta: vince il punteggio migliore fatto fin lì.
        // Chi non ha finito nemmeno una partita perde contro chi ne ha finita una. Nessun punteggio = nessun risultato.
        if ($mc === null && $ma === null) {
            sfida_chiudi($s, 'annullata', $tutti ? 'vuota' : 'scaduta', null, $partite);
        } else {
            sfida_chiudi($s, 'finita', $tutti ? 'partite' : 'scadenza', $mc === $ma ? null : (($mc ?? -1) > ($ma ?? -1) ? $c : $a), $partite);
        }
    } elseif ($s['fatto_creatore'] && $ma !== null && $ma > ($mc ?? -1)) {
        sfida_chiudi($s, 'finita', 'partite', $a, $partite); // risultato già certo: chi ha finito non può più migliorare
    } elseif ($s['fatto_avversario'] && $mc !== null && $mc > ($ma ?? -1)) {
        sfida_chiudi($s, 'finita', 'partite', $c, $partite);
    } else {
        return $s;
    }
    return sfida_trova('s.id = ?', [$s['id']]) ?? $s;
}

// Sfida con quel codice (aggiornata: se era scaduta risulta annullata), oppure null se il codice non esiste
function sfida_per_codice(string $codice): ?array
{
    $codice = sfida_codice_pulito($codice);
    if ($codice === '' || strlen($codice) > 60) {
        return null;
    }
    $s = sfida_trova('s.codice = ?', [$codice]);
    return $s ? sfida_aggiorna($s) : null;
}

// La sfida aperta dell'utente (creata da lui oppure accettata), aggiornata. Ce n'è al massimo una
function sfida_mia_aperta(int $uid, bool $viva = false): ?array
{
    $s = sfida_trova("(s.creatore_id = ? OR s.avversario_id = ?) AND s.stato IN ('attesa', 'corso')", [$uid, $uid]);
    if ($s) {
        $s = sfida_aggiorna($s, $uid, $viva);
    }
    return $s && sfida_e_aperta($s) ? $s : null;
}

// Conto delle sfide finite tra due utenti, visto dal primo: ['vinte' => n, 'perse' => n, 'pari' => n]
function sfida_record(int $uid, int $altro): array
{
    $st = db()->prepare("SELECT SUM(vincitore_id = ?) AS vinte, SUM(vincitore_id = ?) AS perse, SUM(vincitore_id IS NULL) AS pari
                         FROM sfide WHERE stato = 'finita'
                           AND ((creatore_id = ? AND avversario_id = ?) OR (creatore_id = ? AND avversario_id = ?))");
    $st->execute([$uid, $altro, $uid, $altro, $altro, $uid]);
    $r = $st->fetch();
    $st->closeCursor();
    return ['vinte' => (int) $r['vinte'], 'perse' => (int) $r['perse'], 'pari' => (int) $r['pari']];
}

// Una sfida vista dall'utente $uid, pronta per la pagina. 'io' e 'lui' = punteggio migliore, partite iniziate e se ha
// finito; 'lui' è null finché non c'è un avversario. Per chi non è uno dei due (es. chi sta guardando un invito)
// 'lui' è chi ha creato la sfida. 'esito' = vinta, persa o pari (solo se è finita con un risultato).
function sfida_vista(array $s, int $uid, bool $con_record = false): array
{
    $c = (int) $s['creatore_id'];
    $a = $s['avversario_id'] !== null ? (int) $s['avversario_id'] : 0;
    $aperta = sfida_e_aperta($s);
    $partite = $aperta ? sfida_partite((int) $s['id']) : [];
    $lato = function (int $chi, string $nome) use ($s, $partite, $aperta) {
        $migliore = $aperta ? ($partite[$chi]['migliore'] ?? null)
                            : ($s['migliore_' . $nome] !== null ? (float) $s['migliore_' . $nome] : null);
        return ['migliore' => $migliore, 'iniziate' => $partite[$chi]['iniziate'] ?? 0, 'fatto' => (bool) $s['fatto_' . $nome]];
    };
    $creatore = $lato($c, 'creatore');
    $avversario = $a ? $lato($a, 'avversario') : null;
    $sono_creatore = $uid === $c;
    $sono_avversario = $a && $uid === $a;
    // l'altro giocatore: l'avversario oppure, se non ha ancora accettato, chi è stato invitato alla rivincita (0 = nessuno)
    $altro = $sono_creatore ? ($a ?: (int) ($s['invitato_id'] ?? 0)) : $c;
    $esito = null;
    if ($s['stato'] === 'finita' && ($sono_creatore || $sono_avversario)) {
        $esito = $s['vincitore_id'] === null ? 'pari' : ((int) $s['vincitore_id'] === $uid ? 'vinta' : 'persa');
    }
    return ['id' => (int) $s['id'], 'codice' => $s['codice'], 'stato' => $s['stato'], 'fine' => $s['fine'],
            'creatore' => $sono_creatore, 'rivincita' => $s['invitato_id'] !== null,
            // con chi: l'avversario, oppure chi è stato invitato alla rivincita, oppure nessuno (ancora in attesa)
            'con' => $sono_creatore ? ($s['avversario_nome'] ?? $s['invitato_nome']) : $s['creatore_nome'],
            'io' => $sono_creatore ? $creatore : ($sono_avversario ? $avversario : ['migliore' => null, 'iniziate' => 0, 'fatto' => false]),
            'lui' => $sono_creatore ? $avversario : $creatore,
            'partite' => PARTITE_SFIDA, 'secondi' => $aperta ? max(0, (int) $s['scade'] - time()) : null,
            'esito' => $esito, 'attore' => $s['attore_nome'], 'attore_io' => $s['chiusa_da'] !== null && (int) $s['chiusa_da'] === $uid,
            'chiusa' => $s['chiusa_ts'] !== null ? (int) $s['chiusa_ts'] : null,
            'record' => $con_record && $uid && $altro ? sfida_record($uid, $altro) : null];
}

// Crea una sfida. Il codice è il nome utente più due cifre a caso (es. MATTIA-48). $invitato = id dell'utente a cui si
// propone la rivincita, oppure null per una sfida da mandare a chi si vuole con il link o il codice.
function sfida_crea(array $utente, ?int $invitato = null): array
{
    $base = sfida_codice_pulito($utente['nome']);
    for ($giro = 0; $giro < 40; $giro++) {
        $cifre = $giro < 20 ? 2 : 4; // se le coppie di cifre libere scarseggiano si passa a quattro
        $codice = $base . '-' . str_pad((string) random_int(0, 10 ** $cifre - 1), $cifre, '0', STR_PAD_LEFT);
        try {
            db()->prepare("INSERT INTO sfide (codice, creatore_id, invitato_id, stato, creata_il, scade) VALUES (?, ?, ?, 'attesa', NOW(), ?)")
                ->execute([$codice, $utente['id'], $invitato, sfida_scadenza()]);
            $s = sfida_trova('s.id = ?', [(int) db()->lastInsertId()]);
            if ($s) {
                return $s;
            }
        } catch (PDOException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) !== 1062) { // 1062 = codice già usato: se ne prova un altro
                throw $e;
            }
        }
    }
    throw new ErroreGioco('Non riesco a creare la sfida, riprova');
}

// L'utente accetta la sfida con quel codice: da adesso le sue prossime partite valgono per la sfida
function sfida_accetta(array $utente, string $codice): void
{
    $uid = (int) $utente['id'];
    $s = sfida_per_codice($codice);
    if (!$s) {
        throw new ErroreGioco('Nessuna sfida con questo codice: controlla di averlo scritto giusto');
    }
    if ((int) $s['creatore_id'] === $uid) {
        throw new ErroreGioco('Questa è la tua sfida: manda il codice a un amico');
    }
    if ($s['stato'] === 'corso' || $s['stato'] === 'finita') {
        throw new ErroreGioco('Questa sfida è già stata accettata da un altro: lanciane una tu!');
    }
    if ($s['stato'] !== 'attesa') {
        throw new ErroreGioco('Questa sfida è stata annullata: lanciane una tu!');
    }
    if ($s['invitato_id'] !== null && (int) $s['invitato_id'] !== $uid) {
        throw new ErroreGioco('Questa sfida è per un altro giocatore');
    }
    $mia = sfida_mia_aperta($uid);
    if ($mia) {
        $con = (int) $mia['creatore_id'] === $uid ? ($mia['avversario_nome'] ?? $mia['invitato_nome']) : $mia['creatore_nome'];
        throw new ErroreGioco('Hai già una sfida aperta' . ($con !== null ? ' con ' . $con : '')
            . ': finiscila o eliminala prima di accettarne un\'altra');
    }
    $st = db()->prepare("UPDATE sfide SET avversario_id = ?, stato = 'corso', accettata_il = NOW(), scade = ? WHERE id = ? AND stato = 'attesa'");
    $st->execute([$uid, sfida_scadenza(), $s['id']]);
    if ($st->rowCount() === 0) {
        throw new ErroreGioco('Questa sfida è appena stata accettata da un altro: lanciane una tu!');
    }
}

// L'utente rifiuta una sfida che gli è arrivata e che non ha ancora accettato: la sfida viene annullata
function sfida_rifiuta(array $utente, string $codice): void
{
    $uid = (int) $utente['id'];
    $s = sfida_per_codice($codice);
    if ($s && $s['stato'] === 'attesa' && (int) $s['creatore_id'] !== $uid
        && ($s['invitato_id'] === null || (int) $s['invitato_id'] === $uid)) {
        sfida_chiudi($s, 'annullata', 'rifiutata', null, sfida_partite((int) $s['id']), $uid);
    }
}

// L'utente lascia la sua sfida aperta ("Elimina sfida" per chi l'ha creata, "Abbandona sfida" per chi l'ha accettata).
// Se l'altro ha già un punteggio, cioè ha finito almeno una partita, conta come sconfitta per chi lascia.
// Altrimenti la sfida è annullata, senza risultato.
function sfida_lascia(array $utente): void
{
    $uid = (int) $utente['id'];
    $s = sfida_mia_aperta($uid);
    if (!$s) {
        throw new ErroreGioco('Non hai una sfida aperta');
    }
    $partite = sfida_partite((int) $s['id']);
    $altro = (int) $s['creatore_id'] === $uid ? ($s['avversario_id'] !== null ? (int) $s['avversario_id'] : 0) : (int) $s['creatore_id'];
    if ($s['stato'] === 'corso' && $altro && ($partite[$altro]['migliore'] ?? null) !== null) {
        sfida_chiudi($s, 'finita', 'abbandono', $altro, $partite, $uid);
    } else {
        sfida_chiudi($s, 'annullata', 'eliminata', null, $partite, $uid);
    }
}

// Rivincita dopo una sfida chiusa: la proposta arriva da sola all'altro, che la trova alla prossima apertura del gioco.
// Se l'altro l'aveva già proposta, la si accetta e basta.
function sfida_rivincita(array $utente, int $sfida_id): void
{
    $uid = (int) $utente['id'];
    $s = sfida_trova('s.id = ?', [$sfida_id]);
    if (!$s || sfida_e_aperta($s) || $s['avversario_id'] === null
        || ((int) $s['creatore_id'] !== $uid && (int) $s['avversario_id'] !== $uid)) {
        throw new ErroreGioco('Rivincita non disponibile per questa sfida');
    }
    $altro = (int) $s['creatore_id'] === $uid ? (int) $s['avversario_id'] : (int) $s['creatore_id'];
    $sua = sfida_trova("s.creatore_id = ? AND s.invitato_id = ? AND s.stato = 'attesa'", [$altro, $uid]);
    if ($sua) {
        sfida_accetta($utente, $sua['codice']);
        return;
    }
    if (sfida_mia_aperta($uid)) {
        throw new ErroreGioco('Hai già una sfida aperta: finiscila o eliminala prima di chiedere la rivincita');
    }
    sfida_crea($utente, $altro);
}

// L'utente ha letto com'è finita una sfida: non gli viene più mostrata all'apertura
function sfida_segna_vista(int $sfida_id, int $uid): void
{
    db()->prepare('UPDATE sfide SET visto_creatore = 1 WHERE id = ? AND creatore_id = ?')->execute([$sfida_id, $uid]);
    db()->prepare('UPDATE sfide SET visto_avversario = 1 WHERE id = ? AND avversario_id = ?')->execute([$sfida_id, $uid]);
}

// Cosa c'è dietro un codice o un link di sfida, per chi lo apre (anche se non è ancora registrato): chi sfida, il
// punteggio da battere e se la sfida si può ancora accettare. Non blocca mai la pagina: se qualcosa va storto, "non trovata".
function sfida_info(?array $utente, string $codice): array
{
    try {
        $s = sfida_per_codice($codice);
        if (!$s) {
            return ['sfida_info' => ['trovata' => false]];
        }
        $uid = $utente ? (int) $utente['id'] : 0;
        $v = sfida_vista($s, $uid);
        $mia = $uid && ((int) $s['creatore_id'] === $uid || ($s['avversario_id'] !== null && (int) $s['avversario_id'] === $uid));
        $occupato = null; // con chi ho già una sfida aperta (stringa vuota = sfida ancora senza avversario)
        if ($uid && !$mia) {
            $aperta = sfida_mia_aperta($uid);
            if ($aperta) {
                $occupato = (string) ((int) $aperta['creatore_id'] === $uid ? ($aperta['avversario_nome'] ?? $aperta['invitato_nome']) : $aperta['creatore_nome']);
            }
        }
        return ['sfida_info' => ['trovata' => true, 'codice' => $s['codice'], 'stato' => $s['stato'], 'da' => $s['creatore_nome'],
                                 // il punteggio migliore di chi ha lanciato la sfida (per lui stesso non serve)
                                 'da_battere' => (int) $s['creatore_id'] === $uid ? null : $v['lui']['migliore'],
                                 'mia' => (bool) $mia, 'partite' => PARTITE_SFIDA, 'occupato' => $occupato,
                                 'per_altro' => $s['invitato_id'] !== null && (int) $s['invitato_id'] !== $uid && !$mia]];
    } catch (Throwable $e) {
        error_log(NOME_APP . ' sfida info: ' . $e);
        return ['sfida_info' => ['trovata' => false]];
    }
}

// Quello che la pagina mostra delle sfide. Durante la partita basta 'partita' (questa partita vale per una sfida: numero,
// avversario, punteggio da battere, presi dalla sessione). Sotto i moduli e a fine partita arrivano anche: 'aperta' (la
// mia sfida in corso), 'questa' (la sfida della partita appena finita, anche se si è chiusa proprio adesso), 'inviti'
// (rivincite che mi hanno proposto), 'avvisi' (sfide chiuse di cui non ho ancora letto l'esito) e 'storia' (le ultime finite).
// Non blocca mai il gioco: se qualcosa va storto (es. file caricati ma admin.php non ancora aperto) le sfide non si vedono.
function sfida(?array $utente, array $p): ?array
{
    if (!$utente) {
        return null;
    }
    $base = ['partite' => PARTITE_SFIDA, 'partita' => $p['sfida']];
    if ($p['modulo'] !== null && empty($p['partita_id'])) {
        return $base;
    }
    try {
        $uid = (int) $utente['id'];
        $out = $base + ['aperta' => null, 'questa' => null, 'inviti' => [], 'avvisi' => [], 'storia' => []];
        $aperta = sfida_mia_aperta($uid);
        if ($aperta) {
            $out['aperta'] = sfida_vista($aperta, $uid, true);
        }
        if ($p['sfida'] !== null && !empty($p['partita_id'])) {
            $questa = sfida_trova('s.id = ?', [(int) $p['sfida']['id']]);
            if ($questa && ((int) $questa['creatore_id'] === $uid || ($questa['avversario_id'] !== null && (int) $questa['avversario_id'] === $uid))) {
                if (!sfida_e_aperta($questa)) {
                    sfida_segna_vista((int) $questa['id'], $uid); // l'esito si legge qui, a fine partita
                }
                $out['questa'] = sfida_vista($questa, $uid, true);
            }
        }
        foreach (sfida_elenco("s.invitato_id = ? AND s.stato = 'attesa'", [$uid], 3) as $s) {
            $s = sfida_aggiorna($s);
            if ($s['stato'] === 'attesa') {
                $out['inviti'][] = sfida_vista($s, $uid, true);
            }
        }
        $non_viste = "s.stato IN ('finita', 'annullata') AND ((s.creatore_id = ? AND s.visto_creatore = 0)
                      OR (s.avversario_id = ? AND s.visto_avversario = 0))";
        foreach (sfida_elenco($non_viste, [$uid, $uid], 3) as $s) {
            $out['avvisi'][] = sfida_vista($s, $uid, true);
        }
        foreach (sfida_elenco("s.stato = 'finita' AND (s.creatore_id = ? OR s.avversario_id = ?)", [$uid, $uid], 10) as $s) {
            $out['storia'][] = sfida_vista($s, $uid);
        }
        return $out;
    } catch (Throwable $e) {
        error_log(NOME_APP . ' sfida: ' . $e);
        return null;
    }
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

// Rosa salvata di una partita, pronta da disegnare sul campo come quella di gioco
function rosa(int $partita_id): array
{
    $st = db()->prepare('SELECT p.modulo, p.totale, p.bonus_difesa, p.bonus_fisso, p.bonus_capitano, u.nome
                         FROM partite p JOIN utenti u ON u.id = p.utente_id WHERE p.id = ?');
    $st->execute([$partita_id]);
    $partita = $st->fetch();
    $st->closeCursor();
    if (!$partita) {
        throw new ErroreGioco('Partita non trovata');
    }
    $st = db()->prepare('SELECT posto, ruolo, nome, squadra, stagione, media_voto, fantamedia, capitano FROM partite_giocatori WHERE partita_id = ?');
    $st->execute([$partita_id]);
    $giocatori = [];
    foreach ($st as $g) {
        $giocatori[(int) $g['posto']] = $g;
    }
    if (!$giocatori) {
        throw new ErroreGioco('Rosa non disponibile per questa partita');
    }
    $slot = [];
    foreach (formazione($partita['modulo']) as $i => $f) {
        $g = $giocatori[$i] ?? null;
        $slot[] = ['ruolo' => $f[0], 'x' => $f[1], 'y' => $f[2],
                   'giocatore' => $g ? ['nome' => $g['nome'], 'squadra' => $g['squadra'], 'stagione' => annata($g['stagione']),
                                        'media_voto' => (float) $g['media_voto'], 'fantamedia' => (float) $g['fantamedia'],
                                        'capitano' => (bool) $g['capitano'],
                                        'top11' => top11($g['nome'], $g['squadra'], $g['stagione'])] : null];
    }
    $bonus = (int) $partita['bonus_difesa'];
    $fisso = (int) $partita['bonus_fisso'];
    $bonus_cap = (int) $partita['bonus_capitano'];
    return ['rosa' => ['utente' => $partita['nome'], 'modulo' => $partita['modulo'], 'totale' => (float) $partita['totale'],
                       'bonus_difesa' => $bonus, 'bonus_fisso' => $fisso, 'bonus_capitano' => $bonus_cap,
                       'fantamedie' => round((float) $partita['totale'] - $bonus - $fisso - $bonus_cap, 2),
                       'difesa_a_4_o_5' => (int) explode('-', $partita['modulo'])[0] >= 4, 'slot' => $slot]];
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
    return ['utente' => $utente ? $utente['nome'] : null, 'modulo' => $p['modulo'], 'opzioni' => $opzioni,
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

try {
    $stagioni = stagioni_attive();
    if (!$stagioni) {
        throw new ErroreGioco('Nessuna stagione attiva: importala da admin.php');
    }
    $pool = implode(',', array_map('intval', array_column($stagioni, 'id')));
    $prima = annata($stagioni[0]['codice']);
    $ultima = annata($stagioni[count($stagioni) - 1]['codice']);
    $etichetta = $prima === $ultima ? $prima : "dal $prima al $ultima";
    $p = $_SESSION['partita'] ?? null;
    // Riparte da zero se sono cambiate le stagioni in gioco o sono state reimportate (id statistiche non più validi),
    // o se la partita in sessione viene da una versione precedente del gioco
    if (!$p || !array_key_exists('pool', $p) || !array_key_exists('respin', $p) || !array_key_exists('capitano', $p)
        || !array_key_exists('gara', $p) || !array_key_exists('sfida', $p)
        || $p['pool'] !== $pool
        || count(giocatori_in_formazione($p)) !== count(array_filter($p['formazione']))) {
        $p = nuova_partita($pool);
    }

    $utente = utente_corrente();

    $azione = $_POST['azione'] ?? $_GET['azione'] ?? 'stato';
    if ($azione === 'rosa') { // sola lettura: non tocca la partita in corso
        echo json_encode(rosa((int) ($_GET['id'] ?? 0)));
        exit;
    }
    if ($azione === 'classifica') { // sola lettura: non tocca la partita in corso
        echo json_encode(classifica_generale($utente, $p));
        exit;
    }
    if ($azione === 'sfida_info') { // sola lettura: cosa c'è dietro un codice o un link di sfida
        echo json_encode(sfida_info($utente, (string) ($_GET['codice'] ?? '')));
        exit;
    }
    if ($azione !== 'stato' && $_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new ErroreGioco('Metodo non consentito');
    }
    if ($azione === 'registra') {
        if ($utente) {
            throw new ErroreGioco('Sei già registrato come ' . $utente['nome']);
        }
        $utente = registra((string) ($_POST['nome'] ?? ''));
        collega_dispositivo($utente['id']);
        // chi si registra arrivando dal link di una sfida viene segnato (statistica in admin) ed entra subito nella sfida,
        // se è ancora valida. La registrazione vale comunque, anche se qui qualcosa va storto.
        if (trim((string) ($_POST['sfida'] ?? '')) !== '') {
            try {
                $s = sfida_per_codice((string) $_POST['sfida']);
                if ($s) {
                    db()->prepare('UPDATE utenti SET da_sfida = 1 WHERE id = ?')->execute([$utente['id']]);
                    if ($s['stato'] === 'attesa' && $s['invitato_id'] === null) {
                        sfida_accetta($utente, $s['codice']);
                    }
                }
            } catch (Throwable $e) {
                error_log(NOME_APP . ' sfida alla registrazione: ' . $e);
            }
        }
    } elseif ($azione !== 'stato' && $azione !== 'avvio' && !$utente) {
        throw new ErroreGioco('Prima scegli il tuo nome utente');
    }

    // Refresh della pagina = partita nuova (con 3 moduli nuovi); la partita interrotta non viene salvata
    if ($azione === 'avvio') {
        // contatore delle aperture della pagina (statistiche d'uso): nessun dato su chi apre
        try {
            db()->prepare('INSERT INTO visite (giorno, anonime, registrati) VALUES (CURDATE(), ?, ?)
                           ON DUPLICATE KEY UPDATE anonime = anonime + VALUES(anonime), registrati = registrati + VALUES(registrati)')
                ->execute([$utente ? 0 : 1, $utente ? 1 : 0]);
        } catch (Throwable $e) {
            error_log(NOME_APP . ' visite: ' . $e); // le statistiche non devono mai bloccare il gioco
        }
        if ($utente) {
            collega_dispositivo((int) $utente['id']); // anche chi si era registrato prima dell'arrivo del codice
        }
    }
    if ($azione === 'esci') {
        // "Cambia nome utente": si cancella il cookie; il vecchio nome e le sue partite restano nel database
        setcookie('utente', '', ['expires' => time() - 3600, 'path' => '/', 'httponly' => true,
                                 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off']);
        $utente = null;
        $p = nuova_partita($pool);
    } elseif ($azione === 'nuova' || ($azione === 'avvio' && $utente)) {
        $p = nuova_partita($pool);
    } elseif ($azione === 'sfida_crea') {
        if (sfida_mia_aperta((int) $utente['id'])) {
            throw new ErroreGioco('Hai già una sfida aperta: finiscila o eliminala prima di crearne un\'altra');
        }
        sfida_crea($utente);
    } elseif ($azione === 'sfida_accetta') {
        sfida_accetta($utente, (string) ($_POST['codice'] ?? ''));
    } elseif ($azione === 'sfida_rifiuta') {
        sfida_rifiuta($utente, (string) ($_POST['codice'] ?? ''));
    } elseif ($azione === 'sfida_lascia') {
        sfida_lascia($utente);
        $p['sfida'] = null; // l'eventuale partita in corso non vale più per la sfida
    } elseif ($azione === 'sfida_rivincita') {
        sfida_rivincita($utente, (int) ($_POST['id'] ?? 0));
    } elseif ($azione === 'sfida_visto') {
        sfida_segna_vista((int) ($_POST['id'] ?? 0), (int) $utente['id']);
    } elseif ($azione === 'modulo') {
        $codice = (string) ($_POST['codice'] ?? '');
        if ($p['modulo'] !== null || !in_array($codice, $p['opzioni'], true)) {
            throw new ErroreGioco('Modulo non disponibile per questa partita');
        }
        $p['modulo'] = $codice;
        // gara del giorno: contano le prime PARTITE_GARA_AL_GIORNO partite iniziate oggi (ora italiana).
        // Il tentativo si consuma adesso, anche se poi la partita viene lasciata a metà.
        $oggi = gara_adesso()->format('Y-m-d');
        if ($oggi >= GARA_INIZIO) {
            $fatti = gara_tentativi_fatti((int) $utente['id'], $oggi);
            if ($fatti < PARTITE_GARA_AL_GIORNO) {
                $p['gara'] = ['giorno' => $oggi, 'tentativo' => $fatti + 1];
            }
        }
        // la partita "inizia" con la scelta del modulo: si registrano utente e ora (statistiche d'uso) e l'eventuale giorno di gara
        db()->prepare('INSERT INTO partite_iniziate (utente_id, iniziata_il, gara_giorno) VALUES (?, NOW(), ?)')
            ->execute([$utente['id'], $p['gara'] !== null ? $p['gara']['giorno'] : null]);
        $p['iniziata_id'] = (int) db()->lastInsertId();
        // sfida a un amico: valgono le prossime PARTITE_SFIDA partite, da quando si sceglie il modulo (anche se poi la
        // partita viene lasciata a metà). Non deve mai bloccare la partita: se qualcosa va storto, la partita non vale per la sfida.
        try {
            $s = sfida_mia_aperta((int) $utente['id']);
            if ($s) {
                $partite = sfida_partite((int) $s['id']);
                $mie = $partite[(int) $utente['id']]['iniziate'] ?? 0;
                if ($mie < PARTITE_SFIDA) {
                    $sono_creatore = (int) $s['creatore_id'] === (int) $utente['id'];
                    $altro = $sono_creatore ? ($s['avversario_id'] !== null ? (int) $s['avversario_id'] : 0) : (int) $s['creatore_id'];
                    db()->prepare('UPDATE partite_iniziate SET sfida_id = ? WHERE id = ? AND utente_id = ?')
                        ->execute([$s['id'], $p['iniziata_id'], $utente['id']]);
                    $p['sfida'] = ['id' => (int) $s['id'], 'partita' => $mie + 1,
                                   'con' => $sono_creatore ? ($s['avversario_nome'] ?? $s['invitato_nome']) : $s['creatore_nome'],
                                   'da_battere' => $altro ? ($partite[$altro]['migliore'] ?? null) : null];
                }
            }
        } catch (Throwable $e) {
            $p['sfida'] = null;
            error_log(NOME_APP . ' sfida al modulo: ' . $e);
        }
        try {
            avvisa_se_tanti_attivi(); // email al proprietario se giocano in tanti insieme (soglie in config.php)
        } catch (Throwable $e) {
            error_log(NOME_APP . ' avvisi: ' . $e); // gli avvisi non devono mai bloccare il gioco
        }
    } elseif ($azione === 'sorteggia') {
        if (!stato($p, $etichetta, $utente)['puo_sorteggiare']) {
            throw new ErroreGioco('Prima scegli un giocatore della squadra sorteggiata');
        }
        // Si sorteggia una squadra di una specifica annata: ogni coppia squadra-stagione ha la stessa probabilità,
        // anche se già uscita
        $ids = array_map('intval', explode(',', $p['pool']));
        $st = db()->prepare('SELECT DISTINCT stagione_id, squadra_id FROM statistiche WHERE stagione_id IN ('
            . implode(',', array_fill(0, count($ids), '?')) . ')');
        $st->execute($ids);
        $coppie = $st->fetchAll();
        $c = $coppie[random_int(0, count($coppie) - 1)];
        $p['sorteggiata'] = ['stagione' => (int) $c['stagione_id'], 'squadra' => (int) $c['squadra_id']];
        $p['respin_fatti'] = [];
    } elseif ($azione === 'respin') {
        // Rigira l'annata o la squadra del sorteggio in attesa; non si torna indietro
        $tipo = (string) ($_POST['tipo'] ?? '');
        if (!in_array($tipo, ['annata', 'squadra'], true) || !respin_possibile($p, $tipo)) {
            throw new ErroreGioco('Respin non disponibile');
        }
        $alternative = alternative_respin($p, $tipo);
        $p['sorteggiata'][$tipo === 'annata' ? 'stagione' : 'squadra'] = $alternative[random_int(0, count($alternative) - 1)];
        $p['respin']--;
        $p['respin_fatti'][] = $tipo;
    } elseif ($azione === 'scegli') {
        $id = (int) ($_POST['id'] ?? 0);
        $lista = $p['sorteggiata'] !== null ? giocatori_sorteggiati($p) : [];
        if (!isset($lista[$id]) || !sceglibile($p, $lista[$id], giocatori_in_formazione($p))) {
            throw new ErroreGioco('Giocatore non sceglibile');
        }
        // capitano: si nomina insieme alla scelta del giocatore, una volta sola; all'ultima scelta è obbligatorio
        $ultima = count(array_keys($p['formazione'], null, true)) === 1;
        if ($p['capitano'] === null && (!empty($_POST['capitano']) || $ultima)) {
            $p['capitano'] = $id;
        }
        $p['formazione'][slot_libero($p, $lista[$id]['ruolo'])] = $id;
        $p['sorteggiata'] = null;
        if (!empty($p['iniziata_id'])) { // quanti giocatori scelti: serve a capire a che punto si abbandona
            try {
                db()->prepare('UPDATE partite_iniziate SET scelte = scelte + 1 WHERE id = ? AND utente_id = ?')
                    ->execute([$p['iniziata_id'], $utente['id']]);
            } catch (Throwable $e) {
                error_log(NOME_APP . ' scelte: ' . $e); // le statistiche non devono mai bloccare il gioco
            }
        }
        if (completa($p)) {
            $in_campo = giocatori_in_formazione($p);
            $bonus = modificatore_difesa($p, $in_campo)['bonus'];
            $fisso = bonus_fisso($p['modulo']);
            $bonus_cap = bonus_capitano($in_campo[$p['capitano']]['media_voto']);
            $totale = array_sum(array_column($in_campo, 'fantamedia')) + $bonus + $fisso + $bonus_cap;
            // gara: la partita vale per il giorno in cui è iniziata, purché finisca entro GARA_TOLLERANZA dalla mezzanotte
            if ($p['gara'] !== null) {
                $scadenza = (new DateTimeImmutable($p['gara']['giorno'] . ' +1 day', gara_fuso()))->getTimestamp() + GARA_TOLLERANZA;
                if (time() >= $scadenza) {
                    $p['gara'] = null;
                }
            }
            db()->beginTransaction();
            // stagione_id: con più stagioni in gioco si registra la più recente disponibile al momento della partita
            db()->prepare('INSERT INTO partite (utente_id, stagione_id, modulo, totale, bonus_difesa, bonus_fisso, bonus_capitano, giocata_il, gara_giorno)
                           VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), ?)')
                ->execute([$utente['id'], (int) $stagioni[count($stagioni) - 1]['id'], $p['modulo'], round($totale, 2),
                           $bonus, $fisso, $bonus_cap, $p['gara'] !== null ? $p['gara']['giorno'] : null]);
            $p['partita_id'] = (int) db()->lastInsertId();
            // fotografia della rosa, per poterla consultare dalla classifica
            $ins = db()->prepare('INSERT INTO partite_giocatori (partita_id, posto, ruolo, nome, squadra, stagione, media_voto, fantamedia, capitano)
                                  VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
            foreach ($p['formazione'] as $posto => $sid) {
                $g = $in_campo[$sid];
                $ins->execute([$p['partita_id'], $posto, $g['ruolo'], $g['nome'], $g['squadra'], $g['stagione'],
                               $g['media_voto'], $g['fantamedia'], $sid === $p['capitano'] ? 1 : 0]);
            }
            if (!empty($p['iniziata_id'])) {
                db()->prepare('UPDATE partite_iniziate SET partita_id = ? WHERE id = ? AND utente_id = ?')
                    ->execute([$p['partita_id'], $p['iniziata_id'], $utente['id']]);
            }
            db()->commit();
        }
    } elseif (!in_array($azione, ['stato', 'registra', 'avvio'], true)) {
        throw new ErroreGioco('Azione sconosciuta');
    }

    $_SESSION['partita'] = $p;
    echo json_encode(stato($p, $etichetta, $utente));
} catch (ErroreGioco $e) {
    http_response_code(400);
    echo json_encode(['errore' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log(NOME_APP . ': ' . $e);
    // Dettagli completi in inc/errori.log (la cartella inc non è raggiungibile dal browser, si legge dal File Manager)
    @file_put_contents(__DIR__ . '/inc/errori.log', date('Y-m-d H:i:s') . ' azione=' . ($azione ?? '?') . "\n" . $e . "\n\n", FILE_APPEND);
    http_response_code(500);
    // Codice breve da mostrare: numero errore MySQL oppure tipo di errore PHP
    $codice = codice_mysql($e);
    // 1146 = tabella inesistente, 1054 = colonna inesistente: dopo un aggiornamento il database si aggiorna aprendo admin.php
    $manca_tabella = in_array($codice, [1146, 1054], true);
    // 1040 = troppi collegamenti al database insieme (il piano TopHost ne permette 4), anche dopo i tentativi di db()
    echo json_encode(['errore' => $manca_tabella ? 'Database da aggiornare: apri admin.php ed entra'
        : ($codice === 1040 ? 'Il server è occupato, riprova tra qualche secondo'
        : 'Errore del server (' . ($codice ?: get_class($e)) . ')')]);
}
