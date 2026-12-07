# FantAllTime

**Il fantacalcio di tutti i tempi.** Un gioco web per telefono, online su **https://www.sportfantasy.it**.

Progetto d'esame di Tecnologie Web, A.A. 2026/27, di Mattia Bacchi.

---

## a) Obiettivo e problema

**Il problema.** Il fantacalcio classico dura una stagione intera e serve una lega di amici con un'asta.
Chi ha cinque minuti liberi non ha niente da giocare se non controllare compulsivamente l'app con i risultati in tempo reale.

**L'obiettivo.** Creazione di un gioco che, in 5 minuti, da soli o contro un amico, ti permetta di creare una squadra con i giocatori veri di tutte le squadre di Serie A dal 2015/16 al 2025/26:

1. scegli un modulo tra tre proposti a caso;
2. premi **Spin**: escono una squadra e un'annata, e scegli un giocatore per il tuo modulo;
3. riempi gli 11 posti in campo. Il punteggio è la somma delle fantamedie, ovvero il punteggio con cui si valuta un giocatore al fantacalcio, più i bonus di difesa e capitano.

Ci sono la classifica di sempre, la gara del giorno e della settimana e la sfida a un amico con un link.
Il sito è online da settembre 2026 con utenti veri: 358 registrati, più di 12.000 partite e un picco di
22 giocatori insieme durante una diretta TikTok (ho utilizzato e utilizzo ancora oggi le dirette per fare pubblicità al gioco).

Il progetto d'esame: Il gioco l'ho fatto tra settembre e ottobre 2026 con un'intelligenza artificiale
(vedi la dichiarazione in fondo): io mettevo le idee e lo provavo, il codice lo scriveva lei.
Per l'esame il primo obiettivo è stato **capire e studiare quel codice**, requisito fondamentale al giorno d'oggi; poi ho risolto quattro problemi
veri, nati dall'uso del sito ed emersi durante lo studio:

Problemi risolti:
1) il primo problema è che il sito non reggeva le dirette: errore 1040, troppi collegamenti al database (l'hosting ne permetteva solo 4), la soluzione è stata il trasloco da un hosting condiviso a un **VPS** montato da zero (Ubuntu, Nginx, PHP-FPM, MySQL, firewall, HTTPS, backup). Prima ho anche corretto una query della classifica (da 2,3 s a 0,09 s) e un bug dello Spin che si bloccava dopo un calo di connessione, altri due problemi incontrati nel passaggio a VPS.

2) Come nome utente, chiunque poteva scegliere un nome offensivo che rischiava di compromettere le mie dirette, ho quindi scritto un  **Filtro dei nomi**: il nome si ripulisce (accenti, numeri al posto delle lettere, lettere doppie) e si confronta con un elenco di parole -> `inc/filtro_nomi.php`,`inc/nomi_vietati.txt`.

3) CRUD incompleto: il giocatore poteva creare e leggere, ma non modificare né cancellare -> **U**: il campo da gioco a scelta, salvato nel database. **D**: "Elimina sfida" cancella davvero la sfida se nessuno l'ha ancora accettata.

4) Due file troppo lunghi da leggere: `index.php` (2.024 righe) e `api.php` (1.429) -> **Divisione dei file**: grafica in `css/`, codice del telefono in 8 file `js/`, funzioni del server in 5 file `inc/`, senza riscrivere il codice.

### Prima e dopo

Lo storico ha due salvataggi:

- **Prima**, il 19 novembre 2026: il gioco com'era prima del lavoro per l'esame;
- **Dopo**, il 7 dicembre 2026: con i quattro problemi risolti.

- 👉 **[Cosa è cambiato tra prima e dopo](https://github.com/mattiabacchi/fantalltime/compare/2b2400b9677a178e9fccbaac1e8fc142290f2467...790c07321f99a3d599495bea541a232604f0d001)**: tutte le righe, verdi quelle aggiunte e rosse quelle tolte;
- 👉 **[Com'era prima](https://github.com/mattiabacchi/fantalltime/tree/2b2400b9677a178e9fccbaac1e8fc142290f2467)**: i file del 19 novembre, da sfogliare.

Il trasloco sul VPS non si vede nel codice: è stato fatto sul server.



---



## b) Architettura e stack

```
  TELEFONO                        SERVER (VPS)                     DATABASE
  index.php + css/ + js/   --->   Nginx -> PHP-FPM          --->   MySQL
  mostra le schermate             api.php + inc/*.php              12 tabelle: utenti, partite,
  (HTML, CSS, JavaScript)         decide tutto, risponde JSON      gara, sfide, statistiche...
```

- Telefono: una pagina sola, "index.php", con la grafica in "css/gioco.css" e il codice in "js/". Gli 8 file
  si caricano in fila, e l'ordine conta: "base", "partita", "maglie", "condividi", "fine_partita", "gara", "sfida"
  e per ultimo "avvio", che fa partire il gioco. Il telefono mostra e basta: ogni mossa è una richiesta ad
  "api.php".
- Server: "api.php" riceve le azioni ("stato", "modulo", "sorteggia", "scegli", "classifica", "sfida_..."…)
  e chiama le funzioni di "inc/". La partita vive nella sessione PHP: il sorteggio e il punteggio li fa il server.
- Database: MySQL. Le tabelle sono in "inc/schema.sql"; le migrazioni stanno in "inc/db.php" e partono quando
  si entra in "admin.php".
- Admin: "admin.php" serve per importare le stagioni dai CSV, vedere le statistiche d'uso (solo totali, niente
  nomi) e fare manutenzione.


Le scelte, e il loro prezzo

-PHP e JavaScript, senza framework, All'inizio girava su un hosting da pochi euro; ogni file si legge da solo, Più codice scritto a mano, file lunghi (problema 4)

-Il server decide tutto, La partita sta nella sessione PHP: dalla console del browser non si bara; Ogni mossa è una richiesta: se la risposta si perde, il telefono va riallineato.

-Sito installabile, niente store; Niente costi né revisioni: una modifica è online subito; Serve sempre internet (niente service worker, per prudenza).

-Nome utente, niente password, Si gioca in 10 secondi, nessun dato personale. Si perde l'account cancellando i cookie, e in incognito si creano account in più.

-VPS invece di hosting condiviso, collegamenti al database e risorse sotto il mio controllo: da 5 a circa 72 classifiche al secondo nel test di carico, il server lo gestisco io: aggiornamenti, backup, sicurezza.

Sicurezza:
- query preparate (PDO) per tutte le richieste al database;
- utenti riconosciuti da un cookie casuale, di cui nel database si salva solo l'hash (SHA-256);
- testi degli utenti ripuliti prima di mostrarli;
- cartelle `inc/` e `dati/` chiuse dal web server;
- credenziali solo in `config.php`, che non è nel repository.

Stack:
- server di oggi: Ubuntu, Nginx, PHP 8.5-FPM, MySQL 8.4;
- il codice è compatibile anche con PHP 7.4 e MySQL 5.7, le versioni del vecchio hosting.



---



## c) Installazione

Il sito è tutt'ora online e usato da utenti veri che ho l'obiettivo di fare crescere sempre di più, quindi nel caso si può visualizzare il lavoro già al link presente ad inizio file.

Nel caso per avviare serve: un server web con PHP 7.4 o più recente (con PDO MySQL) e MySQL 5.7 o più recente.

1. Copia i file nella cartella del sito.
2. Crea un database e un utente MySQL con i permessi su quel database.
3. Copia "config.example.php" in "config.php" e scrivi i dati del database. Cambia anche "ADMIN_PASSWORD": finché
   resta "cambiami", "admin.php" è bloccato.
4. Chiudi al web le cartelle "inc/" e "dati/" (dentro ci sono il codice del server e i dati).
5. Apri "admin.php" ed entra con la password: le tabelle si creano da sole.
6. Sempre da "admin.php", importa la stagione "2025-26" (il file "dati/2025-26.csv").
7. Apri il sito e gioca.

Sui dati I voti e le fantamedie veri vengono da Leghe Fantacalcio e non sono in questo repository. In
"dati/2025-26.csv" ci sono giocatori e numeri inventati, nel formato giusto, per far funzionare il gioco:

```
id_fantacalcio;nome;squadra;ruolo;presenze;media_voto;fantamedia
```

Per aggiungere altre stagioni basta un file per annata, `dati/AAAA-AA.csv`, da importare da `admin.php`.



---



## d) Dichiarazione d'uso dell'AI

Il codice di questo progetto è stato scritto interamente tramite Claude Code fino al salvataggio del 19 novembre 2026.
Successivamente invece è stato usato come supporto per capire e studiare il codice in vista dell'esame, per scrivere eventuali pezzi come per esempio nomi_vietati.txt, per documentarmi su argomenti che non avevo mai affrontato come comprare e montare un server, per assicurarmi di non sbagliare alcun tipo di comando cruciale che potesse mettere a rischio server e gioco.

E' opera mia lo studio del codice successivo al 19 novembre e la risoluzione dei 4 problemi evidenziati in precedenza.

L'autore dichiara di aver verificato personalmente il funzionamento dell'applicazione e di aver studiato il
codice e le sue misure di sicurezza, assumendosi la piena responsabilità del progetto presentato.
