<?php
// Amministrazione: crea le tabelle, carica/importa i CSV delle stagioni (cartella dati/) e sceglie quali stagioni sono nel gioco.
// Formato CSV (separatore ;, prima riga intestazione): id_fantacalcio;nome;squadra;ruolo;presenze;media_voto;fantamedia
// Il nome del file è il codice stagione, es. dati/2025-26.csv
require __DIR__ . '/inc/db.php';
session_start();

const COLONNE = ['id_fantacalcio', 'nome', 'squadra', 'ruolo', 'presenze', 'media_voto', 'fantamedia'];
const CARTELLA_DATI = __DIR__ . '/dati/';

function h($s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

// Statistiche d'uso aggregate (nessun dato per singolo utente). Una sessione = partite dello stesso utente
// con meno di 30 minuti di pausa tra una e l'altra. Esclusi gli utenti di prova "test_claude...".
const PAUSA_SESSIONE = 1800;
// "Giocatore attivo": ha iniziato o finito una partita negli ultimi 5 minuti (una partita dura in media ~4 minuti)
const FINESTRA_ATTIVI = 300;
// Momento in cui è arrivato il codice del dispositivo: chi si è registrato dopo è un utente "nuovo"
// (riconosciuto subito), chi si è registrato prima viene riconosciuto solo quando riapre il sito.
// È il 6 ottobre 2026 alle 18:41 ora italiana, scritto come istante universale: così non dipende dall'orologio del server
const ARRIVO_DISPOSITIVI = 1791304860;

// Giocatori contemporanei: utenti diversi con un inizio/fine partita negli ultimi FINESTRA_ATTIVI secondi.
// Restituisce quanti adesso e il picco di oggi e di sempre (numero e momento), scorrendo gli eventi in ordine di tempo.
function giocatori_contemporanei(array $eventi, int $ora, int $mezzanotte): array
{
    usort($eventi, function ($a, $b) { return $a[0] <=> $b[0]; });
    $out = ['ora' => 0, 'picco_oggi' => [0, null], 'picco_sempre' => [0, null]];
    $nella_finestra = []; // utente => eventi nella finestra
    $j = 0;
    foreach ($eventi as [$t, $u]) {
        $nella_finestra[$u] = ($nella_finestra[$u] ?? 0) + 1;
        while ($eventi[$j][0] < $t - FINESTRA_ATTIVI) {
            if (--$nella_finestra[$eventi[$j][1]] === 0) {
                unset($nella_finestra[$eventi[$j][1]]);
            }
            $j++;
        }
        $n = count($nella_finestra);
        if ($n > $out['picco_sempre'][0]) {
            $out['picco_sempre'] = [$n, $t];
        }
        if ($t >= $mezzanotte && $n > $out['picco_oggi'][0]) {
            $out['picco_oggi'] = [$n, $t];
        }
    }
    $adesso = [];
    foreach ($eventi as [$t, $u]) {
        if ($t >= $ora - FINESTRA_ATTIVI) {
            $adesso[$u] = true;
        }
    }
    $out['ora'] = count($adesso);
    return $out;
}

function statistiche_uso(): array
{
    $escludi = "u.nome NOT LIKE 'test\\_claude%'";
    $ora = time();
    $righe = db()->query(
        "SELECT i.utente_id, UNIX_TIMESTAMP(i.iniziata_il) AS inizio, UNIX_TIMESTAMP(p.giocata_il) AS fine, p.totale, i.scelte
         FROM partite_iniziate i JOIN utenti u ON u.id = i.utente_id LEFT JOIN partite p ON p.id = i.partita_id
         WHERE $escludi ORDER BY i.utente_id, i.iniziata_il, i.id")->fetchAll();

    $s = ['registrati' => (int) db()->query("SELECT COUNT(*) FROM utenti u WHERE $escludi")->fetchColumn(),
          'dal' => null, 'iniziate' => 0, 'finite' => 0, 'abbandonate' => 0, 'valutabili' => 0,
          'abbandoni_punto' => ['subito dopo il modulo' => 0, 'dopo 1-3 giocatori' => 0, 'dopo 4-7 giocatori' => 0,
                                'dopo 8-10 giocatori' => 0],
          'oggi' => [], 'sette_giorni' => [], 'giorni_per_utente' => [], 'sessioni' => []];
    $mezzanotte = strtotime('today', $ora);
    $sessione = null;
    $chiudi = function () use (&$sessione, &$s) {
        if ($sessione) {
            $s['sessioni'][] = $sessione;
        }
        $sessione = null;
    };
    $utente_prec = null;
    $eventi = []; // [momento, utente] di ogni inizio e fine partita, per i giocatori contemporanei
    foreach ($righe as $r) {
        $u = (int) $r['utente_id'];
        $inizio = (int) $r['inizio'];
        $fine = $r['fine'] !== null ? (int) $r['fine'] : null;
        $s['dal'] = $s['dal'] === null ? $inizio : min($s['dal'], $inizio);
        $eventi[] = [$inizio, $u];
        if ($fine !== null) {
            $eventi[] = [$fine, $u];
        }
        $s['iniziate']++;
        if ($fine !== null) {
            $s['finite']++;
        }
        // abbandono: iniziata da più di 30 minuti e mai finita
        if ($inizio < $ora - PAUSA_SESSIONE) {
            $s['valutabili']++;
            if ($fine === null) {
                $s['abbandonate']++;
                $k = (int) $r['scelte'];
                $s['abbandoni_punto'][$k === 0 ? 'subito dopo il modulo' : ($k <= 3 ? 'dopo 1-3 giocatori'
                    : ($k <= 7 ? 'dopo 4-7 giocatori' : 'dopo 8-10 giocatori'))]++;
            }
        }
        if ($inizio >= $mezzanotte) {
            $s['oggi'][$u] = true;
        }
        if ($inizio >= $ora - 7 * 86400) {
            $s['sette_giorni'][$u] = true;
        }
        $s['giorni_per_utente'][$u][date('Y-m-d', $inizio)] = true;

        if ($u !== $utente_prec || !$sessione || $inizio - $sessione['ultimo'] > PAUSA_SESSIONE) {
            $chiudi();
            $sessione = ['inizio' => $inizio, 'ultimo' => $inizio, 'iniziate' => 0, 'punteggi' => []];
        }
        $sessione['iniziate']++;
        $sessione['ultimo'] = max($sessione['ultimo'], $fine ?? $inizio);
        if ($fine !== null) {
            $sessione['punteggi'][] = (float) $r['totale'];
        }
        $utente_prec = $u;
    }
    $chiudi();
    $contemporanei = giocatori_contemporanei($eventi, $ora, $mezzanotte);

    // partite (iniziate) per sessione
    $fasce = ['1' => 0, '2-3' => 0, '4-9' => 0, '10+' => 0];
    $durate = [];
    $finite_sessione = [];
    $traguardi = [];
    foreach ([80, 84] as $t) {
        $traguardi[$t] = ['sessioni' => 0, 'smette' => 0];
    }
    foreach ($s['sessioni'] as $x) {
        $n = $x['iniziate'];
        $fasce[$n === 1 ? '1' : ($n <= 3 ? '2-3' : ($n <= 9 ? '4-9' : '10+'))]++;
        if ($x['punteggi']) {
            $durate[] = ($x['ultimo'] - $x['inizio']) / 60;
            $finite_sessione[] = count($x['punteggi']);
        }
        // si ferma appena raggiunge il traguardo? (l'ultima partita finita della sessione è la prima sopra soglia)
        foreach ($traguardi as $t => $_) {
            foreach ($x['punteggi'] as $i => $punti) {
                if ($punti >= $t) {
                    $traguardi[$t]['sessioni']++;
                    if ($i === count($x['punteggi']) - 1 && $x['iniziate'] === count($x['punteggi'])) {
                        $traguardi[$t]['smette']++;
                    }
                    break;
                }
            }
        }
    }

    // curva di apprendimento: punteggio medio alla n-esima partita finita di ogni utente
    $curva = ['1ª' => [], '2ª-3ª' => [], '4ª-10ª' => [], '11ª+' => []];
    $finite = db()->query("SELECT p.utente_id, p.totale FROM partite p JOIN utenti u ON u.id = p.utente_id
                           WHERE $escludi ORDER BY p.utente_id, p.giocata_il, p.id")->fetchAll();
    $conta = [];
    $gol = array_fill(0, count(SOGLIE_GOL) + 1, 0); // partite finite per numero di gol (soglie in config.php)
    foreach ($finite as $r) {
        $gol[count(array_filter(SOGLIE_GOL, function ($soglia) use ($r) { return (float) $r['totale'] >= $soglia; }))]++;
        $k = $conta[$r['utente_id']] = ($conta[$r['utente_id']] ?? 0) + 1;
        $curva[$k === 1 ? '1ª' : ($k <= 3 ? '2ª-3ª' : ($k <= 10 ? '4ª-10ª' : '11ª+'))][] = (float) $r['totale'];
    }

    // dispositivi diversi dietro agli utenti registrati: quanti utenti ha creato ogni dispositivo
    // (senza codice = registrati prima che esistesse e non ancora tornati)
    $per_dispositivo = array_map('intval', db()->query("SELECT COUNT(*) FROM utenti u
        WHERE $escludi AND u.dispositivo_hash IS NOT NULL GROUP BY u.dispositivo_hash")->fetchAll(PDO::FETCH_COLUMN));

    // I nuovi utenti (registrati dopo ARRIVO_DISPOSITIVI): quanti provano il gioco e quanti restano
    $nuovi_sql = "$escludi AND UNIX_TIMESTAMP(u.creato_il) >= " . ARRIVO_DISPOSITIVI;
    $nuovi = array_flip(array_map('intval', db()->query("SELECT u.id FROM utenti u WHERE $nuovi_sql")->fetchAll(PDO::FETCH_COLUMN)));
    $giorni_nuovi = array_intersect_key($s['giorni_per_utente'], $nuovi); // nuovi che hanno iniziato almeno una partita
    $finite_nuovi = array_intersect_key($conta, $nuovi);                  // partite finite da ogni nuovo utente
    $almeno = function (array $conteggi, int $n) {
        return count(array_filter($conteggi, function ($c) use ($n) { return $c >= $n; }));
    };

    // Sfida a un amico: quante ne partono, quante vengono accettate e finite, quanti nuovi utenti porta
    $sfide = db()->query("SELECT COUNT(*) AS lanciate, COUNT(s.accettata_il) AS accettate, SUM(s.stato = 'finita') AS concluse
                          FROM sfide s JOIN utenti u ON u.id = s.creatore_id WHERE $escludi")->fetch();
    $arrivati_da_sfida = (int) db()->query("SELECT COUNT(*) FROM utenti u WHERE $escludi AND u.da_sfida = 1")->fetchColumn();

    $media = function (array $v) { return $v ? array_sum($v) / count($v) : null; };
    $ritorni = count(array_filter($s['giorni_per_utente'], function ($giorni) { return count($giorni) >= 2; }));
    return [
        'sfide' => ['lanciate' => (int) $sfide['lanciate'], 'accettate' => (int) $sfide['accettate'],
                    'concluse' => (int) $sfide['concluse'], 'arrivati' => $arrivati_da_sfida],
        'dal' => $s['dal'],
        'contemporanei' => $contemporanei,
        'registrati' => $s['registrati'],
        'nuovi' => count($nuovi),
        'nuovi_dettaglio' => [
            'dispositivi' => (int) db()->query("SELECT COUNT(DISTINCT u.dispositivo_hash) FROM utenti u WHERE $nuovi_sql")->fetchColumn(),
            'iniziato' => count($giorni_nuovi),
            'finite' => [1 => $almeno($finite_nuovi, 1), 5 => $almeno($finite_nuovi, 5), 10 => $almeno($finite_nuovi, 10)],
            'tornati' => count(array_filter($giorni_nuovi, function ($giorni) { return count($giorni) >= 2; })),
        ],
        'dispositivi' => count($per_dispositivo),
        'con_dispositivo' => array_sum($per_dispositivo),
        'dispositivo_max' => $per_dispositivo ? max($per_dispositivo) : 0,
        'senza_dispositivo' => $s['registrati'] - array_sum($per_dispositivo),
        'hanno_giocato' => count($s['giorni_per_utente']),
        'oggi' => count($s['oggi']),
        'sette_giorni' => count($s['sette_giorni']),
        'iniziate' => $s['iniziate'],
        'finite' => $s['finite'],
        'abbandono' => $s['valutabili'] ? $s['abbandonate'] / $s['valutabili'] * 100 : null,
        'sessioni' => count($s['sessioni']),
        'fasce' => $fasce,
        'durata_media' => $media($durate),
        'finite_per_sessione' => $media($finite_sessione),
        'ritorno' => $s['giorni_per_utente'] ? $ritorni / count($s['giorni_per_utente']) * 100 : null,
        'traguardi' => $traguardi,
        'curva' => array_map($media, $curva),
        'curva_n' => array_map('count', $curva),
        'abbandoni_punto' => $s['abbandoni_punto'],
        'gol' => $gol,
        // imbuto: aperture da non registrati → registrati → almeno 1 partita iniziata → finite (1, 2, 5)
        'aperture_anonime' => (int) db()->query('SELECT COALESCE(SUM(anonime), 0) FROM visite')->fetchColumn(),
        'visite_dal' => ($v = db()->query('SELECT UNIX_TIMESTAMP(MIN(giorno)) FROM visite')->fetchColumn()) ? (int) $v : null,
        'con_finite' => [1 => count(array_filter($conta, function ($c) { return $c >= 1; })),
                         2 => count(array_filter($conta, function ($c) { return $c >= 2; })),
                         5 => count(array_filter($conta, function ($c) { return $c >= 5; }))],
    ];
}

function codice_valido(string $codice): bool
{
    return (bool) preg_match('/^\d{4}-\d{2}$/', $codice);
}

// Importa (o reimporta, sovrascrivendo) una stagione dal CSV. Restituisce il numero di righe importate.
function importa_stagione(string $codice): int
{
    $f = fopen(CARTELLA_DATI . $codice . '.csv', 'r');
    $intestazione = fgetcsv($f, 0, ';', '"', '');
    if (!$intestazione) {
        fclose($f);
        throw new RuntimeException("Il file $codice.csv sul server è vuoto: ricaricalo nella cartella dati/ e riprova");
    }
    $intestazione[0] = preg_replace('/^\xEF\xBB\xBF/', '', $intestazione[0]); // BOM di Excel
    if (array_map('trim', $intestazione) !== COLONNE) {
        throw new RuntimeException('Intestazione non valida, attesa: ' . implode(';', COLONNE));
    }

    $db = db();
    $db->beginTransaction();
    try {
        // Una stagione nuova entra subito nel gioco; reimportandola resta inclusa/esclusa com'era
        $db->prepare('INSERT INTO stagioni (codice, importata_il, attiva) VALUES (?, NOW(), 1) ON DUPLICATE KEY UPDATE importata_il = NOW()')->execute([$codice]);
        $st = $db->prepare('SELECT id FROM stagioni WHERE codice = ?');
        $st->execute([$codice]);
        $stagione_id = (int) $st->fetchColumn();
        $db->prepare('DELETE FROM statistiche WHERE stagione_id = ?')->execute([$stagione_id]);

        // LAST_INSERT_ID(id) fa restituire a lastInsertId() l'id anche quando la riga esiste già
        $squadra = $db->prepare('INSERT INTO squadre (nome) VALUES (?) ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)');
        $giocatore = $db->prepare('INSERT INTO giocatori (id_fantacalcio, nome) VALUES (?, ?) ON DUPLICATE KEY UPDATE nome = VALUES(nome), id = LAST_INSERT_ID(id)');
        $stat = $db->prepare('INSERT INTO statistiche (stagione_id, giocatore_id, squadra_id, ruolo, presenze, media_voto, fantamedia) VALUES (?, ?, ?, ?, ?, ?, ?)');

        $squadre = [];
        $n = 0;
        $riga = 1;
        while (($r = fgetcsv($f, 0, ';', '"', '')) !== false) {
            $riga++;
            if ($r === [null] || $r === ['']) {
                continue; // riga vuota
            }
            if (count($r) !== count(COLONNE)) {
                throw new RuntimeException("Riga $riga: attese " . count(COLONNE) . ' colonne');
            }
            [$id_fc, $nome, $nome_squadra, $ruolo, $presenze, $mv, $fm] = array_map('trim', $r);
            $ruolo = strtoupper($ruolo);
            $mv = str_replace(',', '.', $mv);
            $fm = str_replace(',', '.', $fm);
            if (!ctype_digit($id_fc) || $nome === '' || $nome_squadra === '' || !in_array($ruolo, ['P', 'D', 'C', 'A'], true)
                || !ctype_digit($presenze) || !is_numeric($mv) || !is_numeric($fm)) {
                throw new RuntimeException("Riga $riga non valida: " . implode(';', $r));
            }
            if (!isset($squadre[$nome_squadra])) {
                $squadra->execute([$nome_squadra]);
                $squadre[$nome_squadra] = (int) $db->lastInsertId();
            }
            $giocatore->execute([(int) $id_fc, $nome]);
            $stat->execute([$stagione_id, (int) $db->lastInsertId(), $squadre[$nome_squadra], $ruolo, (int) $presenze, $mv, $fm]);
            $n++;
        }
        $db->commit();
        return $n;
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    } finally {
        fclose($f);
    }
}

$messaggio = '';
$errore = '';

if (ADMIN_PASSWORD === '' || ADMIN_PASSWORD === 'cambiami') {
    exit('Imposta ADMIN_PASSWORD in config.php');
}
if (isset($_POST['password'])) {
    if (hash_equals(ADMIN_PASSWORD, (string) $_POST['password'])) {
        session_regenerate_id(true);
        $_SESSION['admin'] = true;
        $_SESSION['token'] = bin2hex(random_bytes(16));
    } else {
        $errore = 'Password errata';
    }
}
if (isset($_GET['esci'])) {
    unset($_SESSION['admin'], $_SESSION['token']);
}

if (!empty($_SESSION['admin'])) {
    try {
        crea_tabelle();
        $azione = $_POST['azione'] ?? '';
        if ($azione !== '' && !hash_equals($_SESSION['token'], (string) ($_POST['token'] ?? ''))) {
            throw new RuntimeException('Sessione scaduta, ricarica la pagina');
        }
        if ($azione === 'carica') {
            $codice = trim((string) ($_POST['codice'] ?? ''));
            if (!codice_valido($codice)) {
                throw new RuntimeException('Codice stagione non valido (formato 2025-26)');
            }
            if (($_FILES['csv']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                throw new RuntimeException('Caricamento del file non riuscito');
            }
            if (!move_uploaded_file($_FILES['csv']['tmp_name'], CARTELLA_DATI . $codice . '.csv')) {
                throw new RuntimeException('Impossibile salvare il file in dati/ (permessi della cartella?)');
            }
            $messaggio = "File $codice.csv caricato. Ora importalo.";
        } elseif ($azione === 'importa') {
            $codice = (string) ($_POST['codice'] ?? '');
            if (!codice_valido($codice) || !is_file(CARTELLA_DATI . $codice . '.csv')) {
                throw new RuntimeException('File non trovato');
            }
            $messaggio = 'Stagione ' . $codice . ' importata: ' . importa_stagione($codice) . ' righe.';
        } elseif ($azione === 'attiva') {
            // Include/esclude la stagione dal gioco
            db()->prepare('UPDATE stagioni SET attiva = 1 - attiva WHERE id = ?')->execute([(int) ($_POST['id'] ?? 0)]);
            $messaggio = 'Stagioni nel gioco aggiornate. Le partite in corso ripartono da zero.';
        } elseif ($azione === 'azzera') {
            // Cancella classifica, rose e statistiche d'uso; gli utenti restano registrati
            db()->beginTransaction();
            db()->exec('DELETE FROM partite_iniziate');
            db()->exec('DELETE FROM visite');
            db()->exec('DELETE FROM partite'); // le rose (partite_giocatori) si cancellano a cascata
            db()->exec('DELETE FROM gara_settimane'); // anche le settimane di gara già vinte
            db()->exec('DELETE FROM sfide'); // e le sfide tra amici, che senza partite non hanno più senso
            db()->exec('DELETE FROM gara_giornate');  // e le giornate vinte
            db()->commit();
            $messaggio = 'Classifica e statistiche azzerate.';
        } elseif ($azione === 'elimina_utente') {
            // Elimina un utente con tutte le sue partite (es. utenti di prova o nomi da moderare); il nome torna libero
            $nome = trim((string) ($_POST['nome'] ?? ''));
            $st = db()->prepare('SELECT id, nome FROM utenti WHERE nome = ?');
            $st->execute([$nome]);
            $u = $st->fetch();
            $st->closeCursor();
            if (!$u) {
                throw new RuntimeException('Nessun utente con nome "' . $nome . '"');
            }
            db()->beginTransaction();
            db()->prepare('DELETE FROM partite_iniziate WHERE utente_id = ?')->execute([$u['id']]);
            db()->prepare('DELETE FROM partite WHERE utente_id = ?')->execute([$u['id']]);
            db()->prepare('DELETE FROM utenti WHERE id = ?')->execute([$u['id']]);
            db()->commit();
            $messaggio = 'Utente "' . $u['nome'] . '" eliminato con tutte le sue partite.';
        } elseif ($azione === 'prova_email') {
            // Verifica che il server riesca a mandare gli avvisi (giocatori attivi oltre soglia)
            if (!invia_email_avviso(NOME_APP . ': email di prova', "Questa è una prova degli avvisi di " . NOME_APP . ".\n"
                    . 'Riceverai un\'email quando i giocatori attivi arrivano a ' . implode(' e a ', SOGLIE_AVVISO_ATTIVI) . ".\n")) {
                throw new RuntimeException('Il server non ha accettato l\'invio dell\'email (indirizzo in config.php: "' . EMAIL_AVVISI . '")');
            }
            $messaggio = 'Email di prova inviata a ' . EMAIL_AVVISI . ': controlla anche la cartella Spam.';
        }
    } catch (Throwable $e) {
        try { // annulla un'eventuale transazione a metà (senza nuovi errori se il database non risponde)
            if (db()->inTransaction()) {
                db()->rollBack();
            }
        } catch (Throwable $e2) {
        }
        $errore = $e->getMessage();
    }
    // Elenco sempre aggiornato, anche se l'azione qui sopra è andata in errore
    try {
        $stagioni = db()->query(
            'SELECT st.id, st.codice, st.attiva, st.importata_il, COUNT(s.id) AS righe
             FROM stagioni st LEFT JOIN statistiche s ON s.stagione_id = st.id
             GROUP BY st.id, st.codice, st.attiva, st.importata_il ORDER BY st.codice DESC')->fetchAll();
    } catch (Throwable $e) {
        $errore = $errore ?: $e->getMessage();
        $stagioni = [];
    }
    try {
        $uso = statistiche_uso();
    } catch (Throwable $e) {
        $uso = null;
        $errore = $errore ?: 'Statistiche non disponibili: ' . $e->getMessage();
    }
    $file_csv = array_map(function ($p) { return basename($p, '.csv'); }, glob(CARTELLA_DATI . '*.csv') ?: []);
    $file_csv = array_values(array_filter($file_csv, 'codice_valido'));
    rsort($file_csv);
}
?>
<!DOCTYPE html>
<html lang="it">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h(NOME_APP) ?> · Admin</title>
<style>
  body { font-family: system-ui, sans-serif; background: #0d1b2a; color: #fff; max-width: 430px; margin: 0 auto; padding: 16px; }
  h1 { font-size: 20px; margin-bottom: 12px; } h2 { font-size: 16px; margin: 20px 0 8px; }
  table { width: 100%; border-collapse: collapse; font-size: 14px; } td, th { padding: 6px 4px; text-align: left; border-bottom: 1px solid #1b2d44; }
  input, button { font: inherit; padding: 8px; border-radius: 6px; border: 0; }
  button { background: #ffd166; color: #0d1b2a; font-weight: 700; }
  form.inline { display: inline; }
  .msg { padding: 10px; border-radius: 8px; background: #1f5f3a; margin-bottom: 12px; }
  .err { padding: 10px; border-radius: 8px; background: #7a1f1f; margin-bottom: 12px; }
  .hint { font-size: 12px; opacity: .6; margin-top: 6px; }
  a { color: #8ecae6; }
</style>
</head>
<body>
<h1><?= h(NOME_APP) ?> · Admin</h1>
<?php if ($messaggio): ?><p class="msg"><?= h($messaggio) ?></p><?php endif; ?>
<?php if ($errore): ?><p class="err"><?= h($errore) ?></p><?php endif; ?>

<?php if (empty($_SESSION['admin'])): ?>
  <form method="post">
    <input type="password" name="password" placeholder="Password" autofocus>
    <button>Entra</button>
  </form>
<?php else: ?>
  <?php if ($uso): ?>
    <?php
      $n = function ($v, $dec = 0, $suf = '') { return $v === null ? '–' : number_format($v, $dec, ',', '.') . $suf; };
      $perc = function ($a, $b) use ($n) { return $b ? $n($a / $b * 100, 0, '%') : '–'; };
    ?>
    <h2>Come giocano gli utenti</h2>
    <p class="hint">Dati complessivi, senza dettaglio per persona<?= $uso['dal'] ? ', dal ' . date('d/m/Y', $uso['dal']) : '' ?>.
      Sessione = partite con meno di 30 minuti di pausa tra una e l'altra.
      Dispositivo = telefono o computer riconosciuto da un codice a caso che resta anche cambiando nome utente
      (chi cancella i dati del browser conta come dispositivo nuovo); chi si era registrato prima del
      <?= date('d/m', ARRIVO_DISPOSITIVI) ?> viene riconosciuto quando riapre il sito, quindi i "vecchi utenti non ancora tornati" possono solo scendere.
      Attivo = ha iniziato o finito una partita negli ultimi 5 minuti: TopHost regge circa 15-20 giocatori contemporanei,
      da <?= (int) (defined('SOGLIE_AVVISO_ATTIVI') ? SOGLIE_AVVISO_ATTIVI[0] : 10) ?> in su (giallo) conviene preparare il trasloco su un VPS.</p>
    <table>
      <?php $c = $uso['contemporanei'];
            $soglie_attivi = defined('SOGLIE_AVVISO_ATTIVI') ? SOGLIE_AVVISO_ATTIVI : [10, 15]; // giallo e rosso come gli avvisi email ?>
      <tr><td>Giocatori attivi in questo momento</td>
        <td><b style="font-size:20px;color:<?= $c['ora'] >= $soglie_attivi[1] ? '#ff6b6b' : ($c['ora'] >= $soglie_attivi[0] ? '#ffd166' : '#fff') ?>"><?= $c['ora'] ?></b></td></tr>
      <tr><td>Picco di oggi · picco di sempre</td>
        <td><b><?= $c['picco_oggi'][0] ?></b><?= $c['picco_oggi'][1] ? ' (' . date('H:i', $c['picco_oggi'][1]) . ')' : '' ?> ·
          <b><?= $c['picco_sempre'][0] ?></b><?= $c['picco_sempre'][1] ? ' (' . date('d/m H:i', $c['picco_sempre'][1]) . ')' : '' ?></td></tr>
      <tr><td>Utenti registrati</td><td><b><?= $uso['registrati'] ?></b></td></tr>
      <tr><td>…di cui nuovi dal <?= date('d/m', ARRIVO_DISPOSITIVI) ?></td><td><b><?= $uso['nuovi'] ?></b></td></tr>
      <tr><td>Dispositivi riconosciuti</td>
        <td><b><?= $uso['dispositivi'] ?></b> <span class="hint">(per <?= $uso['con_dispositivo'] ?> utenti)</span></td></tr>
      <tr><td>Vecchi utenti non ancora tornati</td><td><b><?= $uso['senza_dispositivo'] ?></b></td></tr>
      <tr><td>Massimo di utenti creati da un solo dispositivo</td><td><b><?= $uso['dispositivo_max'] ?></b></td></tr>
      <tr><td>Hanno iniziato almeno una partita</td><td><b><?= $uso['hanno_giocato'] ?></b></td></tr>
      <tr><td>Attivi oggi · negli ultimi 7 giorni</td><td><b><?= $uso['oggi'] ?> · <?= $uso['sette_giorni'] ?></b></td></tr>
      <tr><td>Tornano a giocare un altro giorno</td><td><b><?= $n($uso['ritorno'], 0, '%') ?></b></td></tr>
      <tr><td>Partite iniziate · finite</td><td><b><?= $uso['iniziate'] ?> · <?= $uso['finite'] ?></b></td></tr>
      <tr><td>Partite abbandonate a metà</td><td><b><?= $n($uso['abbandono'], 0, '%') ?></b></td></tr>
      <tr><td>Sessioni di gioco</td><td><b><?= $uso['sessioni'] ?></b></td></tr>
      <tr><td>Durata media di una sessione</td><td><b><?= $n($uso['durata_media'], 0, ' min') ?></b></td></tr>
      <tr><td>Partite finite per sessione (media)</td><td><b><?= $n($uso['finite_per_sessione'], 1) ?></b></td></tr>
    </table>
    <h2>Partite per sessione</h2>
    <table>
      <?php foreach ($uso['fasce'] as $fascia => $quante): ?>
        <tr><td><?= h($fascia) ?> partit<?= (string) $fascia === '1' ? 'a' : 'e' ?></td>
            <td><b><?= $perc($quante, $uso['sessioni']) ?></b> <span class="hint">(<?= $quante ?>)</span></td></tr>
      <?php endforeach; ?>
    </table>
    <h2>Si fermano dopo un traguardo?</h2>
    <table>
      <?php foreach ($uso['traguardi'] as $soglia => $t): ?>
        <tr><td>Sessioni in cui si fa <?= $soglia ?>+</td><td><b><?= $t['sessioni'] ?></b></td></tr>
        <tr><td>…e si smette subito dopo</td><td><b><?= $perc($t['smette'], $t['sessioni']) ?></b></td></tr>
      <?php endforeach; ?>
    </table>
    <h2>Dall'apertura alla seconda partita</h2>
    <table>
      <tr><td>Aperture della pagina da non registrati<?= $uso['visite_dal'] ? ' (dal ' . date('d/m/Y', $uso['visite_dal']) . ')' : '' ?></td>
          <td><b><?= $uso['aperture_anonime'] ?></b></td></tr>
      <tr><td>Registrati</td><td><b><?= $uso['registrati'] ?></b></td></tr>
      <tr><td>…hanno iniziato almeno 1 partita</td><td><b><?= $uso['hanno_giocato'] ?></b> <span class="hint">(<?= $perc($uso['hanno_giocato'], $uso['registrati']) ?>)</span></td></tr>
      <?php foreach ($uso['con_finite'] as $quante => $utenti): ?>
        <tr><td>…hanno finito almeno <?= $quante ?> partit<?= $quante === 1 ? 'a' : 'e' ?></td>
            <td><b><?= $utenti ?></b> <span class="hint">(<?= $perc($utenti, $uso['registrati']) ?>)</span></td></tr>
      <?php endforeach; ?>
    </table>
    <p class="hint">Le aperture contano le volte in cui la pagina viene aperta (anche più volte dalla stessa persona), non le persone.</p>

    <?php $nd = $uso['nuovi_dettaglio']; ?>
    <h2>I nuovi utenti (dal <?= date('d/m', ARRIVO_DISPOSITIVI) ?>)</h2>
    <table>
      <tr><td>Registrati</td><td><b><?= $uso['nuovi'] ?></b></td></tr>
      <tr><td>…da quanti dispositivi diversi</td><td><b><?= $nd['dispositivi'] ?></b></td></tr>
      <tr><td>…hanno iniziato almeno 1 partita</td><td><b><?= $nd['iniziato'] ?></b> <span class="hint">(<?= $perc($nd['iniziato'], $uso['nuovi']) ?>)</span></td></tr>
      <?php foreach ($nd['finite'] as $quante => $utenti): ?>
        <tr><td>…hanno finito almeno <?= $quante ?> partit<?= $quante === 1 ? 'a' : 'e' ?></td>
            <td><b><?= $utenti ?></b> <span class="hint">(<?= $perc($utenti, $uso['nuovi']) ?>)</span></td></tr>
      <?php endforeach; ?>
      <tr><td>…sono tornati a giocare un altro giorno</td><td><b><?= $nd['tornati'] ?></b> <span class="hint">(<?= $perc($nd['tornati'], $uso['nuovi']) ?>)</span></td></tr>
    </table>
    <p class="hint">Solo chi si è registrato dopo il <?= date('d/m', ARRIVO_DISPOSITIVI) ?>. Chi si è registrato oggi non può ancora essere
      "tornato un altro giorno": quel numero va guardato dopo qualche giorno.</p>

    <?php $sf = $uso['sfide']; ?>
    <h2>Sta funzionando la sfida all'amico?</h2>
    <table>
      <tr><td>Nuovi utenti arrivati da una sfida</td><td><b><?= $sf['arrivati'] ?></b></td></tr>
      <tr><td>Sfide lanciate</td><td><b><?= $sf['lanciate'] ?></b></td></tr>
      <tr><td>…accettate da un amico</td><td><b><?= $sf['accettate'] ?></b> <span class="hint">(<?= $perc($sf['accettate'], $sf['lanciate']) ?>)</span></td></tr>
      <tr><td>…concluse con un risultato</td><td><b><?= $sf['concluse'] ?></b> <span class="hint">(<?= $perc($sf['concluse'], $sf['lanciate']) ?>)</span></td></tr>
    </table>
    <p class="hint">"Arrivati da una sfida" = chi si è registrato aprendo il link di una sfida. Chi si registra da solo e poi scrive
      un codice non conta. Le rivincite contano tra le sfide lanciate.</p>

    <h2>A che punto abbandonano?</h2>
    <table>
      <?php foreach ($uso['abbandoni_punto'] as $punto => $quante): ?>
        <tr><td><?= h(ucfirst($punto)) ?></td>
            <td><b><?= $perc($quante, array_sum($uso['abbandoni_punto'])) ?></b> <span class="hint">(<?= $quante ?>)</span></td></tr>
      <?php endforeach; ?>
    </table>

    <h2>Punteggi in gol</h2>
    <table>
      <?php foreach ($uso['gol'] as $g => $quante): ?>
        <tr><td><?= $g ?> gol<?= $g > 0 ? ' (da ' . SOGLIE_GOL[$g - 1] . ')' : ' (sotto ' . SOGLIE_GOL[0] . ')' ?></td>
            <td><b><?= $perc($quante, array_sum($uso['gol'])) ?></b> <span class="hint">(<?= $quante ?>)</span></td></tr>
      <?php endforeach; ?>
    </table>

    <h2>Si impara giocando?</h2>
    <table>
      <?php foreach ($uso['curva'] as $quale => $m): ?>
        <tr><td>Punteggio medio alla <?= h($quale) ?> partita</td>
            <td><b><?= $n($m, 2) ?></b> <span class="hint">(<?= $uso['curva_n'][$quale] ?>)</span></td></tr>
      <?php endforeach; ?>
    </table>
  <?php endif; ?>

  <h2>Stagioni nel database</h2>
  <?php if (!$stagioni): ?><p class="hint">Nessuna stagione: importane una qui sotto.</p><?php endif; ?>
  <table>
    <?php foreach ($stagioni as $s): ?>
      <tr>
        <td><?= h($s['codice']) ?></td>
        <td><?= (int) $s['righe'] ?> giocatori</td>
        <td>
          <?= $s['attiva'] ? '<b>nel gioco</b>' : 'esclusa' ?>
          <form method="post" class="inline">
            <input type="hidden" name="token" value="<?= h($_SESSION['token']) ?>">
            <input type="hidden" name="azione" value="attiva"><input type="hidden" name="id" value="<?= (int) $s['id'] ?>">
            <button><?= $s['attiva'] ? 'Escludi' : 'Includi' ?></button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
  </table>

  <h2>File CSV in dati/</h2>
  <table>
    <?php foreach ($file_csv as $codice): ?>
      <tr>
        <td><?= h($codice) ?>.csv <span class="hint">(<?= round(filesize(CARTELLA_DATI . $codice . '.csv') / 1024) ?> KB)</span></td>
        <td>
          <form method="post" class="inline" onsubmit="return confirm('Importare <?= h($codice) ?>? Se la stagione esiste già, le sue statistiche vengono sostituite.')">
            <input type="hidden" name="token" value="<?= h($_SESSION['token']) ?>">
            <input type="hidden" name="azione" value="importa"><input type="hidden" name="codice" value="<?= h($codice) ?>">
            <button>Importa</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
  </table>

  <h2>Carica un nuovo CSV</h2>
  <form method="post" enctype="multipart/form-data">
    <input type="hidden" name="token" value="<?= h($_SESSION['token']) ?>">
    <input type="hidden" name="azione" value="carica">
    <input name="codice" placeholder="Stagione, es. 2026-27" required pattern="\d{4}-\d{2}">
    <input type="file" name="csv" accept=".csv" required>
    <button>Carica</button>
  </form>
  <p class="hint">Colonne (separatore ;): <?= h(implode(';', COLONNE)) ?></p>

  <h2>Manutenzione</h2>
  <form method="post" onsubmit="return confirm('Cancellare TUTTA la classifica, le rose e le statistiche d\'uso? Non si può annullare.')">
    <input type="hidden" name="token" value="<?= h($_SESSION['token']) ?>">
    <input type="hidden" name="azione" value="azzera">
    <button>Azzera classifica e statistiche</button>
  </form>
  <form method="post" style="margin-top:10px" onsubmit="return confirm('Eliminare questo utente con tutte le sue partite?')">
    <input type="hidden" name="token" value="<?= h($_SESSION['token']) ?>">
    <input type="hidden" name="azione" value="elimina_utente">
    <input name="nome" placeholder="Nome utente" required>
    <button>Elimina utente</button>
  </form>
  <p class="hint">Gli utenti restano registrati dopo l'azzeramento; "Elimina utente" libera anche il nome.</p>

  <?php if (defined('EMAIL_AVVISI')): // serve il config.php aggiornato ?>
  <h2>Avvisi via email</h2>
  <form method="post">
    <input type="hidden" name="token" value="<?= h($_SESSION['token']) ?>">
    <input type="hidden" name="azione" value="prova_email">
    <button>Invia email di prova</button>
  </form>
  <p class="hint">Arriva un'email a <?= h(EMAIL_AVVISI) ?> quando i giocatori attivi sono almeno <?= h(implode(' e poi ', SOGLIE_AVVISO_ATTIVI)) ?>
    (al massimo un avviso per soglia ogni <?= (int) (PAUSA_AVVISI / 3600) ?> ore). Indirizzo e soglie si cambiano in config.php.</p>
  <?php endif; ?>

  <p style="margin-top:24px"><a href="index.php">Vai al gioco</a> · <a href="?esci=1">Esci</a></p>
<?php endif; ?>
</body>
</html>
