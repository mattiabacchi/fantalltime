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
//   POST azione=campo&campo=<stadium|arena|futsal|beach> (il campo che il giocatore vede in tutto il gioco)
require __DIR__ . '/inc/db.php';
require __DIR__ . '/inc/filtro_nomi.php';
// Le funzioni del gioco stanno in inc/, un file per argomento (qui resta solo chi riceve le richieste)
require __DIR__ . '/inc/partita.php';
require __DIR__ . '/inc/utenti.php';
require __DIR__ . '/inc/classifica.php';
require __DIR__ . '/inc/gara.php';
require __DIR__ . '/inc/sfida.php';

header('Content-Type: application/json; charset=utf-8');
session_start();

class ErroreGioco extends Exception {}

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
    } elseif ($azione === 'campo') {
        // il giocatore cambia il campo che vede: si accettano solo i campi dell'elenco, mai un valore inventato dal telefono
        $campo = (string) ($_POST['campo'] ?? '');
        if (!in_array($campo, CAMPI, true)) {
            throw new ErroreGioco('Campo non disponibile');
        }
        db()->prepare('UPDATE utenti SET campo = ? WHERE id = ?')->execute([$campo, $utente['id']]);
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
