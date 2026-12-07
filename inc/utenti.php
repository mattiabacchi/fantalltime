<?php
// Gli utenti: chi è l'utente di questo telefono (cookie), registrazione, campo scelto, codice del dispositivo.
// Lo carica api.php con require: da solo non fa niente.

// Campi che il giocatore può scegliere (i colori li ha la pagina). Il primo è quello di tutti all'inizio
const CAMPI = ['stadium', 'arena', 'futsal', 'beach'];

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
    if (nome_vietato($nome)) {
        throw new ErroreGioco('Questo nome non è permesso, scegline un altro'); // non dice quale parola: non si impara a girarci intorno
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

// Il campo scelto dall'utente. Non deve mai bloccare il gioco: se il database non ha ancora la colonna
// (admin.php non ancora aperto dopo l'aggiornamento) o qualcosa va storto, è il campo di tutti
function campo_utente(?array $utente): string
{
    if (!$utente) {
        return CAMPI[0];
    }
    try {
        $st = db()->prepare('SELECT campo FROM utenti WHERE id = ?');
        $st->execute([$utente['id']]);
        $campo = $st->fetchColumn();
        $st->closeCursor();
        return in_array($campo, CAMPI, true) ? $campo : CAMPI[0];
    } catch (Throwable $e) {
        error_log(NOME_APP . ' campo: ' . $e);
        return CAMPI[0];
    }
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
