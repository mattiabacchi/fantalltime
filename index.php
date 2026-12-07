<?php
require __DIR__ . '/config.php';
$nome_app = htmlspecialchars(NOME_APP, ENT_QUOTES, 'UTF-8');
// Marchio nell'intestazione: "Fant" bianco + resto del nome ("AllTime") in oro
$marchio = preg_replace('/^(Fant)(.+)$/u', '$1<span>$2</span>', $nome_app);
// Indirizzo del sito e descrizione per l'anteprima del link (meta tag Open Graph)
$url_sito = 'https://' . htmlspecialchars($_SERVER['HTTP_HOST'] ?? 'www.sportfantasy.it', ENT_QUOTES, 'UTF-8');
$descrizione = 'Spin su squadra e annata, scegli i tuoi 11 dalle Serie A dal 2015/16 a oggi e scala la classifica. Gratis, dal telefono.';
// Fasce di modificatore difesa e capitano per le regole, prese da config.php (6.40 → "6,40")
$fasce_html = function (array $soglie, array $bonus) {
    $out = '';
    foreach ($soglie as $i => $s) {
        $out .= '<li>+' . $bonus[$i] . ' <small>da ' . number_format($s, 2, ',', '') . '</small></li>';
    }
    return $out;
};
$soglie_html = $fasce_html(SOGLIE_DIFESA, BONUS_DIFESA);
$capitano_html = $fasce_html(SOGLIE_CAPITANO, BONUS_CAPITANO);
// stesse fasce in una riga, per il promemoria durante il draft: "+2 da MV 6,40 · +4 da 6,60 · +6 da 6,80"
$fasce_capitano = implode(' · ', array_map(function ($s, $b, $i) {
    return '+' . $b . ' da ' . ($i ? '' : 'MV ') . number_format($s, 2, ',', '');
}, SOGLIE_CAPITANO, BONUS_CAPITANO, array_keys(SOGLIE_CAPITANO)));
// regola della sfida a un amico per "Come si gioca": con una partita sola (PARTITE_SFIDA = 1) non c'è "vale la migliore"
$regola_sfida = PARTITE_SFIDA === 1
    ? 'una partita a testa, la prossima che giocate: vince il punteggio più alto. È una partita normale: conta anche per la gara e per i record'
    : (int) PARTITE_SFIDA . ' partite a testa, le prossime che giocate, e vale la migliore. Sono partite normali: contano anche per la gara e per i record';
// Indirizzo di un file CSS o JS con attaccata la data della sua ultima modifica (es. "js/base.js?v=1765360200"):
// quando il file cambia cambia anche l'indirizzo, e i telefoni scaricano quello nuovo invece della copia vecchia
$versione = function (string $file): string {
    return $file . '?v=' . (int) @filemtime(__DIR__ . '/' . $file);
};
?>
<!DOCTYPE html>
<html lang="it">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title><?= $nome_app ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:ital,wght@0,600;0,700;0,800;1,700;1,800&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<meta name="theme-color" content="#070b16">
<link rel="icon" type="image/png" sizes="32x32" href="icona-32.png">
<link rel="icon" type="image/png" sizes="192x192" href="icona-192.png">
<link rel="apple-touch-icon" href="icona-180.png">
<!-- Sito installabile come app: icona sul telefono e schermo intero, senza barre del browser (nome e icone in manifest.json) -->
<link rel="manifest" href="manifest.json">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="<?= $nome_app ?>">
<meta name="apple-mobile-web-app-status-bar-style" content="black">
<!-- Anteprima del link quando viene incollato su WhatsApp, Instagram, Telegram... -->
<meta name="description" content="<?= $descrizione ?>">
<meta property="og:type" content="website">
<meta property="og:site_name" content="<?= $nome_app ?>">
<meta property="og:title" content="<?= $nome_app ?> · il fantacalcio di tutti i tempi">
<meta property="og:description" content="<?= $descrizione ?>">
<meta property="og:url" content="<?= $url_sito ?>/">
<meta property="og:image" content="<?= $url_sito ?>/anteprima-link.png">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta name="twitter:card" content="summary_large_image">
<link rel="stylesheet" href="<?= $versione('css/gioco.css') ?>">
</head>
<body>
<div class="app">
  <header>
    <div><h1><span class="marchio"><?= $marchio ?></span><button class="info" id="infoBtn" type="button" hidden>❓ Come si gioca</button></h1>
      <div class="sotto"><span class="hello" id="hello"></span><button class="info" id="suonoBtn" type="button" aria-label="Suoni on/off">🔊</button><span class="garatag" id="garaTag" hidden></span><span class="garatag sfidatag" id="sfidaTag" hidden></span></div></div>
    <div class="total" id="totalBox" hidden>Punteggio<b id="total">0.00</b><small id="totalFisso"></small></div>
  </header>
  <div id="errore"></div>
  <!-- Durante la partita: questa partita vale per una sfida a un amico -->
  <div class="barra" id="sfidaBarra" hidden></div>

  <!-- Regole complete: tendina che si apre/chiude con "❓ Come si gioca" (in alto e sotto i moduli).
       In registrazione non si aprono: lì bastano i 3 passi -->
  <div class="regole" id="regoleTendina" hidden>
    <p class="claim">Il draft con cui puoi creare la squadra di fantacalcio migliore di tutti i tempi</p>
    <p>Scegli un modulo, fai spin e prendi i giocatori con le fantamedie più alte.</p>
    <p>🔄 <b><?= (int) RESPIN_PER_PARTITA ?> respin</b> a partita: dopo uno spin puoi rigirare l'annata o la squadra.</p>
    <p>🛡️ <b>Difesa a 4 o 5</b>: bonus in base alla media voto di portiere + 3 migliori difensori.</p>
    <ul><?= $soglie_html ?></ul>
    <p>🧱 <b>Bonus fisso</b>: difesa a 3 +<?= (int) BONUS_DIFESA_A_3 ?>, difesa a 5 +<?= (int) BONUS_DIFESA_A_5 ?>, sempre.</p>
    <p>©️ <b>Capitano</b>: nominalo mentre scegli un giocatore, vale in base alla sua media voto.</p>
    <ul><?= $capitano_html ?></ul>
    <p>💎 <b class="rosa11">Top 11</b>: i giocatori cerchiati di rosa sono gli 11 della squadra ideale. È solo un riconoscimento: non danno punti.</p>
    <p>🏁 <b>Gara del giorno</b>: contano le tue prime <?= (int) PARTITE_GARA_AL_GIORNO ?> partite di ogni giorno, da quando scegli il modulo. I primi <?= count(PUNTI_GARA) ?> del giorno prendono punti (<?= implode(', ', array_map('intval', PUNTI_GARA)) ?>): chi ne ha di più domenica a mezzanotte vince la settimana.</p>
    <p>⚔️ <b>Sfida a un amico</b>: <?= $regola_sfida ?>.</p>
  </div>

  <!-- Use case 3: registrazione con nome utente. Qui solo i 3 passi del gioco: le regole complete si leggono dopo -->
  <div class="card sfidacard" id="sfidaInvito" hidden></div>
  <form class="card" id="registrazione" hidden>
    <h2>Benvenuto!</h2>
    <div class="regole">
      <p class="claim">Il draft con cui puoi creare la squadra di fantacalcio migliore di tutti i tempi</p>
      <div class="passi">
        <div><i>🎰</i><span><b>Premi Spin</b>Escono una squadra e un'annata di Serie A</span></div>
        <div><i>👆</i><span><b>Scegli un giocatore</b>Va in campo nel suo ruolo, nel modulo che hai scelto</span></div>
        <div><i>🏆</i><span><b>Riempi gli 11 posti</b>Vince la somma di fantamedie più alta</span></div>
      </div>
    </div>
    <p>Scegli il tuo nome utente: comparirà in classifica. Questo telefono se lo ricorderà.</p>
    <input id="nome" maxlength="20" placeholder="Nome utente" autocomplete="nickname">
    <button class="main">Inizia a giocare</button>
  </form>

  <!-- Use case 6: scelta del modulo tra 3 proposti a caso -->
  <div class="card" id="sceltaModulo" hidden>
    <h2>Scegli il modulo</h2>
    <p>La slot ha estratto 3 moduli per questa partita: scegline uno.</p>
    <div class="moduli" id="moduli"></div>
    <!-- Campo scelto: si vede sempre quale; toccando la riga si aprono i 4 campi (la scelta si salva sull'account) -->
    <button id="campoBtn" type="button"></button>
    <div class="campi" id="campiBox" hidden></div>
    <!-- Gara del giorno e della settimana: tentativi di oggi e posizione. Toccandolo si aprono le classifiche su "Di oggi" -->
    <button class="gara" id="garaBox" type="button" hidden></button>
    <!-- Sfida a un amico: apre la pagina delle sfide. Se ne ho una aperta dice a che punto è -->
    <button class="sec" id="sfidaBtn" type="button" hidden></button>
    <div class="pillole"><button class="pill" id="comeBtn" type="button">❓ Come si gioca</button>
      <button class="pill" id="classificaBtn" type="button">🏆 Classifiche</button></div>
    <!-- Installare il sito come app: il tasto compare solo sui telefoni e non quando il gioco è già aperto dall'icona -->
    <button class="link" id="installaBtn" type="button" hidden>📲 Installa l'app</button>
    <div class="installa" id="installaBox" hidden></div>
    <button class="link" id="esciBtn" type="button">Cambia nome utente</button>
    <div class="conferma" id="esciConferma" hidden>
      <p id="esciTesto"></p>
      <button class="main" id="esciSi" type="button">Sì, cambia nome</button>
      <button class="link" id="esciNo" type="button">Annulla</button>
    </div>
  </div>

  <!-- Use case 1-2: il draft -->
  <div id="gioco" hidden>
    <div class="modbar" id="modbar" hidden></div>
    <div class="modbar capbar" id="capbar" hidden></div>
    <div class="pitch" id="pitch"><div class="box top"></div><div class="box bottom"></div></div>
    <!-- Use case 12: risultato del sorteggio sempre visibile sopra il pulsante -->
    <p class="respin-info" id="respinInfo"></p>
    <div class="estrazione" id="estrazione">
      <div id="boxAnnata"><small>ANNATA</small><b id="estrAnnata">–</b>
        <button class="respin" id="respinAnnata" type="button" disabled>🔄 Respin</button></div>
      <div id="boxSquadra"><small>SQUADRA</small><b id="estrSquadra">–</b>
        <button class="respin" id="respinSquadra" type="button" disabled>🔄 Respin</button></div>
    </div>
    <button class="main" id="drawBtn" disabled>🎰 Spin</button>
    <div class="draw" id="draw"></div>
  </div>

  <!-- Sfida a un amico: crea una sfida, entra con un codice, la sfida in corso e quelle finite -->
  <div class="card" id="sfideView" hidden></div>

  <!-- Classifica consultabile in qualsiasi momento (dal pulsante sotto i moduli) -->
  <div class="card" id="classificaView" hidden>
    <h2>🏆 Classifiche</h2>
    <div class="schede" id="schedeClassifica"><button type="button" data-scheda="oggi">🏁 Di oggi</button><button type="button" data-scheda="sempre">📜 Di sempre</button></div>
    <!-- Di oggi: gara del giorno e, sotto, classifica a punti della settimana -->
    <div id="cgOggi"></div>
    <div id="cgSempre">
      <ol class="rank" id="topGenerale"></ol>
      <div class="me" id="mioRecord"></div>
      <h3 class="sez">🏅 Record per modulo</h3>
      <ol class="rank permod" id="perModulo"></ol>
    </div>
    <button class="main" id="tornaModuli" type="button">⬅ Torna ai moduli</button>
  </div>

  <!-- Rosa di una partita della classifica, sul campo -->
  <div class="card" id="rosaView" hidden>
    <h2 id="rosaTitolo"></h2>
    <div class="pitch" id="rosaPitch"><div class="box top"></div><div class="box bottom"></div></div>
    <div class="breakdown" id="rosaDettaglio"></div>
    <button class="pill" id="condividiRosaBtn" type="button">📤 Condividi</button>
    <button class="main" id="tornaClassifica" type="button">🏆 Torna alla classifica</button>
  </div>

  <!-- Use case 4: fine partita e top 10 di sempre -->
  <div class="card" id="fine" hidden>
    <h2>Partita finita!</h2>
    <div class="big" id="fineTotale"></div>
    <div class="gol" id="golPalloni"></div>
    <div class="gol-label" id="golEtichetta"></div>
    <div class="gol-manca" id="golManca"></div>
    <div class="breakdown" id="breakdown"></div>
    <div class="pillole"><button class="pill" id="vediFormazione" type="button">👀 Vedi rosa</button>
      <button class="pill" id="condividiBtn" type="button">📤 Condividi</button></div>
    <div class="esito" id="garaEsito" hidden></div>
    <!-- se la partita valeva per una sfida a un amico: i due punteggi e il tasto per la partita dopo -->
    <div class="card sfidacard" id="sfidaFine" hidden></div>
    <div class="schede" id="schedeFine"><button type="button" data-scheda="oggi">🏁 Di oggi</button><button type="button" data-scheda="sempre">📜 Di sempre</button></div>
    <div id="fineOggi"></div>
    <div id="fineSempre">
      <ol class="rank" id="top"></ol>
      <div class="me" id="miaPosizione"></div>
      <div class="me altro" id="fineAllTime"></div>
      <h3 class="sez">🏅 Record per modulo</h3>
      <ol class="rank permod" id="perModuloFine"></ol>
    </div>
    <button class="main" id="nuovaBtn">🔄 Nuova partita</button>
  </div>
  <p class="note" id="note"></p>
</div>

<!-- Numeri presi da config.php: restano qui perché servono al PHP. Il resto del codice è in js/ -->
<script>
const $ = (id) => document.getElementById(id);
const SOGLIE_GOL = <?= json_encode(SOGLIE_GOL) ?>; // da config.php
const FASCE_CAPITANO = <?= json_encode($fasce_capitano) ?>;
const BONUS_FISSI = { 3: <?= (int) BONUS_DIFESA_A_3 ?>, 5: <?= (int) BONUS_DIFESA_A_5 ?> }; // per numero di difensori
</script>
<script src="<?= $versione('js/base.js') ?>"></script>
<script src="<?= $versione('js/partita.js') ?>"></script>
<script src="<?= $versione('js/maglie.js') ?>"></script>
<script src="<?= $versione('js/condividi.js') ?>"></script>
<script src="<?= $versione('js/fine_partita.js') ?>"></script>
<script src="<?= $versione('js/gara.js') ?>"></script>
<script src="<?= $versione('js/sfida.js') ?>"></script>
<script src="<?= $versione('js/avvio.js') ?>"></script>
</body>
</html>
