<?php
// La sfida a un amico (uno contro uno).
// Lo carica api.php con require: da solo non fa niente.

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
        throw new ErroreGioco('Nessuna sfida con questo codice: forse è stata eliminata, oppure il codice è scritto male');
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
// Se nessuno l'ha ancora accettata, la sfida si cancella davvero dal database. Se l'altro ha già un punteggio, cioè ha
// finito almeno una partita, conta come sconfitta per chi lascia. Altrimenti la sfida è annullata, senza risultato.
function sfida_lascia(array $utente): void
{
    $uid = (int) $utente['id'];
    $s = sfida_mia_aperta($uid);
    if (!$s) {
        throw new ErroreGioco('Non hai una sfida aperta');
    }
    // "Elimina sfida" prima che un amico accetti: la sfida non serve più a nessuno e si cancella (la D del CRUD).
    // Si cancella solo se è sua e ancora in attesa: se l'amico l'ha accettata proprio adesso, si va avanti come sotto.
    if ($s['stato'] === 'attesa' && (int) $s['creatore_id'] === $uid) {
        $st = db()->prepare("DELETE FROM sfide WHERE id = ? AND creatore_id = ? AND stato = 'attesa'");
        $st->execute([$s['id'], $uid]);
        if ($st->rowCount() === 1) {
            // la partita che aveva già giocato per la sfida resta una partita normale: si toglie solo il numero della sfida
            db()->prepare('UPDATE partite_iniziate SET sfida_id = NULL WHERE sfida_id = ?')->execute([$s['id']]);
            return;
        }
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
