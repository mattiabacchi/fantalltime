<?php
// La gara del giorno e della settimana (regole e costanti in config.php).
// Lo carica api.php con require: da solo non fa niente.

// Gara del giorno: una partita iniziata poco prima di mezzanotte conta se finisce entro questi secondi dopo la mezzanotte.
// Passato questo tempo la giornata (e la domenica la settimana) non cambia più
const GARA_TOLLERANZA = 1800;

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
