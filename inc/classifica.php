<?php
// La classifica: un solo punteggio per utente (il suo record), record per modulo, posizione di sempre
// e la rosa salvata di una partita.
// Lo carica api.php con require: da solo non fa niente.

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
    // Prima il punteggio più alto di ogni modulo (m), poi la partita che l'ha fatto e, a parità, la più vecchia.
    // Dal 2 dicembre 2026: prima ogni partita veniva confrontata con tutte quelle del suo modulo (2,3 s con 6.600
    // partite, misurato sulla copia di prova); così bastano pochi millesimi. Stesso risultato, anche con MySQL 5.7.
    $righe = db()->query(
        'SELECT p.id, p.utente_id, p.modulo, p.totale, u.nome,
                EXISTS (SELECT 1 FROM partite_giocatori pg WHERE pg.partita_id = p.id) AS con_rosa
         FROM (SELECT modulo, MAX(totale) AS totale FROM partite GROUP BY modulo) m
         JOIN partite p ON p.modulo = m.modulo AND p.totale = m.totale
         JOIN utenti u ON u.id = p.utente_id
         WHERE p.id = (SELECT MIN(q.id) FROM partite q WHERE q.modulo = m.modulo AND q.totale = m.totale)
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
