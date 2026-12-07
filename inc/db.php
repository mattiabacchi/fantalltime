<?php
// Compatibile PHP 7.4+ e MySQL 5.7 (versioni disponibili su TopHost)
require_once __DIR__ . '/../config.php';

// Numero dell'errore MySQL di un'eccezione (es. 1040 = troppi collegamenti), 0 se non è un errore MySQL
function codice_mysql(Throwable $e): int
{
    if (!$e instanceof PDOException) {
        return 0;
    }
    if (!empty($e->errorInfo[1])) {
        return (int) $e->errorInfo[1];
    }
    return preg_match('/\[(\d{4})\]/', $e->getMessage(), $m) ? (int) $m[1] : 0;
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        // Il piano TopHost permette solo 4 collegamenti al database nello stesso istante: se sono tutti occupati
        // (errore 1040, "Too many connections") si riprova ad aprire il collegamento fino a 3 volte, con pause brevi e
        // un po' casuali. Si riprova solo l'apertura del collegamento, mai le query: niente rischio di scritture doppie.
        $pause = [150, 400, 900]; // millisecondi, più 0-100 a caso
        for ($tentativo = 1; ; $tentativo++) {
            try {
                $pdo = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    // Prepared statement "emulati" (default di PDO): più robusti sugli hosting condivisi come TopHost
                    PDO::ATTR_EMULATE_PREPARES => true,
                ]);
                break;
            } catch (PDOException $e) {
                if (codice_mysql($e) !== 1040 || $tentativo > count($pause)) {
                    throw $e;
                }
                usleep(($pause[$tentativo - 1] + random_int(0, 100)) * 1000);
            }
        }
        if ($tentativo > 1) {
            // riga corta in inc/errori.log: serve a sapere quanto spesso il database è pieno
            @file_put_contents(__DIR__ . '/errori.log', date('Y-m-d H:i:s') . " 1040 superato al tentativo $tentativo\n\n", FILE_APPEND);
        }
    }
    return $pdo;
}

function crea_tabelle(): void
{
    // Arrivo delle rose consultabili: se la tabella non c'è ancora, la classifica riparte da zero
    // (così tutte le partite in classifica hanno la rosa salvata)
    $prima_delle_rose = db()->query("SHOW TABLES LIKE 'partite'")->fetch()
        && !db()->query("SHOW TABLES LIKE 'partite_giocatori'")->fetch();
    foreach (explode(';', file_get_contents(__DIR__ . '/schema.sql')) as $sql) {
        if (trim(preg_replace('/^--.*$/m', '', $sql)) !== '') {
            db()->exec($sql);
        }
    }
    // Aggiornamenti per database creati con versioni precedenti
    if (!db()->query("SHOW COLUMNS FROM partite LIKE 'modulo'")->fetch()) {
        // le partite giocate prima dei moduli erano tutte 4-3-3
        db()->exec("ALTER TABLE partite ADD COLUMN modulo VARCHAR(5) NOT NULL DEFAULT '4-3-3' AFTER stagione_id");
    }
    if (!db()->query("SHOW COLUMNS FROM statistiche LIKE 'media_voto'")->fetch()) {
        // si valorizza reimportando la stagione da admin.php
        db()->exec('ALTER TABLE statistiche ADD COLUMN media_voto DECIMAL(4,2) NOT NULL DEFAULT 0 AFTER presenze');
    }
    if (!db()->query("SHOW COLUMNS FROM partite LIKE 'bonus_difesa'")->fetch()) {
        // Arrivo del modificatore difesa: la classifica riparte da zero con le nuove regole
        db()->exec('DELETE FROM partite');
        db()->exec('ALTER TABLE partite ADD COLUMN bonus_difesa TINYINT NOT NULL DEFAULT 0 AFTER totale');
    }
    if ($prima_delle_rose) {
        db()->exec('DELETE FROM partite');
    }
    if (!db()->query("SHOW INDEX FROM partite WHERE Key_name = 'idx_utente_totale'")->fetch()) {
        // classifica con un punteggio per utente: velocizza la ricerca del record di ognuno
        db()->exec('ALTER TABLE partite ADD KEY idx_utente_totale (utente_id, totale)');
    }
    if (!db()->query("SHOW INDEX FROM partite WHERE Key_name = 'idx_modulo_totale'")->fetch()) {
        // record per modulo in classifica
        db()->exec('ALTER TABLE partite ADD KEY idx_modulo_totale (modulo, totale)');
    }
    if (db()->query("SHOW COLUMNS FROM partite LIKE 'bonus_difesa5'")->fetch()) {
        // Arrivo del bonus fisso anche per la difesa a 3: la colonna della difesa a 5 diventa bonus_fisso (valori conservati)
        db()->exec('ALTER TABLE partite CHANGE bonus_difesa5 bonus_fisso TINYINT NOT NULL DEFAULT 0');
    }
    if (!db()->query("SHOW COLUMNS FROM partite LIKE 'bonus_capitano'")->fetch()) {
        // Arrivo di capitano e bonus fissi: la classifica resta (le partite vecchie hanno questi bonus a 0)
        db()->exec('ALTER TABLE partite ADD COLUMN bonus_fisso TINYINT NOT NULL DEFAULT 0 AFTER bonus_difesa,
                    ADD COLUMN bonus_capitano TINYINT NOT NULL DEFAULT 0 AFTER bonus_fisso');
    }
    if (!db()->query("SHOW COLUMNS FROM partite_giocatori LIKE 'capitano'")->fetch()) {
        db()->exec('ALTER TABLE partite_giocatori ADD COLUMN capitano TINYINT(1) NOT NULL DEFAULT 0 AFTER fantamedia');
    }
    if (!db()->query("SHOW COLUMNS FROM partite_iniziate LIKE 'scelte'")->fetch()) {
        // giocatori scelti in ogni partita iniziata: dice a che punto si abbandona
        db()->exec('ALTER TABLE partite_iniziate ADD COLUMN scelte TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER partita_id');
    }
    if (!db()->query("SHOW COLUMNS FROM utenti LIKE 'dispositivo_hash'")->fetch()) {
        // codice del dispositivo: gli utenti già registrati lo ricevono alla prossima apertura della pagina
        db()->exec('ALTER TABLE utenti ADD COLUMN dispositivo_hash CHAR(64) NULL AFTER token_hash,
                    ADD KEY idx_dispositivo (dispositivo_hash)');
    }
    if (!db()->query("SHOW COLUMNS FROM partite LIKE 'gara_giorno'")->fetch()) {
        // Arrivo della gara del giorno: le partite giocate prima non contano per nessuna gara (la classifica di sempre resta)
        db()->exec('ALTER TABLE partite ADD COLUMN gara_giorno DATE NULL AFTER giocata_il,
                    ADD KEY idx_gara (gara_giorno, utente_id, totale)');
    }
    if (!db()->query("SHOW COLUMNS FROM partite_iniziate LIKE 'gara_giorno'")->fetch()) {
        db()->exec('ALTER TABLE partite_iniziate ADD COLUMN gara_giorno DATE NULL AFTER scelte,
                    ADD KEY idx_utente_gara (utente_id, gara_giorno)');
    }
    if (!db()->query("SHOW COLUMNS FROM partite_iniziate LIKE 'sfida_id'")->fetch()) {
        // Arrivo della sfida a un amico: ogni partita iniziata può essere una delle partite di una sfida
        db()->exec('ALTER TABLE partite_iniziate ADD COLUMN sfida_id INT UNSIGNED NULL AFTER gara_giorno,
                    ADD KEY idx_sfida (sfida_id, utente_id)');
    }
    if (!db()->query("SHOW COLUMNS FROM utenti LIKE 'da_sfida'")->fetch()) {
        // chi si registra arrivando dal link di una sfida: solo per la statistica in admin (gli utenti di prima restano a 0)
        db()->exec('ALTER TABLE utenti ADD COLUMN da_sfida TINYINT(1) NOT NULL DEFAULT 0 AFTER dispositivo_hash');
    }
    if (!db()->query("SHOW COLUMNS FROM utenti LIKE 'campo'")->fetch()) {
        // campo scelto dal giocatore: tutti partono dal campo verde di sempre (stadium)
        db()->exec("ALTER TABLE utenti ADD COLUMN campo VARCHAR(10) NOT NULL DEFAULT 'stadium' AFTER da_sfida");
    }
}

// Giocatori attivi adesso: utenti diversi che hanno iniziato o finito una partita negli ultimi 5 minuti
// (esclusi gli utenti di prova test_claude...)
function giocatori_attivi(): int
{
    return (int) db()->query(
        "SELECT COUNT(DISTINCT x.utente_id)
         FROM (SELECT utente_id FROM partite_iniziate WHERE iniziata_il >= NOW() - INTERVAL 5 MINUTE
               UNION SELECT utente_id FROM partite WHERE giocata_il >= NOW() - INTERVAL 5 MINUTE) x
         JOIN utenti u ON u.id = x.utente_id
         WHERE u.nome NOT LIKE 'test\\_claude%'")->fetchColumn();
}

// Manda un'email all'indirizzo degli avvisi (config.php); false se manca l'indirizzo o il server non accetta l'invio
function invia_email_avviso(string $oggetto, string $testo): bool
{
    if (!defined('EMAIL_AVVISI') || EMAIL_AVVISI === '') {
        return false;
    }
    $dominio = preg_replace('/^www\./', '', preg_replace('/[^a-z0-9.\-]/i', '', $_SERVER['HTTP_HOST'] ?? 'sportfantasy.it'));
    $intestazioni = 'From: ' . NOME_APP . ' <avvisi@' . $dominio . ">\r\n"
        . "MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit";
    return @mail(EMAIL_AVVISI, '=?UTF-8?B?' . base64_encode($oggetto) . '?=', $testo, $intestazioni);
}

// Chiamata a ogni partita iniziata: se i giocatori attivi raggiungono una soglia di SOGLIE_AVVISO_ATTIVI manda un'email.
// Lo stato (quando e per quale soglia è partito l'ultimo avviso) sta in inc/avvisi.json, così non arrivano email a raffica.
function avvisa_se_tanti_attivi(): void
{
    if (!defined('EMAIL_AVVISI') || EMAIL_AVVISI === '') {
        return;
    }
    $attivi = giocatori_attivi();
    $livello = count(array_filter(SOGLIE_AVVISO_ATTIVI, function ($soglia) use ($attivi) { return $attivi >= $soglia; }));
    if ($livello === 0) {
        return;
    }
    $file = __DIR__ . '/avvisi.json';
    $stato = json_decode((string) @file_get_contents($file), true) ?: ['quando' => 0, 'livello' => 0];
    $in_pausa = time() - (int) $stato['quando'] < PAUSA_AVVISI;
    if ($in_pausa && $livello <= (int) $stato['livello']) {
        return; // già avvisato da poco per questa soglia (o una più alta)
    }
    // si segna subito l'avviso: se due richieste arrivano insieme parte una sola email
    file_put_contents($file, json_encode(['quando' => time(), 'livello' => $livello]), LOCK_EX);
    $urgente = $livello === count(SOGLIE_AVVISO_ATTIVI);
    invia_email_avviso(
        NOME_APP . ': ' . $attivi . ' giocatori attivi' . ($urgente ? ' (URGENTE)' : ''),
        "In questo momento stanno giocando $attivi persone (partite iniziate o finite negli ultimi 5 minuti).\n\n"
        . ($urgente ? "Siamo vicini al limite di TopHost (circa 15-20 giocatori contemporanei): il sito potrebbe rallentare.\n"
                    : "TopHost regge circa 15-20 giocatori contemporanei: conviene preparare il passaggio a un VPS.\n")
        . "\nControlla l'admin: https://" . ($_SERVER['HTTP_HOST'] ?? 'www.sportfantasy.it') . "/admin.php\n");
}

// Stagioni incluse nel gioco (attiva = 1), dalla più vecchia alla più recente; vuoto se non ce n'è nessuna
function stagioni_attive(): array
{
    return db()->query('SELECT id, codice FROM stagioni WHERE attiva = 1 ORDER BY codice')->fetchAll();
}
