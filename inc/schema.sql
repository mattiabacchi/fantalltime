-- Schema FantAllTime (MySQL 5.7+). Pensato per più stagioni:
-- giocatori e squadre sono anagrafiche uniche, le statistiche sono per stagione e per squadra
-- (un giocatore trasferito può avere una riga per ogni squadra della stessa stagione).

CREATE TABLE IF NOT EXISTS stagioni (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  codice VARCHAR(7) NOT NULL,
  attiva TINYINT(1) NOT NULL DEFAULT 0,
  importata_il DATETIME NOT NULL,
  UNIQUE KEY uq_codice (codice)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS squadre (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nome VARCHAR(50) NOT NULL,
  UNIQUE KEY uq_nome (nome)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS giocatori (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  id_fantacalcio INT UNSIGNED NOT NULL,
  nome VARCHAR(80) NOT NULL,
  UNIQUE KEY uq_id_fantacalcio (id_fantacalcio)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS statistiche (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  stagione_id INT UNSIGNED NOT NULL,
  giocatore_id INT UNSIGNED NOT NULL,
  squadra_id INT UNSIGNED NOT NULL,
  ruolo ENUM('P','D','C','A') NOT NULL,
  presenze TINYINT UNSIGNED NOT NULL,
  media_voto DECIMAL(4,2) NOT NULL DEFAULT 0,
  fantamedia DECIMAL(4,2) NOT NULL,
  UNIQUE KEY uq_stagione_giocatore_squadra (stagione_id, giocatore_id, squadra_id),
  KEY idx_stagione_squadra (stagione_id, squadra_id),
  CONSTRAINT fk_stat_stagione FOREIGN KEY (stagione_id) REFERENCES stagioni (id) ON DELETE CASCADE,
  CONSTRAINT fk_stat_giocatore FOREIGN KEY (giocatore_id) REFERENCES giocatori (id),
  CONSTRAINT fk_stat_squadra FOREIGN KEY (squadra_id) REFERENCES squadre (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Utenti: solo un nome unico (maiuscole/minuscole indifferenti). Il telefono li ricorda con un cookie,
-- nel database si salva solo l'hash di quel cookie.
-- dispositivo_hash = hash di un secondo cookie che resta anche cambiando nome utente: serve solo a contare
-- i dispositivi diversi nelle statistiche d'uso (NULL = utente mai più tornato da quando esiste il codice).
-- campo = superficie del campo scelta dal giocatore (stadium, arena, futsal, beach): la vede solo lui, su ogni campo del gioco.
-- da_sfida = 1 se si è registrato arrivando dal link di una sfida (statistica in admin: quanti nuovi porta la sfida).
CREATE TABLE IF NOT EXISTS utenti (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nome VARCHAR(20) NOT NULL,
  token_hash CHAR(64) NOT NULL,
  dispositivo_hash CHAR(64) NULL,
  da_sfida TINYINT(1) NOT NULL DEFAULT 0,
  campo VARCHAR(10) NOT NULL DEFAULT 'stadium',
  creato_il DATETIME NOT NULL,
  UNIQUE KEY uq_nome (nome),
  UNIQUE KEY uq_token_hash (token_hash),
  KEY idx_dispositivo (dispositivo_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Partite completate (11 giocatori scelti): servono per la classifica.
-- totale = somma delle fantamedie + bonus_difesa (modificatore difesa) + bonus_fisso (difesa a 3 o a 5) + bonus_capitano
-- gara_giorno = giorno (ora italiana) della gara per cui la partita conta, NULL se non conta (tentativi del giorno finiti)
CREATE TABLE IF NOT EXISTS partite (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  utente_id INT UNSIGNED NOT NULL,
  stagione_id INT UNSIGNED NOT NULL,
  modulo VARCHAR(5) NOT NULL DEFAULT '4-3-3',
  totale DECIMAL(5,2) NOT NULL,
  bonus_difesa TINYINT NOT NULL DEFAULT 0,
  bonus_fisso TINYINT NOT NULL DEFAULT 0,
  bonus_capitano TINYINT NOT NULL DEFAULT 0,
  giocata_il DATETIME NOT NULL,
  gara_giorno DATE NULL,
  KEY idx_totale (totale),
  KEY idx_utente_totale (utente_id, totale),
  KEY idx_modulo_totale (modulo, totale),
  KEY idx_gara (gara_giorno, utente_id, totale),
  CONSTRAINT fk_partita_utente FOREIGN KEY (utente_id) REFERENCES utenti (id),
  CONSTRAINT fk_partita_stagione FOREIGN KEY (stagione_id) REFERENCES stagioni (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Rosa di ogni partita completata, salvata come "fotografia" (nome, squadra, annata, medie di quel momento):
-- resta valida anche se una stagione viene reimportata. Serve per consultare le rose della classifica.
CREATE TABLE IF NOT EXISTS partite_giocatori (
  partita_id INT UNSIGNED NOT NULL,
  posto TINYINT UNSIGNED NOT NULL,
  ruolo ENUM('P','D','C','A') NOT NULL,
  nome VARCHAR(80) NOT NULL,
  squadra VARCHAR(50) NOT NULL,
  stagione VARCHAR(7) NOT NULL,
  media_voto DECIMAL(4,2) NOT NULL,
  fantamedia DECIMAL(4,2) NOT NULL,
  capitano TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (partita_id, posto),
  CONSTRAINT fk_rosa_partita FOREIGN KEY (partita_id) REFERENCES partite (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Partite iniziate (scelta del modulo) per le statistiche d'uso in admin: solo utente e orari, nessun altro dato.
-- partita_id è valorizzato quando la partita viene completata (NULL = interrotta o ancora in corso).
-- gara_giorno = giorno di gara di cui questa partita è uno dei tentativi (NULL = oltre i tentativi del giorno):
-- il tentativo si consuma alla scelta del modulo, anche se poi la partita viene lasciata a metà.
-- sfida_id = sfida a un amico di cui questa partita è una delle partite (NULL = nessuna), anche se lasciata a metà.
CREATE TABLE IF NOT EXISTS partite_iniziate (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  utente_id INT UNSIGNED NOT NULL,
  iniziata_il DATETIME NOT NULL,
  partita_id INT UNSIGNED NULL,
  scelte TINYINT UNSIGNED NOT NULL DEFAULT 0,
  gara_giorno DATE NULL,
  sfida_id INT UNSIGNED NULL,
  KEY idx_utente_ora (utente_id, iniziata_il),
  KEY idx_utente_gara (utente_id, gara_giorno),
  KEY idx_sfida (sfida_id, utente_id),
  CONSTRAINT fk_iniziata_utente FOREIGN KEY (utente_id) REFERENCES utenti (id),
  CONSTRAINT fk_iniziata_partita FOREIGN KEY (partita_id) REFERENCES partite (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Settimane di gara già chiuse: una riga per settimana (lunedi = il suo primo giorno) con chi l'ha vinta e con quanti punti.
-- Da qui si contano le "settimane vinte" mostrate accanto ai nomi. utente_id NULL = settimana senza partite di gara.
CREATE TABLE IF NOT EXISTS gara_settimane (
  lunedi DATE NOT NULL PRIMARY KEY,
  utente_id INT UNSIGNED NULL,
  punti SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  chiusa_il DATETIME NOT NULL,
  KEY idx_utente (utente_id),
  CONSTRAINT fk_gara_utente FOREIGN KEY (utente_id) REFERENCES utenti (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Giornate di gara già chiuse: una riga per giorno con chi l'ha vinta (il primo della classifica di quel giorno) e con che punteggio.
-- Da qui si contano le "giornate vinte" mostrate accanto ai nomi. utente_id NULL = giornata senza partite di gara.
CREATE TABLE IF NOT EXISTS gara_giornate (
  giorno DATE NOT NULL PRIMARY KEY,
  utente_id INT UNSIGNED NULL,
  totale DECIMAL(5,2) NOT NULL DEFAULT 0,
  chiusa_il DATETIME NOT NULL,
  KEY idx_utente (utente_id),
  CONSTRAINT fk_giornata_utente FOREIGN KEY (utente_id) REFERENCES utenti (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Sfide uno contro uno tra amici: ognuno gioca le sue prossime partite (PARTITE_SFIDA in config.php) e vale la migliore.
-- Le partite di una sfida sono le righe di partite_iniziate con quel sfida_id.
-- stato: attesa = creata e in attesa di un avversario (con invitato_id = rivincita proposta proprio a quell'utente),
-- corso = accettata, finita = chiusa con un risultato (vincitore_id NULL = pari), annullata = chiusa senza risultato.
-- fine = come si è chiusa: partite, abbandono, scadenza, eliminata, rifiutata, scaduta, vuota.
-- scade = istante in secondi Unix oltre il quale la sfida si chiude da sola (la sera del giorno dopo, ora italiana).
-- fatto_... = quel giocatore ha finito le sue partite. migliore_... = punteggi migliori fotografati alla chiusura.
-- chiusa_da = chi l'ha eliminata, abbandonata o rifiutata. visto_... = quel giocatore ha già letto com'è finita.
CREATE TABLE IF NOT EXISTS sfide (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  codice VARCHAR(30) NOT NULL,
  creatore_id INT UNSIGNED NOT NULL,
  avversario_id INT UNSIGNED NULL,
  invitato_id INT UNSIGNED NULL,
  stato VARCHAR(10) NOT NULL DEFAULT 'attesa',
  fine VARCHAR(10) NULL,
  creata_il DATETIME NOT NULL,
  accettata_il DATETIME NULL,
  chiusa_il DATETIME NULL,
  scade INT UNSIGNED NOT NULL,
  fatto_creatore TINYINT(1) NOT NULL DEFAULT 0,
  fatto_avversario TINYINT(1) NOT NULL DEFAULT 0,
  migliore_creatore DECIMAL(5,2) NULL,
  migliore_avversario DECIMAL(5,2) NULL,
  vincitore_id INT UNSIGNED NULL,
  chiusa_da INT UNSIGNED NULL,
  visto_creatore TINYINT(1) NOT NULL DEFAULT 0,
  visto_avversario TINYINT(1) NOT NULL DEFAULT 0,
  UNIQUE KEY uq_codice (codice),
  KEY idx_creatore (creatore_id, stato),
  KEY idx_avversario (avversario_id, stato),
  KEY idx_invitato (invitato_id, stato),
  CONSTRAINT fk_sfida_creatore FOREIGN KEY (creatore_id) REFERENCES utenti (id) ON DELETE CASCADE,
  CONSTRAINT fk_sfida_avversario FOREIGN KEY (avversario_id) REFERENCES utenti (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Aperture della pagina per giorno (solo contatori, nessun dato su chi apre): anonime = visitatori non ancora registrati
CREATE TABLE IF NOT EXISTS visite (
  giorno DATE NOT NULL PRIMARY KEY,
  anonime INT UNSIGNED NOT NULL DEFAULT 0,
  registrati INT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
