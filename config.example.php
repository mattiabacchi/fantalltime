<?php
// Nome dell'applicazione mostrato nelle pagine
define('NOME_APP', 'FantAllTime');

// MODELLO: copialo in config.php e metti i dati del tuo database. config.php non va mai su GitHub.
define('DB_HOST', 'localhost');
define('DB_NAME', 'fantalltime');
define('DB_USER', 'fantalltime');
define('DB_PASS', 'QUI_LA_PASSWORD_DEL_DATABASE');

// Password della pagina admin.php (importazione stagioni). Finché resta "cambiami" la pagina è bloccata.
define('ADMIN_PASSWORD', 'cambiami');

// Presenze minime perché un giocatore sia sceglibile
define('MIN_PRESENZE', 10);

// Modificatore difesa (solo difesa a 4 e a 5): media MV minima (portiere + 3 migliori difensori) per ottenere
// i bonus di BONUS_DIFESA. Bonus fissi, sempre: difesa a 3 BONUS_DIFESA_A_3, difesa a 5 BONUS_DIFESA_A_5.
// Capitano: nominato durante il draft, vale BONUS_CAPITANO in base alla sua MV (soglie SOGLIE_CAPITANO).
// Tarati con simulazioni di giocatori esperti sulle medie dal 2015/16 al 2025/26 e sulle partite vere:
// 3-4-3, 4-3-3 e 5-3-2 hanno probabilità vicine di fare 86, 87 e 88 punti.
define('SOGLIE_DIFESA', [6.20, 6.30, 6.40]);
define('BONUS_DIFESA', [1, 3, 5]);
define('BONUS_DIFESA_A_3', 3);
define('BONUS_DIFESA_A_5', 2);
define('SOGLIE_CAPITANO', [6.50, 6.70, 6.80]);
define('BONUS_CAPITANO', [1, 2, 3]);

// Top 11: la squadra ideale (il miglior 4-3-3 possibile con le regole attuali): [nome, squadra, stagione].
// Sono solo un riconoscimento (cerchio rosa e etichetta "TOP 11"): non danno punti.
define('TOP_11', [
    ['Higuain', 'Napoli', '2015-16'], ['Immobile', 'Lazio', '2019-20'], ['Mertens', 'Napoli', '2016-17'],
    ['Gomez', 'Atalanta', '2016-17'], ['Orsolini', 'Bologna', '2024-25'], ['Kvaratskhelia', 'Napoli', '2022-23'],
    ['Dimarco', 'Inter', '2025-26'], ['Gosens', 'Atalanta', '2019-20'], ['Ghoulam', 'Napoli', '2017-18'], ['Hakimi', 'Inter', '2020-21'],
    ['Mirante', 'Roma', '2018-19'],
]);

// Avviso via email quando giocano in tanti nello stesso momento (TopHost regge circa 15-20 giocatori contemporanei).
// Parte un'email alla prima soglia raggiunta e un'altra se si arriva alla successiva, poi silenzio per PAUSA_AVVISI secondi.
// EMAIL_AVVISI vuota = nessun avviso.
define('EMAIL_AVVISI', '');
define('SOGLIE_AVVISO_ATTIVI', [8, 12]);
define('PAUSA_AVVISI', 3 * 3600);

// Respin a partita: ognuno rigira l'annata (stessa squadra) o la squadra (stessa annata) dell'ultimo sorteggio
define('RESPIN_PER_PARTITA', 4);

// Gara del giorno e della settimana (orari italiani). Ogni giorno contano le prime PARTITE_GARA_AL_GIORNO partite di
// ogni giocatore, da quando sceglie il modulo: il suo punteggio migliore tra quelle entra nella classifica del giorno.
// I primi del giorno prendono i punti di PUNTI_GARA (1°, 2°, 3°...), che si sommano dal lunedì alla domenica:
// chi ne ha di più a mezzanotte di domenica vince la settimana. GARA_INIZIO = primo giorno di gara (anno-mese-giorno).
define('PARTITE_GARA_AL_GIORNO', 5);
define('PUNTI_GARA', [25, 18, 15, 12, 10, 8, 6, 4, 2, 1]);
define('GARA_INIZIO', '2026-10-08');

// Sfida a un amico: uno contro uno, ognuno gioca PARTITE_SFIDA partite (le prossime che fa) e vale la migliore.
// Dal 14 ottobre 2026 una partita sola (prima erano 3): i testi del gioco si adattano da soli al numero
define('PARTITE_SFIDA', 1);

// Punteggio → "gol" come al fantacalcio (1° gol da 66, poi uno ogni 6 punti): usati per giudicare la squadra a fine partita
define('SOGLIE_GOL', [66, 72, 78, 84, 90]);
