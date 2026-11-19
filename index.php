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
<style>
  /* ===== Grafica "notte allo stadio" con figurine ===== */
  :root {
    --bg: #070b16; --bg2: #0b1222; --surf: #121b30; --surf2: #17223b; --line: rgba(255, 255, 255, .09);
    --text: #eef2f8; --muted: #8d9bb5; --gold: #f7c948; --pink: #ff2e93; --gold2: #e3a520; --sky: #7dd3fc; --rose: #fb7185;
    --P: #f59e0b; --D: #10b981; --C: #38bdf8; --A: #f43f5e;
    --display: "Barlow Condensed", "Arial Narrow", sans-serif; --body: "Inter", system-ui, sans-serif;
  }
  * { box-sizing: border-box; margin: 0; padding: 0; }
  html { background: var(--bg); }
  body { font-family: var(--body); color: var(--text); min-height: 100vh; -webkit-tap-highlight-color: transparent;
    background:
      radial-gradient(55% 35% at 12% -6%, rgba(255, 255, 255, .13), transparent 70%),
      radial-gradient(55% 35% at 88% -6%, rgba(255, 255, 255, .13), transparent 70%),
      radial-gradient(80% 50% at 50% 110%, rgba(31, 122, 61, .18), transparent 70%),
      linear-gradient(180deg, #0d1629 0%, var(--bg) 55%); background-repeat: no-repeat; }
  button, input { font-family: inherit; }
  button { cursor: pointer; }
  [hidden] { display: none !important; }
  /* in basso si lascia libero lo spazio della barretta dell'iPhone, quando il gioco è aperto come app a tutto schermo */
  .app { max-width: 430px; margin: 0 auto; min-height: 100vh; padding: 14px 16px calc(28px + env(safe-area-inset-bottom, 0px)); }

  /* Intestazione */
  header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px; }
  h1 { font-family: var(--display); font-weight: 800; font-style: italic; text-transform: uppercase; font-size: 30px;
    letter-spacing: .5px; line-height: 1; }
  h1 .marchio span { color: var(--gold); text-shadow: 0 0 14px rgba(247, 201, 72, .35); }
  .sotto { display: flex; flex-wrap: wrap; align-items: center; gap: 2px; row-gap: 4px; margin-top: 5px; }
  .sotto .info { margin-left: 4px; padding: 1px 7px; font-size: 11px; }
  .info { margin-left: 6px; padding: 4px 9px; border: 1px solid rgba(125, 211, 252, .5); border-radius: 999px;
    background: rgba(125, 211, 252, .06); color: var(--sky); font: 600 12px var(--body); vertical-align: middle;
    text-transform: none; letter-spacing: 0; }
  .info.aperto { background: var(--sky); color: var(--bg); }
  .hello { font-size: 12px; color: var(--muted); }
  .hello:empty { display: none; }
  .hello:empty + .info { margin-left: 0; }
  .total { text-align: right; font-size: 10px; letter-spacing: 1px; text-transform: uppercase; color: var(--muted); }
  .total b { display: block; font: 800 italic 32px/1 var(--display); color: var(--gold); letter-spacing: .5px;
    text-shadow: 0 0 18px rgba(247, 201, 72, .35); }
  .total small { display: block; margin-top: 3px; font-size: 10px; letter-spacing: 0; text-transform: none; color: var(--gold); }
  .total small:empty { display: none; }

  /* Superfici */
  .card { margin-top: 18px; padding: 20px 16px; border-radius: 20px; border: 1px solid var(--line);
    background: linear-gradient(180deg, rgba(25, 36, 62, .92), rgba(15, 23, 41, .92));
    box-shadow: 0 18px 40px rgba(0, 0, 0, .35); }
  .card h2 { font: 800 italic 28px/1.05 var(--display); text-transform: uppercase; letter-spacing: .5px; margin-bottom: 8px; }
  .card h2 span { color: var(--gold); }
  .card p { font-size: 14px; color: var(--muted); margin-bottom: 14px; line-height: 1.45; }
  .card input { width: 100%; padding: 15px 14px; font-size: 16px; color: var(--text); border-radius: 14px;
    border: 1px solid var(--line); background: var(--bg2); outline: none; }
  .card input:focus { border-color: var(--gold); box-shadow: 0 0 0 3px rgba(247, 201, 72, .15); }

  /* Pulsanti */
  button.main { width: 100%; margin-top: 14px; padding: 15px; border: 0; border-radius: 16px; color: #1c1405;
    font: 800 italic 22px/1 var(--display); text-transform: uppercase; letter-spacing: .8px;
    background: linear-gradient(180deg, #ffe07a 0%, var(--gold) 45%, var(--gold2) 100%);
    box-shadow: 0 10px 26px rgba(247, 201, 72, .28), inset 0 1px 0 rgba(255, 255, 255, .6);
    transition: transform .08s, filter .2s; }
  button.main:active { transform: scale(.98); }
  button.main:disabled { filter: grayscale(.7); opacity: .45; box-shadow: none; }
  button.link { width: 100%; margin-top: 10px; padding: 10px; background: none; border: 0; color: var(--sky); font-size: 15px; font-weight: 600; }

  /* Regole */
  .regole { margin-bottom: 16px; padding: 14px; border-radius: 16px; border: 1px solid var(--line); background: rgba(7, 11, 22, .6); }
  .regole p { margin-bottom: 8px; font-size: 14px; color: var(--muted); line-height: 1.45; }
  .regole .claim { font: 800 italic 21px/1.1 var(--display); text-transform: uppercase; color: var(--gold); letter-spacing: .3px; }
  .regole p b { color: var(--text); }
  .regole ul { list-style: none; display: flex; gap: 6px; margin: -2px 0 10px; }
  .regole li { flex: 1; padding: 6px 4px; border-radius: 10px; background: var(--surf2); border: 1px solid var(--line);
    font: 800 italic 17px/1 var(--display); color: var(--gold); text-align: center; }
  .regole li small { font: 500 11px var(--body); color: var(--muted); }
  #regoleTendina { margin-bottom: 14px; }
  /* I 3 passi del gioco, nella schermata di registrazione */
  .passi { margin: 4px 0 8px; }
  .passi div { display: flex; align-items: center; gap: 12px; padding: 9px 0; border-top: 1px solid var(--line); }
  .passi div:first-child { border-top: 0; }
  .passi i { flex-shrink: 0; width: 40px; height: 40px; border-radius: 12px; display: grid; place-items: center;
    background: var(--surf2); border: 1px solid var(--line); font-size: 21px; font-style: normal; }
  .passi span { font-size: 13px; color: var(--muted); line-height: 1.35; }
  .passi b { display: block; font: 800 italic 19px/1.1 var(--display); text-transform: uppercase; letter-spacing: .3px; color: var(--text); }

  /* Campo */
  .pitch { position: relative; aspect-ratio: 2/3; border-radius: 18px; overflow: hidden; border: 1px solid rgba(255, 255, 255, .14);
    background:
      radial-gradient(110% 55% at 50% -8%, rgba(255, 255, 255, .16), transparent 65%),
      radial-gradient(120% 90% at 50% 50%, transparent 55%, rgba(0, 0, 0, .35)),
      repeating-linear-gradient(180deg, #208042 0 8.333%, #1b7139 8.333% 16.666%);
    box-shadow: 0 16px 36px rgba(0, 0, 0, .45); }
  .pitch::before { content: ""; position: absolute; left: 0; right: 0; top: 50%; border-top: 2px solid rgba(255, 255, 255, .35); }
  .pitch::after { content: ""; position: absolute; left: 50%; top: 50%; width: 24%; aspect-ratio: 1; transform: translate(-50%, -50%);
    border: 2px solid rgba(255, 255, 255, .35); border-radius: 50%; }
  .box { position: absolute; left: 24%; right: 24%; height: 12%; border: 2px solid rgba(255, 255, 255, .35); }
  .box.top { top: -2px; } .box.bottom { bottom: -2px; }

  /* Giocatori sul campo: maglia con la FM, nome, ruolo + annata + MV */
  .slot { position: absolute; transform: translate(-50%, -50%); width: 18.5%; z-index: 1; }
  .fig-maglia { display: block; width: 44px; height: 37px; margin: 2px auto 0; filter: drop-shadow(0 1px 1px rgba(0, 0, 0, .35)); }
  @keyframes entraFig { from { transform: scale(.6) rotate(-6deg); opacity: 0; } }


  .gioc { text-align: center; }
  .gioc .fig-maglia { width: 56px; height: 48px; margin: 0 auto 1px; filter: drop-shadow(0 4px 5px rgba(0, 0, 0, .55)); }
  .gioc.nuova { animation: entraFig .4s ease-out; }
  .gioc-nome { display: inline-block; max-width: 100%; padding: 1px 5px; border-radius: 5px; background: rgba(7, 11, 22, .85);
    font: 700 11px/1.3 var(--display); text-transform: uppercase; letter-spacing: .2px; color: #fff;
    white-space: nowrap; overflow: hidden; text-overflow: ellipsis; vertical-align: top; }
  .gioc-info { margin-top: 1px; font: 600 9.5px/1.2 var(--display); color: #fff; text-shadow: 0 1px 2px #000; white-space: nowrap; }
  .gioc-info .r { display: inline-block; padding: 0 3px; border-radius: 3px; font-weight: 800; text-shadow: none; }
  .gioc-info .r.P { background: var(--P); } .gioc-info .r.D { background: var(--D); }
  .gioc-info .r.C { background: var(--C); } .gioc-info .r.A { background: var(--A); }

  /* Cambia nome utente (sotto i moduli) */
  #sceltaModulo .pillole { margin-top: 8px; gap: 8px; }
  #sceltaModulo .pill { padding: 9px 13px; font-size: 14px; white-space: nowrap; } /* due pulsanti su una riga anche sui telefoni stretti */
  #esciBtn { margin-top: 6px; font-size: 13px; color: var(--muted); text-decoration: underline; }
  /* Installa l'app: tasto sotto i moduli e riquadro con i passi da fare */
  #installaBtn { margin-top: 12px; }
  .installa { margin: 2px 0 6px; padding: 12px 14px; border-radius: 16px; border: 1px solid rgba(125, 211, 252, .35);
    background: rgba(125, 211, 252, .07); }
  .card .installa p { margin-bottom: 6px; color: var(--text); font-size: 14px; }
  .card .installa p:last-child { margin-bottom: 0; color: var(--muted); font-size: 12px; }
  .conferma { margin-top: 12px; padding: 14px; border-radius: 16px; border: 1px solid rgba(251, 113, 133, .35);
    background: rgba(251, 113, 133, .08); }
  .conferma p { margin-bottom: 10px; color: var(--text); font-size: 14px; }
  .conferma button.main { margin-top: 0; padding: 12px; font-size: 18px; }

  /* Calcolatore difesa */
  .modbar { margin-bottom: 12px; padding: 10px 14px; border-radius: 14px; border: 1px solid var(--line); background: var(--surf);
    font-size: 13px; display: flex; justify-content: space-between; align-items: center; gap: 8px; }
  .modbar b { font: 800 italic 20px var(--display); color: var(--gold); }
  .modbar small { display: block; font-size: 11px; color: var(--muted); }

  /* Capitano: riga sotto il calcolatore, interruttore sopra la lista, bollino sui giocatori, fascia sulla maglia */
  .capbar { margin: -4px 0 12px; }
  .capbar.nessuno b { font-size: 15px; color: var(--muted); }
  .cap-toggle { display: flex; align-items: center; gap: 10px; width: 100%; margin-bottom: 10px; padding: 10px 12px; border-radius: 14px;
    border: 1px dashed rgba(247, 201, 72, .55); background: rgba(247, 201, 72, .06); color: var(--text); font-size: 14px;
    font-weight: 600; text-align: left; }
  .cap-toggle .sw { flex-shrink: 0; width: 38px; height: 22px; border-radius: 999px; background: #33405c; position: relative;
    transition: background .2s; }
  .cap-toggle .sw::after { content: ""; position: absolute; top: 3px; left: 3px; width: 16px; height: 16px; border-radius: 50%;
    background: #fff; transition: transform .2s; }
  .cap-toggle.on { border-style: solid; border-color: var(--gold); background: rgba(247, 201, 72, .16); }
  .cap-toggle.on .sw { background: var(--gold); }
  .cap-toggle.on .sw::after { transform: translateX(16px); }
  .cap-toggle small { display: block; font-size: 11px; font-weight: 500; color: var(--muted); }
  .cap-toggle:disabled { opacity: 1; }
  .player .cb { padding: 1px 5px; border-radius: 6px; background: var(--gold); color: #1c1405; font: 800 italic 13px var(--display); }
  .cap-on .player:not(:disabled) { border-color: rgba(247, 201, 72, .45); }
  .gioc { position: relative; }
  /* Top 11: gli 11 della squadra ideale, cerchiati di rosa acceso (solo riconoscimento, nessun punto) */
  .rosa11 { color: var(--pink) !important; }
  .player.top11 { position: relative; border-color: #ff4aa3;
    box-shadow: 0 0 6px rgba(255, 46, 147, .55), inset 0 0 14px rgba(255, 46, 147, .14); }
  /* nella lista l'alone tremola come una fiamma (solo se il giocatore si può scegliere); sul campo resta fermo */
  .player.top11:not(:disabled)::after { content: ""; position: absolute; inset: -1px; border-radius: inherit; pointer-events: none;
    box-shadow: 0 0 11px 1px #ff2e93, 0 0 3px 0 #ff7fc0; animation: fiamma 4.2s ease-in-out infinite; }
  @keyframes fiamma { 0%, 100% { opacity: .5; transform: scale(1); } 24% { opacity: 1; transform: scale(1.002, 1.012); }
    43% { opacity: .7; transform: scale(1.001, 1.004); } 62% { opacity: .95; transform: scale(1.002, 1.014); }
    82% { opacity: .55; transform: scale(1); } }
  /* lampo rosa una volta sola quando un Top 11 entra in campo */
  .gioc.nuova.top11 .fig-maglia { animation: lampoRosa 1.3s ease-out; }
  @keyframes lampoRosa { 0% { filter: drop-shadow(0 0 10px rgba(255, 255, 255, .95)) drop-shadow(0 0 34px rgba(255, 46, 147, 1))
    drop-shadow(0 4px 5px rgba(0, 0, 0, .55)); } }
  .t11 { flex-shrink: 0; padding: 1px 6px; border-radius: 6px; border: 1px solid rgba(255, 125, 190, .75); background: rgba(255, 46, 147, .16);
    color: #ff9ccb; font: 800 italic 12px var(--display); letter-spacing: .4px; white-space: nowrap; box-shadow: 0 0 9px rgba(255, 46, 147, .55); }
  .gioc.top11 .fig-maglia { filter: drop-shadow(0 0 4px rgba(255, 150, 205, 1)) drop-shadow(0 0 11px rgba(255, 120, 190, .9))
    drop-shadow(0 4px 5px rgba(0, 0, 0, .55)); }
  .gioc.top11 .gioc-nome { position: relative; background: #070b16; }
  .fascia { position: absolute; top: -3px; left: calc(50% + 14px); width: 16px; height: 16px; border-radius: 50%; display: grid;
    place-items: center; background: var(--gold); color: #1c1405; font: 800 11px/1 var(--display); border: 1.5px solid #1c1405;
    box-shadow: 0 1px 3px rgba(0, 0, 0, .5); }

  /* Tabellone dello spin */
  .respin-info { margin: 16px auto 0; width: max-content; padding: 4px 12px; border-radius: 999px; border: 1px solid var(--line);
    background: var(--surf); font-size: 12px; font-weight: 600; color: var(--muted); }
  .estrazione { display: grid; grid-template-columns: 1fr 1.6fr; gap: 10px; margin-top: 10px; }
  .estrazione > div { padding: 10px 10px 12px; border-radius: 16px; text-align: center; background: #05080f;
    border: 1px solid rgba(247, 201, 72, .22); box-shadow: inset 0 0 22px rgba(0, 0, 0, .8), 0 0 0 1px rgba(0, 0, 0, .4); }
  .estrazione small { display: block; font-size: 10px; font-weight: 700; letter-spacing: 2px; color: var(--muted); }
  .estrazione b { display: block; font: 800 italic 28px/1.15 var(--display); color: var(--gold); text-transform: uppercase;
    white-space: nowrap; overflow: hidden; text-overflow: ellipsis; text-shadow: 0 0 14px rgba(247, 201, 72, .45); }
  .estrazione .gira b { color: #fff; opacity: .75; text-shadow: none; }
  .estrazione .fermo { animation: lampo .5s; }
  @keyframes lampo { from { background: rgba(247, 201, 72, .35); } }
  .respin { margin-top: 6px; padding: 4px 11px; border-radius: 999px; border: 1px solid rgba(125, 211, 252, .5);
    background: rgba(125, 211, 252, .06); color: var(--sky); font-size: 12px; font-weight: 600; }
  .respin:disabled { opacity: .28; }
  .estrazione + button.main { margin-top: 12px; }

  /* Lista giocatori sorteggiati */
  .draw { margin-top: 16px; }
  .draw h2 { font: 800 italic 22px/1.1 var(--display); text-transform: uppercase; margin-bottom: 10px; }
  .draw h2 span { color: var(--gold); }
  .player { display: flex; align-items: center; gap: 10px; width: 100%; padding: 11px 12px; margin-bottom: 7px; text-align: left;
    border-radius: 14px; border: 1px solid var(--line); background: var(--surf2); color: var(--text); font-size: 15px; font-weight: 600;
    transition: transform .08s, border-color .2s; }
  .player:active { transform: scale(.98); border-color: var(--gold); }
  .player:disabled { opacity: .3; filter: grayscale(1); }
  .badge { flex-shrink: 0; width: 28px; height: 28px; border-radius: 8px; display: grid; place-items: center;
    font: 800 italic 16px var(--display); color: #fff; }
  .badge.P { background: var(--P); } .badge.D { background: var(--D); } .badge.C { background: var(--C); } .badge.A { background: var(--A); }
  /* Nome (ed eventuale "TOP 11"): se manca spazio il nome va a capo e "TOP 11" scende sotto il nome */
  .player .nm { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 10px; }
  .player .nm.stretto { min-width: 0; overflow: hidden; } /* ultima spiaggia, telefoni minuscoli: vedi adattaNomi() */
  .player .vals { margin-left: auto; display: flex; gap: 12px; align-items: baseline; }
  .player .mv { font-size: 13px; color: var(--muted); font-weight: 500; }
  .player .fm { font: 800 italic 20px var(--display); color: var(--gold); }
  .player small.lbl { font: 600 10px var(--body); color: var(--muted); font-style: normal; }
  /* MV che conta per il modificatore difesa (portieri e difensori, con difesa a 4 o a 5): bianca, spessa come le altre */
  .player .mv.mvmod, .player .mv.mvmod small.lbl { color: var(--text); }
  /* "MOD - MV 6.42" e FM non vanno mai a capo e non si stringono: è il nome ad adattarsi */
  .player .mv, .player .fm { white-space: nowrap; }
  .player .vals { flex-shrink: 0; }

  /* Scelta del modulo */
  .moduli { display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px; }
  .modulo { padding: 8px 7px 10px; border-radius: 16px; border: 1px solid var(--line); background: var(--bg2); color: var(--text);
    transition: transform .08s, border-color .2s; }
  .modulo:active { transform: scale(.97); border-color: var(--gold); }
  .modulo.gira b { opacity: .5; }
  .modulo.fermo { animation: lampoCarta .5s; }
  @keyframes lampoCarta { from { border-color: var(--gold); background: rgba(247, 201, 72, .25); } }
  .mini { position: relative; aspect-ratio: 3/4; border-radius: 10px; margin-bottom: 8px; border: 1px solid rgba(255, 255, 255, .12);
    background: radial-gradient(120% 60% at 50% 0%, rgba(255, 255, 255, .14), transparent 60%),
      repeating-linear-gradient(180deg, #208042 0 12.5%, #1b7139 12.5% 25%); }
  .mini span { position: absolute; width: 9px; height: 9px; border-radius: 50%; transform: translate(-50%, -50%);
    box-shadow: 0 1px 2px rgba(0, 0, 0, .5); }
  .mini span.P { background: var(--P); } .mini span.D { background: var(--D); } .mini span.C { background: var(--C); } .mini span.A { background: var(--A); }
  .modulo b { font: 800 italic 24px var(--display); letter-spacing: .5px; }
  .modulo .extra { display: block; margin-top: 2px; font-size: 11px; font-weight: 700; color: var(--gold); white-space: nowrap; }
  .mini .bonus5 { position: absolute; bottom: 5px; right: 5px; padding: 2px 6px; border-radius: 7px; background: var(--gold);
    color: #1c1405; font: 800 italic 15px/1 var(--display); box-shadow: 0 2px 6px rgba(0, 0, 0, .45); }

  /* Fine partita e classifica */
  .big { font: 800 italic 64px/1 var(--display); text-align: center; margin: 6px 0 4px;
    background: linear-gradient(180deg, #fff3c4, var(--gold) 55%, var(--gold2)); -webkit-background-clip: text; background-clip: text;
    color: transparent; filter: drop-shadow(0 0 18px rgba(247, 201, 72, .3)); }
  .breakdown { text-align: center; font-size: 13px; color: var(--muted); margin-bottom: 4px; }
  .gol { display: flex; justify-content: center; gap: 8px; margin: 4px 0 6px; font-size: 24px; line-height: 1; }
  .gol .vuoto { width: 24px; height: 24px; border: 2px solid rgba(255, 255, 255, .25); border-radius: 50%; }
  .gol-label { text-align: center; font: 800 italic 22px var(--display); text-transform: uppercase; margin-bottom: 2px; }
  .gol-label.super { font-size: 28px; color: var(--gold); animation: pulsa 1s ease-in-out 2; text-shadow: 0 0 16px rgba(247, 201, 72, .5); }
  @keyframes pulsa { 50% { transform: scale(1.12); } }
  .gol-manca { text-align: center; font-size: 13px; color: var(--muted); margin-bottom: 8px; }
  .rank { list-style: none; margin-top: 14px; }
  .rank li { display: flex; align-items: center; gap: 10px; padding: 10px 12px; margin-bottom: 5px; border-radius: 12px;
    border: 1px solid transparent; background: rgba(7, 11, 22, .45); font-size: 15px; font-weight: 600; }
  .rank li.questa { border-color: var(--gold); background: rgba(247, 201, 72, .12);
    box-shadow: 0 0 0 1px var(--gold), 0 0 16px rgba(247, 201, 72, .3); }
  .rank .pos { width: 30px; flex-shrink: 0; font: 800 italic 18px var(--display); color: var(--muted); }
  .rank li:nth-child(1) .pos { color: #ffd54a; } .rank li:nth-child(2) .pos { color: #d7dde8; } .rank li:nth-child(3) .pos { color: #e3a06b; }
  .rank .mod { font-size: 11px; font-weight: 500; color: var(--muted); }
  .rank .pt { margin-left: auto; font: 800 italic 19px var(--display); color: var(--gold); white-space: nowrap; }
  .rank .golmini { font: 600 11px var(--body); color: var(--muted); margin-right: 6px; }
  .rank .vedi { width: 52px; margin-left: 8px; padding: 3px 0; border-radius: 999px; border: 1px solid rgba(125, 211, 252, .5);
    background: rgba(125, 211, 252, .06); color: var(--sky); font-size: 12px; font-weight: 600; flex-shrink: 0; }
  .rank span.vedi { border-color: transparent; background: none; } /* spazio vuoto per allineare i punteggi */
  .me { margin-top: 12px; text-align: center; font-size: 15px; font-weight: 600; }
  .pillole { display: flex; justify-content: center; gap: 10px; }
  .pillole button.pill { margin: 10px 0 2px; }
  .condividi { position: fixed; inset: 0; z-index: 45; display: flex; flex-direction: column; align-items: center; justify-content: center;
    gap: 2px; padding: 16px; background: rgba(4, 7, 14, .93); }
  .condividi img { max-width: 100%; max-height: 62vh; border-radius: 14px; box-shadow: 0 20px 50px rgba(0, 0, 0, .7); margin-bottom: 6px; }
  .condividi .main, .condividi .link { max-width: 340px; text-align: center; text-decoration: none; display: block; box-sizing: border-box; }
  .condividi a.main { width: 100%; margin-top: 14px; padding: 15px; border-radius: 16px; color: #1c1405;
    font: 800 italic 22px/1 var(--display); text-transform: uppercase; letter-spacing: .8px;
    background: linear-gradient(180deg, #ffe07a 0%, var(--gold) 45%, var(--gold2) 100%); }
  .condividi a.link { width: 100%; margin-top: 10px; padding: 10px; color: var(--sky); font-size: 15px; font-weight: 600; }
  button.pill { display: block; margin: 10px auto 2px; padding: 9px 18px; border-radius: 999px; border: 1px solid rgba(125, 211, 252, .5);
    background: rgba(125, 211, 252, .1); color: var(--sky); font-size: 15px; font-weight: 700; }
  .rank .chi { min-width: 0; overflow-wrap: anywhere; }
  .rank .chi .mod { display: inline-block; margin-left: 6px; white-space: nowrap; }
  .me.altro { margin-top: 6px; font-size: 13px; font-weight: 500; color: var(--muted); line-height: 1.5; }
  .me.altro b { color: var(--gold); }
  .sez { margin: 22px 0 -4px; font: 800 italic 20px var(--display); text-transform: uppercase; letter-spacing: .4px; }
  .permod .modtag { width: 44px; flex-shrink: 0; font: 800 italic 16px var(--display); color: var(--sky); }
  .permod li.vuoto { color: var(--muted); font-weight: 500; font-size: 13px; }
  .permod .tu { display: block; font-size: 10px; font-weight: 500; color: var(--muted); }
  #rosaView .pitch { margin: 12px 0 8px; }

  /* Gara del giorno e della settimana */
  .sotto .garatag { margin-left: 6px; padding: 1px 8px; border-radius: 999px; border: 1px solid rgba(247, 201, 72, .55);
    color: var(--gold); font-size: 11px; font-weight: 700; white-space: nowrap; }
  /* riquadro sotto i moduli: tentativi di oggi e posizione */
  .gara { display: flex; align-items: center; gap: 12px; width: 100%; margin-top: 14px; padding: 12px 14px; border-radius: 16px;
    text-align: left; color: var(--text); border: 1px solid rgba(247, 201, 72, .55);
    background: linear-gradient(180deg, rgba(247, 201, 72, .13), rgba(247, 201, 72, .05)); box-shadow: 0 0 18px rgba(247, 201, 72, .12); }
  .gara .tit { font: 800 italic 21px/1 var(--display); text-transform: uppercase; letter-spacing: .4px; }
  .gara .riga { margin-top: 5px; font-size: 12.5px; font-weight: 500; color: #cfd8e6; line-height: 1.4; }
  .gara .riga b { color: #6ee7b7; }
  .gara .freccia { margin-left: auto; font: 800 26px var(--display); color: var(--gold); }
  /* pallini dei tentativi: pieni quelli già giocati */
  .pallini { display: inline-flex; gap: 5px; margin-left: 8px; vertical-align: 2px; }
  .pallini i { width: 11px; height: 11px; border-radius: 50%; background: var(--gold); box-shadow: 0 0 6px rgba(247, 201, 72, .6); }
  .pallini i.no { background: none; box-shadow: none; border: 1.5px solid rgba(255, 255, 255, .35); }
  /* linguette "Di oggi" / "Di sempre" */
  .schede { display: flex; gap: 4px; padding: 4px; margin: 6px 0 12px; border-radius: 14px; background: #05080f; border: 1px solid var(--line); }
  .schede button { flex: 1; padding: 10px 0 9px; border: 0; border-radius: 10px; background: none; color: var(--muted);
    font: 800 italic 19px/1 var(--display); text-transform: uppercase; letter-spacing: .5px; }
  .schede button.on { color: #1c1405; background: linear-gradient(180deg, #ffe07a 0%, var(--gold) 45%, var(--gold2) 100%);
    box-shadow: 0 6px 16px rgba(247, 201, 72, .25); }
  /* tempo che manca alla fine della settimana */
  .timer { padding: 10px 12px 12px; border-radius: 16px; text-align: center; background: #05080f;
    border: 1px solid rgba(247, 201, 72, .4); box-shadow: inset 0 0 26px rgba(247, 201, 72, .08); }
  .timer small { display: block; font-size: 10px; font-weight: 700; letter-spacing: 2px; color: var(--muted); text-transform: uppercase; }
  .timer .cifre { display: flex; justify-content: center; gap: 8px; margin-top: 7px; }
  .timer .cifre div { min-width: 66px; padding: 6px 0 5px; border-radius: 10px; background: rgba(255, 255, 255, .06); }
  .timer .cifre b { display: block; font: 800 italic 36px/1 var(--display); color: var(--gold); text-shadow: 0 0 14px rgba(247, 201, 72, .4); }
  .timer .cifre span { font-size: 9px; font-weight: 700; letter-spacing: 1.5px; color: var(--muted); }
  .sez + .timer { margin-top: 14px; }
  /* le regole della gara, sempre in vista */
  .regole3 { display: grid; grid-template-columns: repeat(3, 1fr); gap: 6px; margin-top: 10px; }
  .regole3 div { padding: 9px 5px 8px; border-radius: 12px; text-align: center; background: rgba(125, 211, 252, .07);
    border: 1px solid rgba(125, 211, 252, .28); font-size: 11px; font-weight: 500; line-height: 1.3; color: #cfd8e6; }
  .regole3 b { display: block; font: 800 italic 21px/1 var(--display); text-transform: uppercase; color: #fff; margin-bottom: 4px; }
  .scala { margin-top: 8px; text-align: center; font: 700 italic 13px var(--display); letter-spacing: .2px; color: var(--muted); }
  .scala b { color: #6ee7b7; }
  .scorsa { margin-bottom: 10px; padding: 9px 12px; border-radius: 12px; text-align: center; font-size: 13px; font-weight: 600;
    background: rgba(247, 201, 72, .1); border: 1px solid rgba(247, 201, 72, .45); }
  .scorsa b { color: var(--gold); }
  /* righe della gara: modulo sotto il nome, punti del giorno in verde, totale della settimana */
  .rank li[data-id] { cursor: pointer; }
  /* classifica di oggi: non c'è posto per il tasto "Rosa" su ogni riga, quindi lo dice una scritta sopra la lista */
  .card p.tocca-riga { margin: 2px 0 6px; text-align: center; font-size: 12px; color: var(--sky); }
  /* legenda di una riga dei badge accanto ai nomi */
  .card p.legenda-badge { margin: 0 0 10px; text-align: center; font-size: 11px; color: var(--muted); white-space: nowrap; }
  .legenda-badge .vinte { margin: 0 3px 0 0; font-size: 11px; vertical-align: 0; }
  .rank .chi small { display: block; font-size: 10.5px; font-weight: 500; color: var(--muted); }
  .rank .chi small.su { color: #6ee7b7; font-weight: 700; }
  .rank .gp { min-width: 46px; margin-left: 10px; padding: 3px 0 2px; text-align: center; border-radius: 999px; flex-shrink: 0;
    background: rgba(52, 211, 153, .14); border: 1px solid rgba(52, 211, 153, .6); color: #6ee7b7; font: 800 italic 17px/1.2 var(--display); }
  .rank .gp.zero { background: none; border-color: var(--line); color: var(--muted); }
  .rank .tot { margin-left: auto; font: 800 italic 22px var(--display); color: #6ee7b7; white-space: nowrap; }
  .rank .tot small { font: 600 11px var(--body); color: var(--muted); margin-left: 3px; }
  /* badge "settimane vinte" accanto al nome */
  .vinte { display: inline-block; margin-left: 6px; padding: 1px 7px 0 5px; border-radius: 999px; font: 800 italic 13px/1.45 var(--display);
    color: #fff; background: linear-gradient(180deg, #c26bff, #8b2cf5); box-shadow: 0 0 10px rgba(168, 85, 247, .75);
    vertical-align: 1px; white-space: nowrap; }
  /* badge "giornate vinte": uguale ma azzurro */
  .vinte.giornate { color: #04202b; background: linear-gradient(180deg, #7fe7ff, #1fb6e8); box-shadow: 0 0 10px rgba(31, 182, 232, .7); }
  /* a fine partita: com'è andata nella gara di oggi */
  .esito { margin: 12px 0 4px; padding: 12px 12px 11px; border-radius: 16px; text-align: center;
    background: linear-gradient(180deg, rgba(52, 211, 153, .16), rgba(52, 211, 153, .05)); border: 1px solid rgba(52, 211, 153, .55); }
  .esito small { display: block; font-size: 10px; font-weight: 700; letter-spacing: 2px; color: var(--muted); text-transform: uppercase; }
  .esito b { display: block; margin-top: 4px; font: 800 italic 32px/1 var(--display); text-transform: uppercase; color: #fff; }
  .esito b span { color: #6ee7b7; text-shadow: 0 0 14px rgba(52, 211, 153, .5); }
  .esito em { display: block; margin-top: 5px; font-style: normal; font-size: 12.5px; color: #cfd8e6; }
  .esito.spenta { background: rgba(7, 11, 22, .45); border-color: var(--line); }
  .esito.spenta b { font-size: 24px; color: var(--muted); }

  /* Sfida a un amico */
  .nuovo { display: inline-block; margin-left: 8px; padding: 1px 7px 0; border-radius: 999px; background: var(--pink); color: #fff;
    font: 800 italic 12px/1.5 var(--display); letter-spacing: 1px; vertical-align: 3px; }
  button.sec { display: block; width: 100%; margin-top: 12px; padding: 13px; border-radius: 16px; border: 1px solid rgba(125, 211, 252, .6);
    background: rgba(125, 211, 252, .1); color: #bfe9ff; font: 800 italic 21px var(--display); text-transform: uppercase; letter-spacing: .5px; }
  button.sec small { display: block; margin-top: 3px; font: 600 12.5px var(--body); text-transform: none; letter-spacing: 0; color: #cfd8e6; }
  .sotto .garatag.sfidatag { border-color: rgba(125, 211, 252, .6); color: var(--sky); }
  /* durante la partita: questa partita vale per la sfida */
  .barra { margin: 0 0 10px; padding: 9px 12px; border-radius: 12px; border: 1px solid rgba(125, 211, 252, .5); background: rgba(125, 211, 252, .1);
    font-size: 13.5px; font-weight: 600; color: #dff3ff; text-align: center; }
  .barra b, b.oro { color: var(--gold); }
  /* pagina delle sfide */
  .oppure { margin: 14px 0 0; text-align: center; font-size: 11px; font-weight: 700; letter-spacing: 2px; color: var(--muted); }
  button.codice { display: block; width: 100%; margin-top: 8px; padding: 12px 12px 10px; border-radius: 16px; text-align: center; color: var(--text);
    border: 1.5px dashed rgba(247, 201, 72, .6); background: rgba(247, 201, 72, .07); }
  .codice small { display: block; font-size: 10px; font-weight: 700; letter-spacing: 2px; color: var(--muted); text-transform: uppercase; }
  .codice b { display: block; margin-top: 2px; font: 800 italic 40px/1 var(--display); letter-spacing: 3px; color: var(--gold); overflow-wrap: anywhere; }
  .codice em { display: block; margin-top: 4px; font-style: normal; font-size: 12px; color: #cfd8e6; }
  .campo { display: flex; gap: 8px; margin-top: 8px; }
  .campo input { flex: 1; width: auto; min-width: 0; padding: 12px 14px; text-transform: uppercase; }
  .campo input::placeholder { text-transform: none; }
  .campo button.main { flex: 0 0 100px; width: auto; margin: 0; padding: 12px; font-size: 19px; }
  .lista { margin-top: 12px; }
  .lista > div { display: flex; align-items: center; gap: 8px; padding: 10px 12px; margin-bottom: 5px; border-radius: 12px; background: rgba(7, 11, 22, .45);
    font-size: 14px; font-weight: 600; }
  .lista > div > span { margin-left: auto; font: 800 italic 17px var(--display); color: var(--gold); white-space: nowrap; }
  .lista em { font-style: normal; font-size: 11px; font-weight: 500; color: var(--muted); }
  .lista .vuota { color: var(--muted); font-weight: 500; font-size: 13px; }
  .lista button { padding: 4px 12px; border-radius: 999px; border: 1px solid rgba(125, 211, 252, .5); background: rgba(125, 211, 252, .06);
    color: var(--sky); font: 600 12px var(--body); }
  .card p.fatto { margin: 12px 0 0; text-align: center; font-size: 13.5px; font-weight: 600; color: #cfd8e6; }
  button.link.rosso { color: var(--rose); }
  /* i due punteggi a confronto */
  .duello { display: flex; align-items: stretch; gap: 8px; margin-top: 10px; }
  .duello > div { flex: 1; min-width: 0; padding: 9px 6px 8px; border-radius: 14px; text-align: center; background: rgba(7, 11, 22, .5); border: 1px solid var(--line); }
  .duello .io { border-color: rgba(52, 211, 153, .6); background: rgba(52, 211, 153, .1); }
  .duello small { display: block; font-size: 10.5px; font-weight: 700; letter-spacing: 1.5px; color: var(--muted); text-transform: uppercase;
    overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
  .duello b { display: block; margin-top: 2px; font: 800 italic 30px/1 var(--display); color: var(--gold); }
  .duello em { display: block; margin-top: 3px; font-style: normal; font-size: 11.5px; color: #cfd8e6; }
  .duello .vs { flex: 0 0 30px; border: 0; background: none; display: flex; align-items: center; justify-content: center;
    font: 800 italic 18px var(--display); color: var(--muted); padding: 0; }
  .risultato { margin-top: 12px; text-align: center; font: 800 italic 28px/1.05 var(--display); text-transform: uppercase; color: var(--muted); }
  .risultato.vinta { color: #6ee7b7; text-shadow: 0 0 14px rgba(52, 211, 153, .5); }
  .risultato.persa { color: var(--rose); }
  .risultato.pari { color: var(--gold); }
  .card p.sottorisultato { margin: 6px 0 0; text-align: center; font-size: 13px; color: #cfd8e6; }
  .conto { margin-top: 8px; text-align: center; font-size: 13px; font-weight: 600; color: #cfd8e6; }
  .conto b { font: 800 italic 17px var(--display); color: var(--gold); }
  /* riquadri della sfida: a fine partita, sopra il benvenuto di chi arriva da un link, e gli avvisi sopra la pagina */
  .sfidacard { border-color: rgba(125, 211, 252, .55); box-shadow: 0 0 22px rgba(125, 211, 252, .16); }
  #sfidaFine { margin-top: 12px; padding: 14px 12px 12px; }
  #sfidaFine h2 { font-size: 23px; margin: 0; }
  #sfidaInvito p { margin-bottom: 0; }
  .velo { position: fixed; inset: 0; z-index: 44; display: flex; align-items: center; justify-content: center; padding: 16px; background: rgba(4, 7, 14, .9); }
  .velo .card { width: 100%; max-width: 398px; margin: 0; max-height: 92vh; overflow: auto; }
  .velo .risultato { margin-top: 0; }
  .toast-errore.nota { border-color: rgba(52, 211, 153, .6); background: #0f2e25; color: #d6ffef; }

  /* Feste */
  .coriandolo { position: fixed; top: -12px; z-index: 32; width: 8px; height: 12px; border-radius: 2px; pointer-events: none;
    animation: cade linear forwards; }
  @keyframes cade { to { transform: translateY(105vh) rotate(720deg); opacity: .8; } }
  .leggenda { position: fixed; inset: 0; z-index: 30; display: flex; flex-direction: column; align-items: center;
    justify-content: center; padding: 16px; text-align: center; overflow: hidden;
    background: radial-gradient(circle at 50% 45%, #5c4611, #1a1408 40%, var(--bg) 75%); animation: flash .7s ease-out; }
  @keyframes flash { from { background: #fff; } }
  .leggenda .corona { font-size: 96px; animation: entra 1s cubic-bezier(.2, 1.6, .4, 1) .4s both; }
  .leggenda h1 { font-size: 46px; line-height: 1; color: var(--gold); text-shadow: 0 0 18px var(--gold), 0 0 40px #e76f51;
    animation: entra 1s cubic-bezier(.2, 1.6, .4, 1) .8s both, bagliore 1.2s ease-in-out 1.8s infinite alternate; }
  .leggenda p { margin-top: 12px; font-size: 16px; animation: compare .8s 1.6s both; }
  .leggenda small { margin-top: 28px; font-size: 12px; opacity: .6; animation: compare .8s 3s both; }
  @keyframes entra { from { transform: scale(0) rotate(-25deg); opacity: 0; } }
  @keyframes compare { from { opacity: 0; transform: translateY(10px); } }
  @keyframes bagliore { to { text-shadow: 0 0 28px var(--gold), 0 0 70px #e76f51; } }
  .trema { animation: trema .45s linear 4; }
  @keyframes trema { 20% { transform: translate(-9px, 6px) rotate(-1deg); } 40% { transform: translate(8px, -7px) rotate(1deg); }
    60% { transform: translate(-7px, -8px); } 80% { transform: translate(7px, 8px) rotate(-1deg); } }
  .scheggia { position: fixed; left: 50%; top: 42%; z-index: 31; font-size: 24px; pointer-events: none;
    animation: esplodi 1.7s cubic-bezier(.1, .8, .3, 1) forwards; }
  @keyframes esplodi { from { transform: translate(-50%, -50%) scale(.2); opacity: 1; }
    to { transform: translate(var(--dx), var(--dy)) rotate(var(--r)) scale(1.3); opacity: 0; } }
  @media (prefers-reduced-motion: reduce) { .trema, .gioc.nuova, .gioc.nuova.top11 .fig-maglia, .player.top11::after { animation: none !important; } }

  .toast-errore { position: fixed; left: 16px; right: 16px; max-width: 398px; margin: 0 auto; z-index: 40; padding: 12px 14px;
    border-radius: 14px; border: 1px solid rgba(251, 113, 133, .6); background: #3a1320; color: #ffd0d7; font-size: 14px;
    font-weight: 600; box-shadow: 0 12px 30px rgba(0, 0, 0, .6); animation: toast .25s ease-out; }
  @keyframes toast { from { opacity: 0; transform: translateY(8px); } }
  .error { margin-top: 14px; padding: 12px 14px; border-radius: 14px; border: 1px solid rgba(251, 113, 133, .4);
    background: rgba(251, 113, 133, .12); color: #ffd0d7; font-size: 14px; }
  .note { font-size: 11px; color: var(--muted); text-align: center; margin-top: 18px; }
</style>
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

<script>
const $ = (id) => document.getElementById(id);
const SOGLIE_GOL = <?= json_encode(SOGLIE_GOL) ?>; // da config.php
const FASCE_CAPITANO = <?= json_encode($fasce_capitano) ?>;
const BONUS_FISSI = { 3: <?= (int) BONUS_DIFESA_A_3 ?>, 5: <?= (int) BONUS_DIFESA_A_5 ?> }; // per numero di difensori
const ETICHETTE_GOL = ["😶 Squadra a secco", "🤔 Squadra da rivedere", "👍 Buona squadra", "💪 Grande squadra",
  "🔥 SUPER SQUADRA! 🔥", "👑 Squadra leggendaria 👑"];
const golDi = (punti) => SOGLIE_GOL.filter((s) => punti >= s).length;
// ===== Suoni (generati al volo, nessun file) e vibrazione. Si spengono col pulsante 🔊 (scelta ricordata sul telefono)
const Suono = (() => {
  let ctx = null;
  let attivo = true;
  try { attivo = localStorage.getItem("fd_suono") !== "0"; } catch (e) {}
  const audio = () => {
    const AC = window.AudioContext || window.webkitAudioContext;
    if (!AC) return null;
    if (!ctx) ctx = new AC();
    if (ctx.state === "suspended") ctx.resume();
    return ctx;
  };
  function nota(freq, durata = 0.08, tipo = "square", volume = 0.05, ritardo = 0) {
    if (!attivo) return;
    const c = audio();
    if (!c) return;
    const t = c.currentTime + ritardo, o = c.createOscillator(), g = c.createGain();
    o.type = tipo;
    o.frequency.setValueAtTime(freq, t);
    g.gain.setValueAtTime(volume, t);
    g.gain.exponentialRampToValueAtTime(0.0001, t + durata);
    o.connect(g).connect(c.destination);
    o.start(t);
    o.stop(t + durata + 0.02);
  }
  // vibra solo dopo il primo tocco dell'utente (prima il browser la blocca comunque)
  const vibra = (p) => {
    const toccato = !navigator.userActivation || navigator.userActivation.hasBeenActive;
    if (attivo && toccato && navigator.vibrate) { try { navigator.vibrate(p); } catch (e) {} }
  };
  return {
    get attivo() { return attivo; },
    imposta(v) { attivo = v; try { localStorage.setItem("fd_suono", v ? "1" : "0"); } catch (e) {} },
    sblocca: () => { if (attivo) audio(); },
    tic: () => nota(1100 + Math.random() * 400, 0.025, "square", 0.018),
    stop: () => { nota(180, 0.14, "triangle", 0.1); nota(360, 0.08, "square", 0.03); vibra(30); },
    scelta: () => { nota(523, 0.07, "sine", 0.08); nota(784, 0.1, "sine", 0.07, 0.06); vibra(15); },
    gol: (n) => { for (let i = 0; i < n; i++) nota(587 + i * 120, 0.14, "triangle", 0.08, 0.15 + i * 0.18); },
    superSquadra: () => {
      [523, 659, 784, 1047].forEach((f, i) => nota(f, 0.22, "triangle", 0.09, i * 0.12));
      nota(1047, 0.7, "sine", 0.07, 0.5); nota(1319, 0.7, "sine", 0.05, 0.5);
      vibra([60, 40, 60, 40, 140]);
    },
    leggenda: () => {
      nota(55, 0.9, "sawtooth", 0.12); nota(82, 0.9, "square", 0.05); // boato
      [392, 523, 659, 784, 1047, 1319].forEach((f, i) => nota(f, 0.3, "triangle", 0.09, 0.5 + i * 0.14));
      [1047, 1319, 1568].forEach((f) => nota(f, 1.6, "sine", 0.05, 1.4));
      vibra([250, 80, 250, 80, 500]);
    },
  };
})();
document.addEventListener("pointerdown", () => Suono.sblocca(), { once: true });

const esc = (s) => String(s).replace(/[&<>"']/g, (c) => `&#${c.charCodeAt(0)};`);
let stato = null;
let mostraFormazione = false; // a fine partita: false = classifica, true = campo con la formazione

// attendi: promessa opzionale da aspettare prima di mostrare la risposta (es. fine dell'effetto slot machine)
// ripristina: stato a cui tornare se la richiesta fallisce (serve quando la pagina ha già mostrato il risultato in anticipo)
async function api(azione, dati = {}, attendi = null, ripristina = null) {
  const opts = azione === "stato" ? {} : { method: "POST", body: new URLSearchParams({ azione, ...dati }) };
  try {
    const r = await fetch("api.php" + (azione === "stato" ? "?azione=stato" : ""), opts);
    const json = await r.json();
    if (attendi) await attendi;
    if (!json.errore) { stato = json; notaGara(json.gara); }
    else if (ripristina) stato = ripristina;
    if (stato) render();
    if (json.errore) mostraErrore(json.errore);
  } catch (e) {
    if (attendi) await attendi;
    if (ripristina) stato = ripristina;
    if (stato) render();
    mostraErrore("Connessione non riuscita, riprova");
  }
}

// Gli errori compaiono vicino al punto appena toccato (appena sopra il dito), così si vedono anche in fondo alla pagina.
// Senza un tocco recente (es. errore all'apertura) restano in cima alla pagina.
let ultimoTocco = null;
document.addEventListener("pointerdown", (e) => {
  ultimoTocco = { y: e.clientY, quando: Date.now() };
  document.querySelectorAll(".toast-errore").forEach((t) => t.remove()); // un nuovo tocco chiude l'errore precedente
}, true);
function mostraErrore(msg) {
  document.querySelectorAll(".toast-errore").forEach((t) => t.remove());
  if (!ultimoTocco || Date.now() - ultimoTocco.quando > 20000) {
    $("errore").innerHTML = `<p class="error">${esc(msg)}</p>`;
    return;
  }
  const t = document.createElement("div");
  t.className = "toast-errore";
  t.setAttribute("role", "alert");
  t.textContent = "⚠️ " + msg;
  t.style.top = Math.min(Math.max(ultimoTocco.y - 80, 12), window.innerHeight - 100) + "px";
  document.body.appendChild(t);
  setTimeout(() => t.remove(), 6000);
}

function render() {
  $("errore").innerHTML = "";
  if (!stato.completa) { festaFatta = false; schedaFine = null; }
  $("hello").textContent = stato.utente ? `Ciao, ${stato.utente}` : "";
  // durante la partita: "🏁 2 di 5" se conta per la gara di oggi
  const inGara = !!(stato.gara && stato.gara.tentativo && stato.modulo && !stato.completa);
  $("garaTag").hidden = !inGara;
  if (inGara) $("garaTag").textContent = `🏁 ${stato.gara.tentativo} di ${stato.gara.tentativi}`;
  // durante la partita: "⚔️ Sfida" (o "⚔️ 1 di 3" se la sfida vale più partite) e la riga con l'avversario
  const sp = stato.sfida ? stato.sfida.partita : null, inSfida = !!(sp && stato.modulo && !stato.completa);
  $("sfidaTag").hidden = $("sfidaBarra").hidden = !inSfida;
  if (inSfida) {
    const una = stato.sfida.partite === 1;
    $("sfidaTag").textContent = una ? "⚔️ Sfida" : `⚔️ ${sp.partita} di ${stato.sfida.partite}`;
    $("sfidaBarra").innerHTML = `⚔️ ${sp.con ? `Sfida con <b>${esc(sp.con)}</b>` : "La tua sfida"} · ${una ? "" : `partita ${sp.partita} di ${stato.sfida.partite} · `}`
      + (sp.da_battere !== null ? `da battere <b>${sp.da_battere.toFixed(2)}</b>` : sp.con ? "non ha ancora giocato" : "aspetta un amico");
  }
  if (!stato.utente) sfideAperta = false;
  $("note").textContent = `Fantamedie Serie A ${stato.stagione}`;
  $("hello").textContent += stato.modulo ? ` · ${stato.modulo}` : "";
  const schermata = !stato.utente ? "registrazione"
    : rosaAperta ? "rosaView"
    : classificaAperta ? "classificaView"
    : sfideAperta && !stato.modulo ? "sfideView"
    : !stato.modulo ? "sceltaModulo"
    : stato.classifica && !mostraFormazione ? "fine" : "gioco";
  ["registrazione", "sceltaModulo", "gioco", "fine", "rosaView", "classificaView", "sfideView"]
    .forEach((id) => ($(id).hidden = id !== schermata));
  $("sfidaInvito").hidden = true;
  // "❓ Come si gioca" in alto: non c'è in registrazione (lì bastano i 3 passi, le regole complete restano chiuse)
  // né nella scelta del modulo (lì c'è il pulsante grande sotto i moduli)
  $("infoBtn").hidden = schermata === "registrazione" || schermata === "sceltaModulo";
  if (schermata === "registrazione") {
    $("regoleTendina").hidden = true;
    $("infoBtn").classList.remove("aperto");
    renderInvitoNuovo();
  }
  if (schermata === "sfideView") return renderSfide();
  $("totalBox").hidden = schermata !== "gioco";
  if (schermata === "sceltaModulo") return renderModuli();
  if (schermata === "fine") return renderClassifica();
  if (schermata === "rosaView") return renderRosa();
  if (schermata === "classificaView") return renderClassificaGenerale();
  if (schermata !== "gioco") return;

  disegnaCampo($("pitch"), stato.slot);
  $("total").textContent = stato.punteggio.toFixed(2); // fantamedie + bonus, come in classifica
  renderModificatore();
  renderCapitano();
  renderEstrazione();

  $("drawBtn").textContent = stato.completa ? "🔄 Nuova partita" : "🎰 Spin";
  $("drawBtn").disabled = !stato.completa && !stato.puo_sorteggiare;

  const sq = stato.sorteggiata;
  if (!sq) {
    capitanoOn = false;
    $("draw").innerHTML = !stato.completa ? "" : stato.classifica
      ? `<button class="link" id="vediClassifica">🏆 Torna alla classifica</button>`
      : `<h2>Squadra completa! Punteggio: <span>${stato.punteggio.toFixed(2)}</span></h2>`;
    return;
  }
  // finché il capitano non è nominato: interruttore sopra la lista e bollino ©+N su chi darebbe un bonus
  const scegliCap = !stato.capitano;
  const on = stato.capitano_obbligato || (scegliCap && capitanoOn);
  const interruttore = !scegliCap ? "" : stato.capitano_obbligato
    ? `<button class="cap-toggle on" type="button" disabled><span class="sw"></span>
        <span>©️ Ultimo giocatore: sarà il tuo capitano<small>non l'hai ancora nominato</small></span></button>`
    : `<button class="cap-toggle${on ? " on" : ""}" id="capToggle" type="button"><span class="sw"></span>
        <span>©️ Nomina capitano con questa scelta<small>${on ? "tocca il giocatore: sarà il tuo capitano" : "una volta sola a partita"}</small></span></button>`;
  // difesa a 4 o a 5: sulla MV di portieri e difensori compare "MOD - MV", perché è quella che conta per il modificatore
  const conMod = (g) => Number(stato.modulo[0]) >= 4 && "PD".includes(g.ruolo);
  $("draw").className = "draw" + (on ? " cap-on" : "");
  $("draw").innerHTML = `<h2>Sorteggiata: <span>${esc(sq.nome)} ${sq.stagione}</span> — scegli un giocatore</h2>` + interruttore +
    sq.giocatori.map((g) => `<button class="player${g.top11 ? " top11" : ""}" data-id="${g.id}" ${g.sceglibile ? "" : "disabled"}>
      <span class="badge ${g.ruolo}">${g.ruolo}</span><span class="nm">${esc(g.nome)}${g.top11 ? `<span class="t11">TOP 11</span>` : ""}</span>
      <span class="vals">${scegliCap && g.bonus_capitano ? `<span class="cb">©+${g.bonus_capitano}</span>` : ""}
      <span class="mv${conMod(g) ? " mvmod" : ""}"><small class="lbl">${conMod(g) ? "MOD - " : ""}MV</small> ${g.media_voto.toFixed(2)}</span>
      <span class="fm"><small class="lbl">FM</small> ${g.fantamedia.toFixed(2)}</span></span></button>`).join("");
  adattaNomi();
}

// Se una riga della lista non ci sta nemmeno con il nome a capo (nome lungo di una parola sola su un telefono stretto),
// il nome si rimpicciolisce un pelo, mai sotto 12px. Su un telefono da 360 succede solo a un paio di nomi.
function adattaNomi() {
  $("draw").querySelectorAll(".player").forEach((b) => {
    const nm = b.querySelector(".nm"), vals = b.querySelector(".vals");
    nm.style.fontSize = "";
    nm.classList.remove("stretto");
    const margine = parseFloat(getComputedStyle(b).paddingRight) - .5;
    const fuori = () => vals.getBoundingClientRect().right > b.getBoundingClientRect().right - margine;
    for (let px = 14.75; px >= 12 && fuori(); px -= .25) nm.style.fontSize = px + "px";
    if (fuori()) nm.classList.add("stretto"); // telefoni minuscoli: il nome viene tagliato, ma MV e FM restano dentro
  });
}
addEventListener("resize", adattaNomi);
if (document.fonts) document.fonts.ready.then(adattaNomi); // con il carattere definitivo le larghezze cambiano

// Riga del capitano sotto il calcolatore: chi è e quanto vale, oppure le fasce finché non è nominato
let capitanoOn = false; // interruttore "Nomina capitano con questa scelta"
function renderCapitano() {
  const c = stato.capitano;
  $("capbar").hidden = stato.completa && !c;
  $("capbar").className = "modbar capbar" + (c ? "" : " nessuno");
  $("capbar").innerHTML = c
    ? `<span>©️ Capitano <b>${esc(c.nome)}</b><small>MV ${c.media_voto.toFixed(2)}</small></span><span>Bonus <b>+${c.bonus}</b></span>`
    : `<span>©️ Capitano <b>non ancora nominato</b><small>${FASCE_CAPITANO}</small></span>`;
}

// Calcolatore del modificatore difesa: compare dal primo portiere/difensore schierato, identico per difesa a 4 e a 5
// (niente per la difesa a 3). Il bonus fisso della difesa a 3 o a 5 non c'entra: si vede sotto il punteggio in alto.
function renderModificatore() {
  const m = stato.modificatore;
  $("totalFisso").textContent = stato.bonus_fisso ? `🧱 +${stato.bonus_fisso} difesa a ${stato.modulo[0]}` : "";
  $("modbar").hidden = !m || !m.attivo;
  if ($("modbar").hidden) return;
  const chi = [m.portiere ? "P" : "", m.difensori ? `${m.difensori} D` : ""].filter(Boolean).join(" + ");
  const difesaCompleta = stato.slot.every((s) => !"PD".includes(s.ruolo) || s.giocatore);
  const prossima = m.prossima ? ` · +${m.prossima.bonus} da ${m.prossima.soglia.toFixed(2)}` : "";
  $("modbar").innerHTML = `<span>🛡️ Media difesa <b>${m.media.toFixed(2)}</b><small>${chi} migliori per MV${prossima}</small></span>` +
    `<span>Modificatore <b>+${m.bonus}</b>${difesaCompleta ? "" : "<small>provvisorio</small>"}</span>`;
}

// Riquadri ANNATA/SQUADRA: mostrano l'ultimo sorteggio, si svuotano a inizio partita
let ultimoSorteggio = null;
function renderEstrazione() {
  if (stato.sorteggiata) ultimoSorteggio = { annata: stato.sorteggiata.stagione, squadra: stato.sorteggiata.nome };
  else if (!stato.slot.some((s) => s.giocatore)) ultimoSorteggio = null;
  $("estrAnnata").textContent = ultimoSorteggio ? ultimoSorteggio.annata : "–";
  $("estrSquadra").textContent = ultimoSorteggio ? ultimoSorteggio.squadra : "–";
  $("respinInfo").textContent = `🔄 Respin rimasti: ${stato.respin.rimasti}`;
  $("respinAnnata").disabled = !stato.respin.annata;
  $("respinSquadra").disabled = !stato.respin.squadra;
}

// Effetto slot machine: annate e squadre scorrono per ~1 secondo; la promessa si risolve quando si ferma.
// I nomi servono solo per l'animazione (il sorteggio vero lo fa il server).
const SQUADRE_RULLO = ["Atalanta", "Benevento", "Bologna", "Brescia", "Cagliari", "Carpi", "Chievo", "Como", "Cremonese",
  "Crotone", "Empoli", "Fiorentina", "Frosinone", "Genoa", "Hellas Verona", "Inter", "Juventus", "Lazio", "Lecce", "Milan",
  "Monza", "Napoli", "Palermo", "Parma", "Pescara", "Pisa", "Roma", "Salernitana", "Sampdoria", "Sassuolo", "SPAL", "Spezia",
  "Torino", "Udinese", "Venezia"];
// quali: riquadri che girano (entrambi per il sorteggio, uno solo per un respin)
function rullo(durata = 1000, quali = ["annata", "squadra"]) {
  const anni = (stato.stagione.match(/\d{4}/g) || []).map(Number);
  const [da, a] = [anni[0] || 2025, anni[anni.length - 1] || 2025];
  const caso = (lista) => lista[Math.floor(Math.random() * lista.length)];
  const box = { annata: $("boxAnnata"), squadra: $("boxSquadra") };
  quali.forEach((q) => (box[q].className = "gira"));
  const giro = setInterval(() => {
    Suono.tic();
    const y = da + Math.floor(Math.random() * (a - da + 1));
    if (quali.includes("annata")) $("estrAnnata").textContent = `${y}/${String(y + 1).slice(2)}`;
    if (quali.includes("squadra")) $("estrSquadra").textContent = caso(SQUADRE_RULLO);
  }, 70);
  return new Promise((ok) => setTimeout(() => {
    clearInterval(giro);
    quali.forEach((q) => (box[q].className = "fermo"));
    Suono.stop();
    ok();
  }, durata));
}

async function respin(tipo) {
  $("respinAnnata").disabled = $("respinSquadra").disabled = $("drawBtn").disabled = true;
  $("draw").querySelectorAll(".player").forEach((b) => (b.disabled = true));
  await api("respin", { tipo }, rullo(800, [tipo]));
}
$("respinAnnata").onclick = () => respin("annata");
$("respinSquadra").onclick = () => respin("squadra");

// Contenuto di una carta modulo: mini-campo con i pallini e nome del modulo
// Difesa a 3 e a 5 mostrano sempre il loro bonus fisso (bollino sul campo e riga sotto il nome),
// così lo vede anche chi non legge le regole
const cartaModulo = (codice, slot) => {
  const fisso = BONUS_FISSI[codice[0]] || 0;
  return `<div class="mini">${slot.map((s) => `<span class="${s.ruolo}" style="left:${s.x}%;top:${s.y}%"></span>`).join("")}
    ${fisso ? `<i class="bonus5">+${fisso}</i>` : ""}</div>
  <b>${codice}</b><small class="extra">${fisso ? `🧱 +${fisso} punti` : "&nbsp;"}</small>`;
};

// Posizioni dei pallini per l'animazione (stessa disposizione di formazione() in api.php)
const MODULI_RULLO = ["3-4-3", "3-5-2", "4-3-3", "4-4-2", "4-5-1", "5-3-2", "5-4-1"];
function posizioniModulo(m) {
  const [dif, cen, att] = m.split("-").map(Number);
  const X = { 1: [50], 2: [35, 65], 3: [20, 50, 80], 4: [13, 37, 63, 87], 5: [10, 30, 50, 70, 90] };
  const out = [];
  [["A", att, 14], ["C", cen, 42], ["D", dif, 70]].forEach(([ruolo, n, y]) => {
    for (let i = 0; i < n; i++) {
      const est = n >= 3 && (i === 0 || i === n - 1);
      const dy = ruolo === "A" ? (est ? 3 : 0) : ruolo === "D" ? (est ? -3 : 0) : (est ? 0 : 3);
      out.push({ ruolo, x: X[n][i], y: y + dy });
    }
  });
  out.push({ ruolo: "P", x: 50, y: 89 });
  return out;
}

// Slot machine dei moduli: all'ingresso di ogni partita nuova le 3 carte girano e si fermano una dopo l'altra
let moduliMostrati = null;
function renderModuli() {
  renderGaraBox();
  renderSfidaBtn();
  avvisiSfida();
  const chiave = stato.opzioni.map((o) => o.codice).join("|");
  const carte = stato.opzioni.map((o) => `<button class="modulo" data-codice="${o.codice}">${cartaModulo(o.codice, o.slot)}</button>`);
  if (chiave === moduliMostrati) {
    if (!$("moduli").querySelector(".gira")) $("moduli").innerHTML = carte.join("");
    return;
  }
  moduliMostrati = chiave;
  const opzioni = stato.opzioni; // fissate all'inizio del giro
  $("moduli").innerHTML = opzioni.map(() => `<button class="modulo gira" disabled></button>`).join("");
  const bottoni = [...$("moduli").children];
  const giro = setInterval(() => bottoni.forEach((b, i) => {
    if (!b.classList.contains("gira")) return;
    if (i === 0) Suono.tic();
    const m = MODULI_RULLO[Math.floor(Math.random() * MODULI_RULLO.length)];
    b.innerHTML = cartaModulo(m, posizioniModulo(m));
  }), 90);
  opzioni.forEach((o, i) => setTimeout(() => {
    const b = bottoni[i];
    b.className = "modulo fermo";
    Suono.stop();
    b.dataset.codice = o.codice;
    b.innerHTML = cartaModulo(o.codice, o.slot);
    if (i === opzioni.length - 1) {
      clearInterval(giro);
      bottoni.forEach((x) => (x.disabled = false));
    }
  }, 900 + i * 400));
}

$("moduli").onclick = async (e) => {
  const btn = e.target.closest(".modulo");
  if (!btn) return;
  $("moduli").querySelectorAll(".modulo").forEach((b) => (b.disabled = true));
  Suono.scelta();
  await api("modulo", { codice: btn.dataset.codice });
};

// ===== Maglie: colori e motivo di ogni squadra (solo colori, nessuno stemma). [colore 1, colore 2, motivo, colore scritta]
// Sulla maglia c'è la FM; sulle maglie con un motivo la FM va su una toppa scura per leggersi sempre.
// motivi: tinta (unita, finiture col colore 2), strisce (verticali), meta (metà e metà), fascia (orizzontale),
// croce, v (V sul petto)
const COLORI_MAGLIE = {
  "Atalanta": ["#1d5ba8", "#111111", "strisce", "#ffffff"], "Benevento": ["#d4202a", "#f5c400", "strisce", "#ffffff"],
  "Bologna": ["#1a2f6e", "#c8102e", "meta", "#ffffff"], "Brescia": ["#1f74c4", "#ffffff", "v", "#ffffff"],
  "Cagliari": ["#a3182c", "#0f2a5c", "meta", "#ffffff"], "Carpi": ["#ffffff", "#d71920", "tinta", "#d71920"],
  "Chievo": ["#f5d000", "#1c3a8a", "tinta", "#1c3a8a"], "Como": ["#1b4fa0", "#ffffff", "tinta", "#ffffff"],
  "Cremonese": ["#9ea3a9", "#c8102e", "strisce", "#ffffff"], "Crotone": ["#1c2f6b", "#c8102e", "strisce", "#ffffff"],
  "Empoli": ["#1f6fc5", "#ffffff", "tinta", "#ffffff"], "Fiorentina": ["#5b2a86", "#ffffff", "tinta", "#ffffff"],
  "Frosinone": ["#f7d417", "#1f5fae", "tinta", "#1f5fae"], "Genoa": ["#a3182c", "#12285c", "meta", "#ffffff"],
  "Hellas Verona": ["#1b3f8f", "#f7d417", "tinta", "#f7d417"], "Inter": ["#0a4ea2", "#111111", "strisce", "#ffffff"],
  "Juventus": ["#ffffff", "#111111", "strisce", "#e0b64a"], "Lazio": ["#8fc8ea", "#ffffff", "tinta", "#0b2a55"],
  "Lecce": ["#f7d417", "#c8102e", "strisce", "#ffffff"], "Milan": ["#c8102e", "#111111", "strisce", "#ffffff"],
  "Monza": ["#d71920", "#ffffff", "tinta", "#ffffff"], "Napoli": ["#1e8fd6", "#ffffff", "tinta", "#ffffff"],
  "Palermo": ["#f4a6c0", "#111111", "tinta", "#111111"], "Parma": ["#ffffff", "#111111", "croce", "#1b3f8f"],
  "Pescara": ["#ffffff", "#3aa0e0", "strisce", "#0b2a55"], "Pisa": ["#0a4ea2", "#111111", "strisce", "#ffffff"],
  "Roma": ["#8e1f2f", "#f5b800", "tinta", "#f5b800"], "Salernitana": ["#7a1e2c", "#ffffff", "tinta", "#ffffff"],
  "Sampdoria": ["#1d4fa3", "#ffffff", "fascia", "#ffffff"], "Sassuolo": ["#0a8a3a", "#111111", "strisce", "#ffffff"],
  "SPAL": ["#ffffff", "#2d7ed6", "strisce", "#0b2a55"], "Spezia": ["#ffffff", "#111111", "tinta", "#111111"],
  "Torino": ["#7a1e2c", "#ffffff", "tinta", "#ffffff"], "Udinese": ["#ffffff", "#111111", "strisce", "#ffffff"],
  "Venezia": ["#111111", "#f47b20", "tinta", "#f47b20"],
};
let contaMaglie = 0; // id univoci per il ritaglio di ogni maglia
function maglia(squadra, testo) {
  const [c1, c2, motivo, scritta] = COLORI_MAGLIE[squadra] || ["#cfd6e2", "#6b7a93", "tinta", "#1c1405"];
  const id = "mg" + ++contaMaglie;
  const disegni = {
    tinta: "",
    strisce: [4, 12, 20, 28, 36].map((x) => `<rect x="${x}" y="0" width="4" height="34" fill="${c2}"/>`).join(""),
    meta: `<rect x="20" y="0" width="20" height="34" fill="${c2}"/>`,
    fascia: `<rect x="0" y="14" width="40" height="7" fill="${c2}"/><rect x="0" y="15.5" width="40" height="1.3" fill="#d71920"/>
             <rect x="0" y="18.2" width="40" height="1.3" fill="#111"/>`,
    croce: `<rect x="17.5" y="0" width="5" height="34" fill="${c2}"/><rect x="0" y="12" width="40" height="5" fill="${c2}"/>`,
    v: `<path d="M13 4 L20 17 L27 4 L24 4 L20 11 L16 4 Z" fill="${c2}"/>`,
  };
  const forma = "M8 2 L15 0 Q20 4 25 0 L32 2 L40 9 L35 15 L32 12 L32 34 L8 34 L8 12 L5 15 L0 9 Z";
  // colore della FM e del suo bordo: bordo chiaro se la scritta è scura, scuro se è chiara
  const colore = motivo === "tinta" ? scritta : "#ffffff";
  const [r, g, b] = [1, 3, 5].map((i) => parseInt(colore.slice(i, i + 2), 16));
  const scura = 0.299 * r + 0.587 * g + 0.114 * b < 128;
  return `<svg class="fig-maglia" viewBox="0 0 40 34" aria-hidden="true">
    <defs><clipPath id="${id}"><path d="${forma}"/></clipPath></defs>
    <g clip-path="url(#${id})"><rect width="40" height="34" fill="${c1}"/>${disegni[motivo] || ""}</g>
    <path d="${forma}" fill="none" stroke="${motivo === "tinta" ? c2 : "rgba(0,0,0,.35)"}" stroke-width="1.4"/>
    ${motivo === "tinta" ? "" : `<rect x="8.5" y="17" width="23" height="12" rx="2.5" fill="rgba(0,0,0,.55)"/>`}
    <text x="20" y="26.5" text-anchor="middle" font-family="Barlow Condensed, sans-serif" font-weight="800" font-style="italic"
      font-size="11.5" fill="${colore}" stroke="${scura ? "rgba(255,255,255,.55)" : "rgba(0,0,0,.5)"}"
      stroke-width="${scura ? 1.2 : 1.8}" paint-order="stroke">${esc(testo)}</text></svg>`;
}

// Maglia tratteggiata per i posti vuoti
const magliaVuota = (ruolo) => `<svg class="fig-maglia" viewBox="0 0 40 34" aria-hidden="true">
  <path d="M8 2 L15 0 Q20 4 25 0 L32 2 L40 9 L35 15 L32 12 L32 34 L8 34 L8 12 L5 15 L0 9 Z" fill="rgba(0,0,0,.18)"
    stroke="rgba(255,255,255,.5)" stroke-width="1.3" stroke-dasharray="3 2"/>
  <text x="20" y="26" text-anchor="middle" font-family="Barlow Condensed, sans-serif" font-weight="800" font-style="italic"
    font-size="13" fill="rgba(255,255,255,.6)">${ruolo}</text></svg>`;

// Disegna i giocatori sul campo (usato sia per la partita sia per le rose della classifica)
function disegnaCampo(campo, slot) {
  // solo il giocatore appena scelto fa l'animazione di entrata (non tutti a ogni aggiornamento)
  const prima = campo.figurine || [];
  const ora = slot.map((s) => (s.giocatore ? `${s.giocatore.nome}|${s.giocatore.stagione}` : ""));
  const primoDisegno = !campo.figurine;
  // se il campo è identico a quello già disegnato non si tocca: così le animazioni in corso (ingresso, lampo dei Top 11)
  // non vengono interrotte quando arriva la conferma del server
  const firma = JSON.stringify(slot);
  if (campo.firma === firma) return;
  campo.firma = firma;
  campo.figurine = ora;
  campo.querySelectorAll(".slot").forEach((e) => e.remove());
  slot.forEach((s, i) => {
    const g = s.giocatore;
    const nuova = g && !primoDisegno && prima[i] !== ora[i] ? " nuova" : "";
    campo.insertAdjacentHTML("beforeend", `<div class="slot" style="left:${s.x}%;top:${s.y}%">${g
      ? `<div class="gioc${nuova}${g.top11 ? " top11" : ""}">${maglia(g.squadra, g.fantamedia.toFixed(2))}${g.capitano ? `<span class="fascia">C</span>` : ""}<div class="gioc-nome">${esc(g.nome)}</div>
          <div class="gioc-info"><span class="r ${s.ruolo}">${s.ruolo}</span> ${g.stagione.slice(2)} · MV ${g.media_voto.toFixed(2)}</div></div>`
      : `<div class="gioc">${magliaVuota(s.ruolo)}</div>`}</div>`);
  });
}

// ===== Condividi: immagine 1080x1350 della rosa (campo, maglie, punteggio) disegnata sul telefono, da mandare o salvare
function rettTondo(c, x, y, w, h, r) {
  c.beginPath();
  c.moveTo(x + r, y); c.arcTo(x + w, y, x + w, y + h, r); c.arcTo(x + w, y + h, x, y + h, r);
  c.arcTo(x, y + h, x, y, r); c.arcTo(x, y, x + w, y, r); c.closePath();
}
// stessa maglia di maglia(), ma sul canvas: (cx, top) = centro in alto, k = scala rispetto al disegno 40x34
function magliaCanvas(c, squadra, testo, cx, top, k) {
  const [c1, c2, motivo, scritta] = COLORI_MAGLIE[squadra] || ["#cfd6e2", "#6b7a93", "tinta", "#1c1405"];
  const forma = new Path2D("M8 2 L15 0 Q20 4 25 0 L32 2 L40 9 L35 15 L32 12 L32 34 L8 34 L8 12 L5 15 L0 9 Z");
  c.save();
  c.translate(cx - 20 * k, top); c.scale(k, k);
  c.save(); c.clip(forma);
  c.fillStyle = c1; c.fillRect(0, 0, 40, 34);
  c.fillStyle = c2;
  if (motivo === "strisce") [4, 12, 20, 28, 36].forEach((x) => c.fillRect(x, 0, 4, 34));
  if (motivo === "meta") c.fillRect(20, 0, 20, 34);
  if (motivo === "fascia") { c.fillRect(0, 14, 40, 7); c.fillStyle = "#d71920"; c.fillRect(0, 15.5, 40, 1.3); c.fillStyle = "#111"; c.fillRect(0, 18.2, 40, 1.3); }
  if (motivo === "croce") { c.fillRect(17.5, 0, 5, 34); c.fillRect(0, 12, 40, 5); }
  if (motivo === "v") c.fill(new Path2D("M13 4 L20 17 L27 4 L24 4 L20 11 L16 4 Z"));
  c.restore();
  c.lineWidth = 1.4; c.strokeStyle = motivo === "tinta" ? c2 : "rgba(0,0,0,.35)"; c.stroke(forma);
  if (motivo !== "tinta") { c.fillStyle = "rgba(0,0,0,.55)"; rettTondo(c, 8.5, 17, 23, 12, 2.5); c.fill(); }
  const colore = motivo === "tinta" ? scritta : "#ffffff";
  const [r, g, b] = [1, 3, 5].map((i) => parseInt(colore.slice(i, i + 2), 16));
  const scura = 0.299 * r + 0.587 * g + 0.114 * b < 128;
  c.font = 'italic 800 11.5px "Barlow Condensed", sans-serif'; c.textAlign = "center"; c.lineJoin = "round";
  c.lineWidth = scura ? 1.2 : 1.8; c.strokeStyle = scura ? "rgba(255,255,255,.55)" : "rgba(0,0,0,.5)";
  c.strokeText(testo, 20, 26.5); c.fillStyle = colore; c.fillText(testo, 20, 26.5);
  c.restore();
}
// Logo (iniziali FA su riquadro blu notte, con la barretta bianca e oro): (x, y) = angolo in alto a sinistra, l = lato
function logoCanvas(c, x, y, l) {
  c.save();
  const g = c.createRadialGradient(x + l / 2, y, 0, x + l / 2, y, l);
  g.addColorStop(0, "#1b2a4d"); g.addColorStop(0.7, "#0b1222"); g.addColorStop(1, "#070b16");
  c.fillStyle = g; rettTondo(c, x, y, l, l, l * 0.22); c.fill();
  c.strokeStyle = "rgba(255,255,255,.18)"; c.lineWidth = 1.5; c.stroke();
  c.font = `italic 800 ${l * 0.62}px "Barlow Condensed", sans-serif`; c.textBaseline = "alphabetic"; c.textAlign = "left";
  const wF = c.measureText("F").width, wD = c.measureText("A").width, x0 = x + (l - wF - wD) / 2 - l * 0.01, yb = y + l * 0.66;
  c.fillStyle = "#fff"; c.fillText("F", x0, yb);
  c.fillStyle = "#f7c948"; c.fillText("A", x0 + wF, yb);
  const bx = x + l * 0.22, bw = l * 0.56, by = y + l * 0.78, bh = l * 0.04;
  c.fillStyle = "#fff"; rettTondo(c, bx, by, bw, bh, bh / 2); c.fill();
  c.fillStyle = "#f7c948"; rettTondo(c, bx + bw / 2, by, bw / 2, bh, bh / 2); c.fill(); c.fillRect(bx + bw / 2, by, bh, bh);
  c.restore();
}
// d = { utente, modulo, totale, slot, dettaglio }
async function immagineRosa(d) {
  const FONT = '"Barlow Condensed", sans-serif', CORPO = "Inter, system-ui, sans-serif";
  try { await Promise.all(['italic 800 40px "Barlow Condensed"', '800 24px "Barlow Condensed"', '700 26px "Barlow Condensed"',
      '600 21px "Barlow Condensed"', "600 26px Inter", "500 26px Inter"].map((x) => document.fonts.load(x))); } catch (e) {}
  const W = 1080, H = 1350, cv = document.createElement("canvas");
  cv.width = W; cv.height = H;
  const c = cv.getContext("2d");
  // sfondo "notte allo stadio"
  let g = c.createLinearGradient(0, 0, 0, H);
  g.addColorStop(0, "#101b33"); g.addColorStop(0.6, "#070b16"); g.addColorStop(1, "#06140d");
  c.fillStyle = g; c.fillRect(0, 0, W, H);
  [[120, -40], [W - 120, -40]].forEach(([x, y]) => {
    g = c.createRadialGradient(x, y, 0, x, y, 520);
    g.addColorStop(0, "rgba(255,255,255,.22)"); g.addColorStop(1, "rgba(255,255,255,0)");
    c.fillStyle = g; c.fillRect(0, 0, W, 600);
  });
  // marchio, titolo, punteggio
  c.textAlign = "left"; c.textBaseline = "alphabetic";
  c.font = `italic 800 46px ${FONT}`;
  const LOGO = 62, wF = c.measureText("FANT").width, wD = c.measureText("ALLTIME").width, x0 = (W - LOGO - 18 - wF - wD) / 2;
  logoCanvas(c, x0, 30, LOGO);
  c.font = `italic 800 46px ${FONT}`; c.textAlign = "left";
  c.fillStyle = "#fff"; c.fillText("FANT", x0 + LOGO + 18, 78);
  c.fillStyle = "#f7c948"; c.fillText("ALLTIME", x0 + LOGO + 18 + wF, 78);
  c.textAlign = "center";
  c.fillStyle = "#fff"; c.font = `italic 800 50px ${FONT}`;
  c.fillText(`ROSA DI ${String(d.utente).toUpperCase()} · ${d.modulo}`, W / 2, 148, W - 120);
  c.save();
  c.shadowColor = "rgba(247,201,72,.5)"; c.shadowBlur = 40;
  g = c.createLinearGradient(0, 165, 0, 285); g.addColorStop(0, "#fff3c4"); g.addColorStop(0.55, "#f7c948"); g.addColorStop(1, "#e3a520");
  c.fillStyle = g; c.font = `italic 800 150px ${FONT}`; c.fillText(d.totale.toFixed(2), W / 2, 280);
  c.restore();
  // campo
  const PX = 70, PY = 310, PW = W - 140, PH = 900;
  c.save();
  rettTondo(c, PX, PY, PW, PH, 36); c.clip();
  for (let i = 0; i < 12; i++) { c.fillStyle = i % 2 ? "#1b7139" : "#208042"; c.fillRect(PX, PY + (PH / 12) * i, PW, PH / 12 + 1); }
  g = c.createRadialGradient(W / 2, PY - 60, 0, W / 2, PY - 60, 620);
  g.addColorStop(0, "rgba(255,255,255,.16)"); g.addColorStop(1, "rgba(255,255,255,0)");
  c.fillStyle = g; c.fillRect(PX, PY, PW, PH);
  c.strokeStyle = "rgba(255,255,255,.35)"; c.lineWidth = 4;
  c.beginPath(); c.moveTo(PX, PY + PH / 2); c.lineTo(PX + PW, PY + PH / 2); c.stroke();
  c.beginPath(); c.arc(W / 2, PY + PH / 2, 105, 0, 2 * Math.PI); c.stroke();
  c.strokeRect(PX + PW * 0.24, PY - 4, PW * 0.52, PH * 0.12); c.strokeRect(PX + PW * 0.24, PY + PH * 0.88 + 4, PW * 0.52, PH * 0.12);
  c.restore();
  c.strokeStyle = "rgba(255,255,255,.14)"; c.lineWidth = 2; rettTondo(c, PX, PY, PW, PH, 36); c.stroke();
  // giocatori: maglia con la FM, nome, ruolo + annata + MV
  const RUOLI = { P: "#f59e0b", D: "#10b981", C: "#38bdf8", A: "#f43f5e" };
  // Top 11: alone rosa dietro la maglia (come sul campo del gioco), disegnato prima di tutti i giocatori
  // così non copre mai nomi e scritte degli altri
  d.slot.filter((s) => s.giocatore && s.giocatore.top11).forEach((s) => {
    const sagoma = new Path2D("M8 2 L15 0 Q20 4 25 0 L32 2 L40 9 L35 15 L32 12 L32 34 L8 34 L8 12 L5 15 L0 9 Z");
    c.save(); c.translate(PX + (PW * s.x) / 100 - 20 * 2.8, PY + (PH * s.y) / 100 - 78); c.scale(2.8, 2.8);
    c.shadowColor = "#ff2e93"; c.fillStyle = "#ff2e93";
    [14, 30, 44].forEach((sfoca) => { c.shadowBlur = sfoca; c.fill(sagoma); });
    c.restore();
  });
  d.slot.forEach((s) => {
    const gi = s.giocatore;
    if (!gi) return;
    // con 5 giocatori sulla stessa linea le scritte sono più strette, per non toccarsi
    const corpoInfo = d.slot.filter((x) => x.ruolo === s.ruolo).length >= 5 ? 21 : 24;
    const cx = PX + (PW * s.x) / 100, top = PY + (PH * s.y) / 100 - 78, k = 2.8;
    c.save(); c.shadowColor = "rgba(0,0,0,.55)"; c.shadowBlur = 14; c.shadowOffsetY = 8;
    magliaCanvas(c, gi.squadra, gi.fantamedia.toFixed(2), cx, top, k);
    c.restore();
    if (gi.capitano) {
      c.fillStyle = "#f7c948"; c.strokeStyle = "#1c1405"; c.lineWidth = 3;
      c.beginPath(); c.arc(cx + 46, top + 8, 17, 0, 2 * Math.PI); c.fill(); c.stroke();
      c.fillStyle = "#1c1405"; c.font = `800 24px ${FONT}`; c.textAlign = "center"; c.fillText("C", cx + 46, top + 17);
    }
    c.font = `700 26px ${FONT}`; c.textAlign = "center";
    let nome = String(gi.nome).toUpperCase();
    while (c.measureText(nome).width > 150 && nome.length > 4) nome = nome.slice(0, -2).replace(/\.+$/, "") + "…";
    const wn = c.measureText(nome).width + 20, yn = top + 34 * k + 4;
    c.fillStyle = gi.top11 ? "#070b16" : "rgba(7,11,22,.88)"; rettTondo(c, cx - wn / 2, yn, wn, 32, 8); c.fill();
    c.fillStyle = "#fff"; c.fillText(nome, cx, yn + 25);
    const info = `${gi.stagione.slice(2)} · MV ${gi.media_voto.toFixed(2)}`;
    c.font = `600 ${corpoInfo}px ${FONT}`;
    const wi = c.measureText(info).width, xi = cx - (wi + 28) / 2, yi = yn + 38;
    c.fillStyle = RUOLI[s.ruolo]; rettTondo(c, xi, yi, 22, 22, 5); c.fill();
    c.fillStyle = "#fff"; c.font = `800 19px ${FONT}`; c.fillText(s.ruolo, xi + 11, yi + 18);
    c.font = `600 ${corpoInfo}px ${FONT}`; c.textAlign = "left";
    c.save(); c.shadowColor = "#000"; c.shadowBlur = 5; c.fillText(info, xi + 28, yi + 18); c.restore();
  });
  // dettaglio e firma
  c.textAlign = "center"; c.fillStyle = "#a9b6cc"; c.font = `500 27px ${CORPO}`;
  c.fillText(d.dettaglio, W / 2, PY + PH + 46, W - 120);
  c.textAlign = "left"; c.fillStyle = "#fff"; c.font = `italic 800 46px ${FONT}`; c.fillText("sportfantasy.it", 70, H - 36);
  c.textAlign = "right"; c.fillStyle = "#f7c948"; c.font = `600 28px ${CORPO}`; c.fillText("Riesci a fare di meglio?", W - 70, H - 40);
  return cv;
}
// Apre l'anteprima dell'immagine con i pulsanti Condividi (dove il telefono lo permette) e Salva
async function condividiRosa(d) {
  let cv;
  try { cv = await immagineRosa(d); } catch (e) { return mostraErrore("Immagine non riuscita, riprova"); }
  const blob = await new Promise((ok) => cv.toBlob(ok, "image/png"));
  if (!blob) return mostraErrore("Immagine non riuscita, riprova");
  const file = new File([blob], `fantalltime-${d.totale.toFixed(2)}.png`, { type: "image/png" });
  const url = URL.createObjectURL(blob);
  const puoCondividere = !!(navigator.canShare && navigator.canShare({ files: [file] }));
  const velo = document.createElement("div");
  velo.className = "condividi";
  velo.innerHTML = `<img src="${url}" alt="La tua rosa">
    ${puoCondividere ? `<button class="main" type="button" data-azione="condividi">📤 Condividi</button>` : ""}
    <a class="${puoCondividere ? "link" : "main"}" href="${url}" download="${file.name}">⬇️ Salva immagine</a>
    <button class="link" type="button" data-azione="chiudi">Chiudi</button>`;
  velo.onclick = async (e) => {
    const azione = e.target.dataset.azione;
    if (azione === "chiudi" || e.target === velo) { velo.remove(); URL.revokeObjectURL(url); }
    if (azione === "condividi") {
      try {
        await navigator.share({ files: [file], text: `Ho fatto ${d.totale.toFixed(2)} su FantAllTime! Riesci a fare di meglio? https://www.sportfantasy.it` });
      } catch (err) {} // condivisione annullata: resta aperta l'anteprima
    }
  };
  document.body.appendChild(velo);
}

// Use case 13: rosa di un punteggio della classifica
let rosaAperta = null;
function renderRosa() {
  const r = rosaAperta;
  $("rosaTitolo").innerHTML = `Rosa di <span>${esc(r.utente)}</span> · ${r.modulo} · <span>${r.totale.toFixed(2)}</span>`;
  disegnaCampo($("rosaPitch"), r.slot);
  $("rosaDettaglio").textContent = dettaglioPunti(r.modulo, r.fantamedie, r.difesa_a_4_o_5 ? r.bonus_difesa : null,
    r.bonus_fisso, r.bonus_capitano);
}
// "Fantamedie 78.10 + modificatore +3 + difesa a 5 +2 + capitano +1" (modificatore null = difesa a 3)
function dettaglioPunti(modulo, fantamedie, modificatore, fisso, capitano) {
  return [`Fantamedie ${fantamedie.toFixed(2)}`, modificatore !== null ? `modificatore +${modificatore}` : "",
    fisso ? `difesa a ${modulo[0]} +${fisso}` : "", capitano ? `capitano +${capitano}` : ""].filter(Boolean).join(" + ");
}
async function apriRosa(id) {
  try {
    const json = await (await fetch("api.php?azione=rosa&id=" + encodeURIComponent(id))).json();
    if (json.errore) return mostraErrore(json.errore);
    rosaAperta = json.rosa;
    render();
    window.scrollTo({ top: 0 });
  } catch (e) {
    mostraErrore("Connessione non riuscita, riprova");
  }
}
$("top").onclick = $("perModuloFine").onclick = (e) => { const b = e.target.closest(".vedi"); if (b) apriRosa(b.dataset.id); };
$("tornaClassifica").onclick = () => { rosaAperta = null; render(); };
$("condividiRosaBtn").onclick = () => condividiRosa({ utente: rosaAperta.utente, modulo: rosaAperta.modulo, totale: rosaAperta.totale,
  slot: rosaAperta.slot, dettaglio: $("rosaDettaglio").textContent });
$("condividiBtn").onclick = () => condividiRosa({ utente: stato.utente, modulo: stato.modulo, totale: stato.classifica.mia.totale,
  slot: stato.slot, dettaglio: $("breakdown").textContent });

// Giudizio della squadra in "gol": 5 posti sempre visibili (segnati pieni, gli altri vuoti)
let festaFatta = false; // la festa della super squadra parte una sola volta per partita
function renderGol(punti) {
  const gol = golDi(punti);
  $("golPalloni").innerHTML = SOGLIE_GOL.map((_, i) => (i < gol ? "<span>⚽</span>" : `<span class="vuoto"></span>`)).join("");
  $("golEtichetta").textContent = ETICHETTE_GOL[gol];
  $("golEtichetta").className = "gol-label" + (gol >= 4 ? " super" : "");
  $("golManca").textContent = gol < SOGLIE_GOL.length
    ? `Ti sono mancati ${(SOGLIE_GOL[gol] - punti).toFixed(2)} punti per il ${gol + 1}° gol` : "";
  if (!festaFatta) {
    if (gol >= 5) { leggenda(punti); Suono.leggenda(); }
    else if (gol >= 4) { coriandoli(); Suono.superSquadra(); }
    else Suono.gol(gol);
  }
  festaFatta = true;
}

// Cinematica per il 90+: lampo, terremoto, tre esplosioni, corona e scritta d'oro. Si chiude toccando o dopo 9 secondi.
function leggenda(punti) {
  const app = document.querySelector(".app");
  app.classList.add("trema");
  setTimeout(() => app.classList.remove("trema"), 1900);
  const velo = document.createElement("div");
  velo.className = "leggenda";
  velo.innerHTML = `<div class="corona">👑</div><h1>SQUADRA<br>LEGGENDARIA</h1>
    <p>${punti.toFixed(2)} punti: hai scritto la storia di ${esc(document.title)}!</p><small>tocca per continuare</small>`;
  document.body.appendChild(velo);
  const simboli = ["⚽", "⭐", "👑", "🏆", "✨", "🔥", "💥"];
  const esplosione = () => {
    for (let i = 0; i < 45; i++) {
      const s = document.createElement("div");
      const angolo = Math.random() * 2 * Math.PI, dist = 160 + Math.random() * 380;
      s.className = "scheggia";
      s.textContent = simboli[i % simboli.length];
      s.style.setProperty("--dx", `calc(-50% + ${Math.cos(angolo) * dist}px)`);
      s.style.setProperty("--dy", `calc(-50% + ${Math.sin(angolo) * dist}px)`);
      s.style.setProperty("--r", `${Math.random() * 720 - 360}deg`);
      document.body.appendChild(s);
      setTimeout(() => s.remove(), 1800);
    }
  };
  [0, 700, 1400].forEach((t) => setTimeout(esplosione, t));
  setTimeout(coriandoli, 1000);
  const chiudi = () => velo.remove();
  velo.onclick = chiudi;
  setTimeout(chiudi, 9000);
}

// Pioggia di coriandoli per ~2,5 secondi
function coriandoli() {
  const colori = ["#ffd166", "#e76f51", "#2a9d8f", "#8ecae6", "#f4a261", "#ffffff"];
  for (let i = 0; i < 90; i++) {
    const c = document.createElement("div");
    c.className = "coriandolo";
    c.style.left = Math.random() * 100 + "vw";
    c.style.background = colori[i % colori.length];
    c.style.animationDuration = 1.6 + Math.random() * 1.2 + "s";
    c.style.animationDelay = Math.random() * 0.6 + "s";
    document.body.appendChild(c);
    setTimeout(() => c.remove(), 3500);
  }
}

// Righe della top 10 (usate a fine partita e nella classifica consultabile dai moduli)
// questa = true a fine partita, solo se la partita appena giocata è il nuovo record dell'utente: la sua riga viene cerchiata.
// Altrimenti nessuna riga è evidenziata (la squadra appena fatta si vede col pulsante "Vedi rosa").
const righeClassifica = (top, questa = false) => top.map((r) => `<li class="${questa && r.mia ? "questa" : ""}">
    <span class="pos">${r.posizione}°</span><span class="chi">${esc(r.nome)}${vinteHtml(r.vinte, r.giornate)}<span class="mod">${r.modulo}</span></span>
    <span class="pt"><span class="golmini">${golDi(r.totale)}⚽</span>${r.totale.toFixed(2)}</span>
    ${r.con_rosa ? `<button class="vedi" type="button" data-id="${r.id}">Rosa</button>` : `<span class="vedi"></span>`}</li>`).join("");

// ===== Gara del giorno e della settimana
// stato.gara arriva completa (classifiche comprese) sotto i moduli e a fine partita; durante la partita dice solo se conta.
// garaFine = istante in cui finisce la settimana (o in cui parte la gara, se non è ancora iniziata)
let garaFine = 0;
function notaGara(g) { if (g && g.secondi !== undefined) garaFine = Date.now() + g.secondi * 1000; }
const pallini = (fatti, tot) => `<span class="pallini">${Array.from({ length: tot }, (_, i) => `<i class="${i < fatti ? "" : "no"}"></i>`).join("")}</span>`;
// badge accanto al nome: viola = settimane vinte, azzurro = giornate vinte (solo per chi ne ha già vinte, sempre col numero)
const vinteHtml = (n, giornate) => (n ? `<span class="vinte" title="Settimane vinte">🏆 ${n}</span>` : "")
  + (giornate ? `<span class="vinte giornate" title="Giornate vinte">🥇 ${giornate}</span>` : "");
// "2026-10-08" → "giovedì 8 ottobre"
const giornoGara = (iso) => { const [a, m, g] = iso.split("-").map(Number);
  return new Date(a, m - 1, g).toLocaleDateString("it-IT", { weekday: "long", day: "numeric", month: "long" }); };
const traQuanto = (s) => (s >= 172800 ? `${Math.floor(s / 86400)} giorni` : s >= 86400 ? "1 giorno" : s >= 7200 ? `${Math.floor(s / 3600)} ore`
  : s >= 3600 ? "1 ora" : s >= 120 ? `${Math.floor(s / 60)} minuti` : "pochissimo");
const timerHtml = (titolo) => `<div class="timer"><small>⏱ ${titolo}</small><div class="cifre"></div></div>`;
// aggiorna ogni secondo i conti alla rovescia in pagina (riquadri .timer e scritte .tra)
function aggiornaTimer() {
  const s = Math.max(0, Math.floor((garaFine - Date.now()) / 1000)), due = (n) => String(n).padStart(2, "0");
  const g = Math.floor(s / 86400), h = Math.floor((s % 86400) / 3600), m = Math.floor((s % 3600) / 60);
  const celle = g > 0 ? [[g, g === 1 ? "GIORNO" : "GIORNI"], [due(h), "ORE"], [due(m), "MINUTI"]]
    : [[due(h), "ORE"], [due(m), "MINUTI"], [due(s % 60), "SECONDI"]];
  const html = celle.map(([n, e]) => `<div><b>${n}</b><span>${e}</span></div>`).join("");
  document.querySelectorAll(".timer .cifre").forEach((el) => { if (el.innerHTML !== html) el.innerHTML = html; });
  document.querySelectorAll(".tra").forEach((el) => (el.textContent = traQuanto(s)));
}
setInterval(aggiornaTimer, 1000);

// Riquadro sotto i moduli: tentativi di oggi, posizione di oggi e della settimana. Toccandolo si aprono le classifiche su "Di oggi"
function renderGaraBox() {
  const g = stato.gara, box = $("garaBox");
  box.hidden = !g || g.secondi === undefined;
  if (box.hidden) return;
  const N = g.tentativi, mo = g.mia_oggi, ms = g.mia_settimana;
  box.innerHTML = (!g.iniziata
    ? `<div><div class="tit">🏁 Arriva la gara</div>
        <div class="riga">Parte ${giornoGara(g.giorno)}, tra <b class="tra"></b>. Ogni giorno ${N} partite per prendere punti: chi ne ha di più vince la settimana</div></div>`
    : `<div><div class="tit">🏁 Gara di oggi ${pallini(g.fatti, N)}</div>
        <div class="riga">${g.fatti < N ? `Tentativo <b>${g.fatti + 1} di ${N}</b>` : "Tentativi di oggi finiti"} · ${mo
          ? `oggi sei <b>${mo.posizione}°</b> (${mo.punti ? `+${mo.punti} punti` : "fuori dai punti"})` : "oggi non hai ancora un punteggio"}<br>
        Settimana: ${ms ? `${ms.posizione}° con ${ms.punti} punti` : "ancora 0 punti"} · finisce tra <span class="tra"></span></div></div>`)
    + `<span class="freccia">›</span>`;
  aggiornaTimer();
}

// Pannello "Di oggi": i primi 10 del giorno con i punti che prendono e, sotto, la classifica a punti della settimana.
// fine = true a fine partita: lì il timer sta sotto e le regole non servono (c'è già il riquadro con l'esito)
function pannelloOggi(g, fine) {
  if (!g || g.secondi === undefined) return "";
  const N = g.tentativi, P = g.punti.length;
  const regole = `<div class="regole3"><div><b>${N} partite</b>Contano le tue prime ${N} di oggi</div>
      <div><b>Top ${P}</b>I primi ${P} del giorno prendono punti</div><div><b>Domenica</b>Chi ha più punti vince la settimana</div></div>
    <div class="scala">${g.punti.map((p, i) => `${i + 1}° <b>${p}</b>`).join(" · ")}</div>`;
  if (!g.iniziata) return timerHtml(`Si parte ${giornoGara(g.giorno)} tra`) + regole;
  const oggi = g.oggi.length ? g.oggi.map((r) => `<li class="${fine && g.questa && r.mia ? "questa" : ""}"${r.con_rosa ? ` data-id="${r.id}"` : ""}>
      <span class="pos">${r.posizione}°</span><span class="chi">${esc(r.nome)}${vinteHtml(r.vinte, r.giornate)}<small>${r.modulo}</small></span>
      <span class="pt">${r.totale.toFixed(2)}</span><span class="gp${r.punti ? "" : " zero"}">+${r.punti}</span></li>`).join("")
    : `<li>Oggi nessuno ha ancora finito una partita: il 1° posto è libero!</li>`;
  const mo = g.mia_oggi, ms = g.mia_settimana;
  const mioOggi = mo ? `Oggi sei ${mo.posizione}° con ${mo.totale.toFixed(2)} → ${mo.punti ? `+${mo.punti} punti` : "fuori dai punti"}`
    : "Oggi non hai ancora un punteggio";
  const tentativi = g.fatti < N ? `Partite di oggi: ${g.fatti} su ${N}` : `Hai finito le ${N} partite di oggi: tornano a mezzanotte`;
  const sett = g.settimana.length ? g.settimana.map((r) => `<li><span class="pos">${r.posizione}°</span>
      <span class="chi">${esc(r.nome)}${vinteHtml(r.vinte, r.giornate)}${r.oggi ? `<small class="su">oggi +${r.oggi}</small>` : ""}</span>
      <span class="tot">${r.punti}<small>punti</small></span></li>`).join("")
    : `<li>Questa settimana nessuno ha ancora preso punti</li>`;
  const mioSett = !ms ? "Questa settimana non hai ancora punti"
    : ms.posizione === 1 ? `Sei 1° con ${ms.punti} punti: per ora la settimana è tua!`
    : ms.al_primo === 0 ? `Sei ${ms.posizione}° con ${ms.punti} punti, gli stessi del 1°`
    : `Sei ${ms.posizione}° con ${ms.punti} punti · al 1° posto ne mancano ${ms.al_primo}`;
  const timer = timerHtml("La settimana finisce tra");
  return (g.scorsa ? `<div class="scorsa">🏆 Settimana scorsa ha vinto <b>${esc(g.scorsa.nome)}</b> con ${g.scorsa.punti} punti</div>` : "")
    + (fine ? "" : timer + regole + `<h3 class="sez">🏁 Oggi · ${giornoGara(g.giorno)}</h3>`)
    + (g.oggi.some((r) => r.con_rosa) ? `<p class="tocca-riga">👆 Tocca una riga per vedere la rosa</p>` : "")
    + `<p class="legenda-badge"><span class="vinte">🏆 N</span> settimane vinte · <span class="vinte giornate">🥇 N</span> giornate vinte</p>`
    + `<ol class="rank">${oggi}</ol>`
    + (fine ? "" : `<div class="me">${mioOggi}</div><div class="me altro">${tentativi} ${pallini(g.fatti, N)}</div>`)
    + `<h3 class="sez">📅 Classifica della settimana</h3>` + (fine ? timer : "")
    + `<ol class="rank">${sett}</ol><div class="me">${mioSett}</div>`;
}

// Linguette "Di oggi" / "Di sempre": accendono quella attiva e mostrano il suo pannello (senza gara resta solo "Di sempre")
let schedaClassifica = "sempre"; // nella schermata Classifiche
let schedaFine = null;           // a fine partita: decisa quando la partita finisce (di oggi se contava per la gara)
function mostraSchede(idSchede, idOggi, idSempre, g, attiva) {
  const conGara = !!g && g.secondi !== undefined;
  if (!conGara) attiva = "sempre";
  $(idSchede).hidden = !conGara;
  $(idSchede).querySelectorAll("button").forEach((b) => b.classList.toggle("on", b.dataset.scheda === attiva));
  $(idOggi).hidden = attiva !== "oggi";
  $(idSempre).hidden = attiva !== "sempre";
  aggiornaTimer();
}

// A fine partita: com'è andata nella gara di oggi (oppure perché la partita non contava)
function renderEsitoGara() {
  const g = stato.gara, box = $("garaEsito");
  box.hidden = !g || !g.iniziata || g.oggi === undefined;
  if (box.hidden) return;
  const N = g.tentativi, mo = g.mia_oggi, restano = N - g.fatti;
  if (g.tentativo && mo) {
    box.className = "esito";
    box.innerHTML = `<small>🏁 Gara di oggi · tentativo ${g.tentativo} di ${N} ${pallini(g.fatti, N)}</small>
      <b>Oggi sei ${mo.posizione}° <span>→ ${mo.punti ? `+${mo.punti} punti` : "fuori dai punti"}</span></b>
      <em>${g.questa ? "" : `Il tuo migliore di oggi resta ${mo.totale.toFixed(2)} · `}${restano > 1 ? `Ti restano ${restano} partite per migliorare`
        : restano === 1 ? "Ti resta 1 partita per migliorare" : "Tentativi di oggi finiti: tornano a mezzanotte"}</em>`;
  } else {
    box.className = "esito spenta";
    box.innerHTML = g.di_ieri
      ? `<small>🏁 Gara</small><b>Valeva per la gara di ieri</b><em>La partita era iniziata prima di mezzanotte</em>`
      : `<small>🏁 Gara di oggi · tentativi finiti</small><b>Questa non contava per la gara</b>
         <em>Valeva per il record di sempre. I tentativi tornano a mezzanotte</em>`;
  }
}

// ===== Sfida a un amico (uno contro uno: PARTITE_SFIDA partite a testa, dal 14 ottobre 2026 una sola)
// stato.sfida arriva completa (sfida aperta, inviti, avvisi, storia) sotto i moduli e a fine partita; durante la partita
// dice solo se la partita vale per una sfida ('partita'). Se manca (null) le sfide non si mostrano.
let sfideAperta = false;            // la pagina delle sfide è aperta
let sfidaLink = new URLSearchParams(location.search).get("sfida"); // codice arrivato con il link, ancora da gestire
let sfidaInfo = null;               // cosa c'è dietro quel codice, per chi deve ancora scegliere il nome utente
let confermaLascia = false;         // nella pagina delle sfide: si sta chiedendo conferma per eliminare o abbandonare
const invitiRimandati = new Set();  // rivincite a cui si è già risposto (o "Decido dopo") in questa visita
const ORDINALI = ["prima", "seconda", "terza", "quarta", "quinta"];
// Testi della sfida secondo quante partite vale: con una sola niente "vale la migliore" né "1 di 1"
const aTesta = (n) => (n === 1 ? "Una partita a testa" : `${n} partite a testa, vale la migliore`);
const valeProssime = (n) => (n === 1 ? "vale la tua prossima partita" : `valgono le tue prossime ${n} partite`);
const haiFinito = (n) => (n === 1 ? "Hai giocato la tua partita" : `Hai finito le tue ${n} partite`);
const ptSfida = (x) => (x === null || x === undefined ? "–" : x.toFixed(2));
const sfidaCompleta = () => !!stato && !!stato.sfida && stato.sfida.storia !== undefined;
const sfidaInCorso = (v) => v.stato === "attesa" || v.stato === "corso";

// Riquadro sopra la pagina (inviti e risultati delle sfide): azioni = { nome: funzione } per i tasti con data-az
function chiudiVelo() { document.querySelectorAll(".velo").forEach((v) => v.remove()); }
function apriVelo(html, azioni) {
  chiudiVelo();
  const v = document.createElement("div");
  v.className = "velo";
  v.innerHTML = `<div class="card sfidacard">${html}</div>`;
  v.onclick = (e) => { const b = e.target.closest("[data-az]"); if (b && azioni[b.dataset.az]) azioni[b.dataset.az](); };
  document.body.appendChild(v);
}
// Avviso verde che sparisce da solo (stesso posto degli errori)
function mostraNota(msg) {
  document.querySelectorAll(".toast-errore").forEach((t) => t.remove());
  const t = document.createElement("div");
  t.className = "toast-errore nota";
  t.textContent = msg;
  t.style.top = (ultimoTocco ? Math.min(Math.max(ultimoTocco.y - 80, 12), window.innerHeight - 100) : 12) + "px";
  document.body.appendChild(t);
  setTimeout(() => t.remove(), 5000);
}
async function copiaTesto(testo, fatto) {
  try {
    await navigator.clipboard.writeText(testo);
  } catch (e) { // telefoni vecchi o pagina non sicura: copia con una casella nascosta
    const c = document.createElement("textarea");
    c.value = testo; c.style.cssText = "position:fixed;opacity:0";
    document.body.appendChild(c); c.select();
    try { document.execCommand("copy"); } catch (e2) { fatto = testo; }
    c.remove();
  }
  mostraNota(fatto);
}
// "3 a 1 contro Sara": il conto delle sfide finite con quell'amico
const contoSfide = (r, con) => (r && con && r.vinte + r.perse + r.pari > 0
  ? `<div class="conto"><b>${r.vinte} a ${r.perse}</b> contro ${esc(con)}${r.pari ? ` · ${r.pari} pari` : ""}</div>` : "");
const quandoSfida = (ts) => { const g = Math.floor((new Date().setHours(0, 0, 0, 0) - new Date(ts * 1000).setHours(0, 0, 0, 0)) / 86400000);
  return g <= 0 ? "oggi" : g === 1 ? "ieri" : `${g} giorni fa`; };
// I due punteggi a confronto. v = sfida vista da me: io, lui (null se nessuno ha ancora accettato), con = nome dell'altro
function duelloHtml(v) {
  const N = v.partite, aperta = sfidaInCorso(v);
  const quante = (d) => (N === 1 ? "partita giocata" : `${Math.min(d.iniziate, N)} partit${d.iniziate === 1 ? "a" : "e"} su ${N}`);
  const mio = !aperta ? "" : v.io.iniziate === 0 ? "non hai ancora giocato" : quante(v.io);
  const suo = !aperta ? "" : !v.lui ? (v.con ? "non ha ancora accettato" : "aspetta un amico") : v.lui.iniziate === 0 ? "non ha ancora giocato" : quante(v.lui);
  return `<div class="duello"><div class="io"><small>Tu</small><b>${ptSfida(v.io.migliore)}</b><em>${mio}</em></div><div class="vs">VS</div>
    <div><small>${v.con ? esc(v.con) : "Amico"}</small><b>${ptSfida(v.lui ? v.lui.migliore : null)}</b><em>${suo}</em></div></div>`;
}
// Com'è finita una sfida chiusa: [classe, titolo, riga sotto]
function esitoSfida(v) {
  const con = v.con ? esc(v.con) : "", tempo = "Tempo scaduto: valeva il punteggio migliore fatto fin lì";
  if (v.esito === "vinta") return ["vinta", `🏆 Hai vinto la sfida con ${con}!`, v.fine === "abbandono" ? `${con} ha lasciato la sfida` : v.fine === "scadenza" ? tempo : ""];
  if (v.esito === "persa") return ["persa", `😤 Hai perso la sfida con ${con}`, v.fine === "abbandono" ? `L'hai lasciata quando ${con} aveva già un punteggio` : v.fine === "scadenza" ? tempo : ""];
  if (v.esito === "pari") return ["pari", `🤝 Pari con ${con}!`, "Stesso punteggio: nessun vincitore"];
  const chi = v.attore && !v.attore_io ? esc(v.attore) : "";
  return ["annullata", "Sfida annullata", v.fine === "rifiutata" ? `${chi || "Il tuo amico"} ha rifiutato la sfida`
    : v.fine === "eliminata" ? (chi ? `${chi} ha lasciato la sfida prima che ci fosse un punteggio` : "L'hai eliminata tu")
    : v.fine === "vuota" ? "Nessuno dei due ha finito una partita"
    : con ? `La sfida con ${con} è scaduta senza punteggi` : "È scaduta: nessuno l'ha accettata in tempo"];
}

// Tasto sotto i moduli: apre la pagina delle sfide; se ne ho una aperta dice a che punto è
function renderSfidaBtn() {
  const b = $("sfidaBtn");
  b.hidden = !sfidaCompleta();
  if (b.hidden) return;
  const a = stato.sfida.aperta;
  b.innerHTML = !a ? `⚔️ Sfida un amico<span class="nuovo">NUOVO</span>`
    : !a.lui ? `⚔️ Sfida creata<small>${a.con ? `Rivincita proposta a ${esc(a.con)}` : `Manda il codice ${esc(a.codice)} a un amico`}</small>`
    : `⚔️ Sfida con ${esc(a.con)}<small>Tu ${ptSfida(a.io.migliore)} · ${esc(a.con)} ${ptSfida(a.lui.migliore)}</small>`;
}
$("sfidaBtn").onclick = () => { sfideAperta = true; confermaLascia = false; render(); window.scrollTo({ top: 0 }); };

// Sotto i moduli, appena si apre il gioco: prima le sfide chiuse di cui non ho ancora letto l'esito, poi le rivincite proposte
function avvisiSfida() {
  if (!sfidaCompleta() || sfideAperta || document.querySelector(".velo")) return;
  const s = stato.sfida;
  if (s.avvisi.length) return veloEsito(s.avvisi[0]);
  const inv = s.inviti.find((v) => !invitiRimandati.has(v.codice));
  if (inv) veloInvito({ codice: inv.codice, da: inv.con, da_battere: inv.lui.migliore, partite: inv.partite, rivincita: true, record: inv.record });
}
function veloEsito(v) {
  const [classe, titolo, sotto] = esitoSfida(v);
  apriVelo(`<div class="risultato ${classe}">${titolo}</div>${sotto ? `<p class="sottorisultato">${sotto}</p>` : ""}
    ${v.esito ? duelloHtml(v) + contoSfide(v.record, v.con) : ""}
    ${v.lui && v.con ? `<button class="sec" type="button" data-az="rivincita">⚔️ Rivincita</button>` : ""}
    <button class="main" type="button" data-az="ok">OK</button>`, {
    ok: async () => { chiudiVelo(); await api("sfida_visto", { id: v.id }); },
    rivincita: async () => { chiudiVelo(); await api("sfida_visto", { id: v.id }); await rivincita(v); },
  });
}
// i = { codice, da, da_battere, partite, rivincita, record }
function veloInvito(i) {
  apriVelo(`<h2>⚔️ <span>${esc(i.da)}</span> ${i.rivincita ? "vuole la rivincita!" : "ti sfida!"}</h2>
    <p>${aTesta(i.partite)}: ${valeProssime(i.partite)}.
      ${i.da_battere !== null ? `Da battere: <b class="oro">${i.da_battere.toFixed(2)}</b>` : `${esc(i.da)} non ha ancora giocato.`}</p>
    ${contoSfide(i.record, i.da)}
    <button class="main" type="button" data-az="si">Accetta la sfida</button>
    <button class="link" type="button" data-az="no">Rifiuta</button>
    ${i.rivincita ? `<button class="link" type="button" data-az="dopo">Decido dopo</button>` : ""}`, {
    si: async () => {
      chiudiVelo(); invitiRimandati.add(i.codice);
      await api("sfida_accetta", { codice: i.codice });
      const a = sfidaCompleta() && stato.sfida.aperta;
      if (a && a.stato === "corso" && a.codice === i.codice) mostraNota(`Sei in sfida con ${i.da}: ${valeProssime(i.partite)}`);
    },
    no: async () => { chiudiVelo(); invitiRimandati.add(i.codice); await api("sfida_rifiuta", { codice: i.codice }); },
    dopo: () => { invitiRimandati.add(i.codice); chiudiVelo(); },
  });
}
function veloNota(titolo, testo, conSfide = true) {
  apriVelo(`<h2>⚔️ ${titolo}</h2><p>${testo}</p>
    ${conSfide ? `<button class="main" type="button" data-az="sfide">⚔️ Vai alle sfide</button><button class="link" type="button" data-az="chiudi">Chiudi</button>`
      : `<button class="main" type="button" data-az="chiudi">OK</button>`}`, {
    sfide: () => { chiudiVelo(); sfideAperta = true; confermaLascia = false; render(); window.scrollTo({ top: 0 }); },
    chiudi: chiudiVelo,
  });
}
async function rivincita(v) {
  await api("sfida_rivincita", { id: v.id });
  const a = sfidaCompleta() && stato.sfida.aperta;
  if (a && a.id !== v.id && a.stato === "corso") mostraNota(`Rivincita con ${a.con}: si parte!`);
  else if (a && a.id !== v.id) mostraNota(`Rivincita proposta a ${a.con}: la trova quando riapre il gioco`);
}

// Il link da mandare all'amico: apre il gioco già dentro la sfida
function linkSfida(codice) { return location.href.split(/[?#]/)[0] + "?sfida=" + encodeURIComponent(codice); }
function togliLinkSfida() {
  sfidaLink = null;
  try { history.replaceState(null, "", location.href.split(/[?#]/)[0]); } catch (e) {}
}
async function mandaSfida(a) {
  const testo = `Ti sfido a ${document.title}! ${a.partite === 1 ? "Una partita a testa" : `${a.partite} partite a testa`}, vince il punteggio più alto. Accetta qui:`;
  if (navigator.share) {
    try { await navigator.share({ text: testo, url: linkSfida(a.codice) }); return; }
    catch (e) { if (e && e.name === "AbortError") return; } // condivisione annullata
  }
  copiaTesto(testo + " " + linkSfida(a.codice), "Link copiato: incollalo nella chat del tuo amico");
}
// Apre una sfida da un link o da un codice scritto a mano: chiede al server cosa c'è dietro e mostra l'invito giusto
async function guardaSfida(codice, scritto = false) {
  let i = null;
  try { i = (await (await fetch("api.php?azione=sfida_info&codice=" + encodeURIComponent(codice))).json()).sfida_info || null; }
  catch (e) { return mostraErrore("Connessione non riuscita, riprova"); }
  if (!stato.utente) { sfidaInfo = i || { trovata: false }; return render(); } // l'invito si legge sopra il benvenuto
  if (!scritto) togliLinkSfida();
  if (!i || !i.trovata) {
    return scritto ? mostraErrore("Nessuna sfida con questo codice: controlla di averlo scritto giusto")
      : veloNota("Sfida non trovata", "Questo link non è più valido. Lanciane una tu!");
  }
  if (i.mia) { chiudiVelo(); sfideAperta = true; confermaLascia = false; return render(); }
  if (i.per_altro) return veloNota("Sfida per un altro", "Questa sfida è una rivincita proposta a un altro giocatore. Lanciane una tu!");
  if (i.stato === "corso" || i.stato === "finita") return veloNota("Sfida già accettata", `La sfida di ${esc(i.da)} l'ha già accettata un altro. Lanciane una tu!`);
  if (i.stato !== "attesa") return veloNota("Sfida annullata", `${esc(i.da)} l'ha eliminata, oppure è scaduta. Lanciane una tu!`);
  if (i.occupato !== null) {
    return veloNota(`<span>${esc(i.da)}</span> ti sfida!`, `Ma hai già una sfida aperta${i.occupato ? ` con ${esc(i.occupato)}` : ""}: se ne fa una alla volta.
      Finiscila o eliminala, poi riapri il link oppure scrivi il codice <b class="oro">${esc(i.codice)}</b>.`);
  }
  veloInvito({ codice: i.codice, da: i.da, da_battere: i.da_battere, partite: i.partite, rivincita: false, record: null });
}
// Chi arriva da un link e non ha ancora un nome utente: l'invito sta sopra il benvenuto
function renderInvitoNuovo() {
  const box = $("sfidaInvito"), i = sfidaInfo;
  box.hidden = !i;
  if (!i) return;
  box.innerHTML = i.trovata && i.stato === "attesa" && !i.per_altro
    ? `<h2>⚔️ <span>${esc(i.da)}</span> ti sfida!</h2>
       <p>${aTesta(i.partite)}.${i.da_battere !== null ? ` Da battere: <b class="oro">${i.da_battere.toFixed(2)}</b>` : ""}<br>Scegli un nome qui sotto e parti.</p>`
    : `<h2>⚔️ Sfida <span>annullata</span></h2><p>Questa sfida non è più valida. Scegli un nome qui sotto, poi lanciane una tu!</p>`;
}

// Pagina delle sfide: la sfida aperta (oppure "crea una sfida" e la casella del codice) e le sfide finite
function renderSfide() {
  if (!sfidaCompleta()) { sfideAperta = false; return render(); }
  const s = stato.sfida, a = s.aperta, N = s.partite;
  let corpo;
  if (!a) {
    corpo = `<p>${aTesta(N)}. Vince chi fa il punteggio più alto.</p>
      <button class="main" type="button" data-az="crea">Crea una sfida</button>
      <div class="oppure">TI HANNO DATO UN CODICE?</div>
      <div class="campo"><input id="codiceSfida" maxlength="30" placeholder="Scrivi il codice sfida" autocomplete="off" autocapitalize="characters">
        <button class="main" type="button" data-az="entra">Entra</button></div>`;
  } else {
    const mie = Math.min(a.io.iniziate, N), fino = a.secondi > 86400 ? "domani sera" : "stasera a mezzanotte";
    const gioca = mie < N ? `<button class="sec" type="button" data-az="gioca">▶ ${N === 1 ? "Gioca la tua partita" : `Gioca la ${ORDINALI[mie]} partita${mie ? ` (${mie + 1} di ${N})` : ""}`}</button>`
      : `<p class="fatto">${haiFinito(N)}${a.lui ? `: ora tocca a ${esc(a.con)}` : ""}.</p>`;
    const sconfitta = a.stato === "corso" && a.lui && a.lui.migliore !== null;
    corpo = (!a.lui
      ? `<p>${a.rivincita ? `Rivincita proposta a <b>${esc(a.con)}</b>: la trova quando riapre il gioco. Se vuoi, avvisalo tu con il link.`
          : `Mandala al tuo amico, poi gioca ${N === 1 ? "la tua partita" : `le tue ${N} partite`}. Puoi anche giocare prima e mandarla dopo.`}</p>
         <button class="main" type="button" data-az="manda">🔗 Manda il link</button>
         <div class="oppure">OPPURE DAGLI IL CODICE</div>
         <button class="codice" type="button" data-az="copia"><small>Codice sfida</small><b>${esc(a.codice)}</b><em>Tocca per copiarlo · vale fino a ${fino}</em></button>`
      : `<p>${aTesta(N)}: ${valeProssime(N)}. Si chiude appena il risultato è certo, al più tardi ${fino}.</p>`)
      + duelloHtml(a) + contoSfide(a.record, a.con) + gioca
      + (confermaLascia
        ? `<div class="conferma"><p>${sconfitta ? `<b>${esc(a.con)} ha già un punteggio</b>: se lasci adesso conta come una sconfitta.` : "La sfida viene annullata, senza vincitori."}</p>
            <button class="main" type="button" data-az="lasciaSi">Sì, ${a.creatore ? "elimina" : "abbandona"}</button>
            <button class="link" type="button" data-az="lasciaNo">Annulla</button></div>`
        : `<button class="link rosso" type="button" data-az="lascia">${a.creatore ? "🗑 Elimina sfida" : "🏳 Abbandona sfida"}</button>`);
  }
  const inviti = s.inviti.map((v) => `<div>⚔️ ${esc(v.con)} vuole la rivincita<span><button type="button" data-az="invito" data-codice="${esc(v.codice)}">Guarda</button></span></div>`).join("");
  const storia = s.storia.map((v) => `<div>${{ vinta: "✅", persa: "❌", pari: "🤝" }[v.esito]} ${esc(v.con)}
    <em>${quandoSfida(v.chiusa)} · ${{ vinta: "hai vinto", persa: "hai perso", pari: "pari" }[v.esito]}</em>
    <span>${ptSfida(v.io.migliore)} – ${ptSfida(v.lui ? v.lui.migliore : null)}</span></div>`).join("");
  $("sfideView").innerHTML = `<h2>⚔️ Sfida <span>${a && !a.lui ? "creata" : a ? "in corso" : "un amico"}</span></h2>` + corpo
    + (inviti ? `<h3 class="sez">Ti hanno sfidato</h3><div class="lista">${inviti}</div>` : "")
    + `<h3 class="sez">Le tue sfide</h3><div class="lista">${storia || `<div class="vuota">Qui trovi le sfide finite: vinte, perse e pari</div>`}</div>
    <button class="link" type="button" data-az="torna">⬅ Torna ai moduli</button>`;
}
$("sfideView").onclick = async (e) => {
  const b = e.target.closest("[data-az]");
  if (!b) return;
  const az = b.dataset.az, a = sfidaCompleta() ? stato.sfida.aperta : null;
  if (az === "torna" || az === "gioca") { sfideAperta = false; confermaLascia = false; render(); window.scrollTo({ top: 0 }); }
  else if (az === "crea") { await api("sfida_crea"); window.scrollTo({ top: 0 }); }
  else if (az === "entra") {
    const c = $("codiceSfida").value.trim();
    if (!c) return mostraErrore("Scrivi il codice che ti hanno dato");
    await guardaSfida(c, true);
  }
  else if (az === "manda" && a) mandaSfida(a);
  else if (az === "copia" && a) copiaTesto(a.codice, "Codice copiato");
  else if (az === "lascia") { confermaLascia = true; render(); }
  else if (az === "lasciaNo") { confermaLascia = false; render(); }
  else if (az === "lasciaSi") { confermaLascia = false; await api("sfida_lascia"); }
  else if (az === "invito") {
    const v = stato.sfida.inviti.find((x) => x.codice === b.dataset.codice);
    if (v) veloInvito({ codice: v.codice, da: v.con, da_battere: v.lui.migliore, partite: v.partite, rivincita: true, record: v.record });
  }
};

// A fine partita, se la partita valeva per una sfida: i due punteggi e il tasto per la partita dopo, oppure com'è finita
function renderSfidaFine() {
  const box = $("sfidaFine"), q = sfidaCompleta() ? stato.sfida.questa : null;
  box.hidden = !q;
  if (!q) return;
  const N = q.partite, mie = Math.min(q.io.iniziate, N), aperta = stato.sfida.aperta;
  let sotto;
  if (sfidaInCorso(q)) {
    sotto = mie < N ? `<button class="sec" type="button" data-az="prossima">▶ Gioca la ${ORDINALI[mie]} (${mie + 1} di ${N})</button>`
      : `<p class="fatto">${haiFinito(N)}: ${q.lui ? `ora tocca a ${esc(q.con)}` : q.con ? `${esc(q.con)} deve ancora accettare`
          : `manda il codice <b class="oro">${esc(q.codice)}</b> a un amico`}.</p>`;
  } else {
    const [classe, titolo, nota] = esitoSfida(q);
    sotto = `<div class="risultato ${classe}">${titolo}</div>${nota ? `<p class="sottorisultato">${nota}</p>` : ""}` + contoSfide(q.record, q.con)
      + (aperta && aperta.id !== q.id ? `<p class="fatto">⚔️ ${aperta.stato === "corso" ? "Rivincita partita!" : `Rivincita proposta a ${esc(aperta.con)}`}</p>`
        : q.lui && q.con ? `<button class="sec" type="button" data-az="rivincita">⚔️ Rivincita</button>` : "");
  }
  box.innerHTML = `<h2>⚔️ ${q.con ? `Sfida con <span>${esc(q.con)}</span>` : "La tua sfida"}</h2>` + duelloHtml(q) + sotto;
}
$("sfidaFine").onclick = async (e) => {
  const b = e.target.closest("[data-az]");
  if (!b) return;
  if (b.dataset.az === "prossima") $("nuovaBtn").click();
  else if (b.dataset.az === "rivincita") await rivincita(stato.sfida.questa);
};

// Classifiche consultabili in qualsiasi momento dal pulsante "🏆 Classifiche" e dal riquadro della gara sotto i moduli
let classificaAperta = null, classificaGara = null;
function renderClassificaGenerale() {
  const c = classificaAperta;
  $("cgOggi").innerHTML = pannelloOggi(classificaGara, false);
  mostraSchede("schedeClassifica", "cgOggi", "cgSempre", classificaGara, schedaClassifica);
  $("topGenerale").innerHTML = c.top.length ? righeClassifica(c.top) : `<li>Nessuna partita finita: il primo posto è libero!</li>`;
  $("mioRecord").textContent = c.record
    ? `Il tuo record: ${c.record.totale.toFixed(2)} con il ${c.record.modulo} · ${c.record.posizione}° posto`
    : "Non hai ancora finito una partita: la prima può valere la top 10!";
  $("perModulo").innerHTML = righePerModulo(c.per_modulo);
}

// Record di ogni modulo (i moduli mai giocati in fondo, "da conquistare"); appenaBattuto = modulo il cui record
// è stato fatto proprio con la partita appena giocata: quella riga viene cerchiata
function righePerModulo(lista, appenaBattuto = null) {
  const fatti = lista.map((r) => r.modulo);
  return lista.map((r) => `<li class="${r.modulo === appenaBattuto ? "questa" : ""}">
      <span class="modtag">${r.modulo}</span><span>${esc(r.nome)}${vinteHtml(r.vinte, r.giornate)}${r.mio !== null
        ? `<span class="tu">il tuo: ${r.mio.toFixed(2)}</span>` : ""}</span>
      <span class="pt">${r.totale.toFixed(2)}</span>
      ${r.con_rosa ? `<button class="vedi" type="button" data-id="${r.id}">Rosa</button>` : `<span class="vedi"></span>`}</li>`).join("") +
    MODULI_RULLO.filter((m) => !fatti.includes(m)).map((m) =>
      `<li class="vuoto"><span class="modtag">${m}</span>Nessun record: è da conquistare!</li>`).join("");
}
async function apriClassifica(scheda) {
  try {
    const json = await (await fetch("api.php?azione=classifica")).json();
    if (json.errore) return mostraErrore(json.errore);
    classificaAperta = json.classifica_generale;
    classificaGara = json.gara || null;
    notaGara(classificaGara);
    schedaClassifica = scheda;
    render();
    window.scrollTo({ top: 0 });
  } catch (e) {
    mostraErrore("Connessione non riuscita, riprova");
  }
}
$("classificaBtn").onclick = () => apriClassifica("sempre");
$("garaBox").onclick = () => apriClassifica("oggi");
// linguette: si passa da "Di oggi" a "Di sempre" con un tocco
["schedeClassifica", "schedeFine"].forEach((id) => ($(id).onclick = (e) => {
  const b = e.target.closest("button[data-scheda]");
  if (!b) return;
  if (id === "schedeFine") schedaFine = b.dataset.scheda; else schedaClassifica = b.dataset.scheda;
  Suono.tic();
  render();
}));
// nella classifica di oggi la rosa si apre toccando la riga
["cgOggi", "fineOggi"].forEach((id) => ($(id).onclick = (e) => { const li = e.target.closest("li[data-id]"); if (li) apriRosa(li.dataset.id); }));
$("tornaModuli").onclick = () => { classificaAperta = null; render(); window.scrollTo({ top: 0 }); };
$("topGenerale").onclick = $("perModulo").onclick = (e) => { const b = e.target.closest(".vedi"); if (b) apriRosa(b.dataset.id); };

function renderClassifica() {
  const c = stato.classifica;
  $("fineTotale").textContent = c.mia.totale.toFixed(2);
  renderGol(c.mia.totale);
  const m = stato.modificatore;
  $("breakdown").textContent = dettaglioPunti(stato.modulo, stato.totale, m && m.attivo ? m.bonus : null, stato.bonus_fisso,
    stato.capitano ? stato.capitano.bonus : 0);
  $("top").innerHTML = righeClassifica(c.top, c.mia.e_record);
  // in classifica conta solo il record personale di ognuno
  $("miaPosizione").textContent = !c.mia.e_record && c.record
    ? `Questa squadra: ${c.mia.totale.toFixed(2)} punti · il tuo record resta ${c.record.totale.toFixed(2)} (${c.record.posizione}° posto)`
    : c.mia.posizione <= 10
      ? `Nuovo record! Sei in top 10: ${c.mia.posizione}° posto!`
      : `Nuovo record: ${c.mia.totale.toFixed(2)} punti con il ${c.mia.modulo} · ${c.mia.posizione}° posto`;
  // posizione tra tutte le partite di sempre e record del modulo giocato
  const at = c.mia.all_time, rm = c.record_modulo;
  $("fineAllTime").innerHTML = `📜 Questa squadra è la <b>${at.posizione}ª</b> di sempre su ${at.partite} partite` +
    (rm && rm.e_questa ? `<br>🏅 <b>Nuovo record del ${c.mia.modulo}!</b>` : ""); // gli altri record sono nel riquadro sotto
  $("perModuloFine").innerHTML = righePerModulo(c.per_modulo, rm && rm.e_questa ? c.mia.modulo : null);
  // gara: esito della partita e classifiche di oggi e della settimana; si apre su "Di oggi" se la partita contava
  const g = stato.gara;
  if (!schedaFine) schedaFine = g && g.tentativo ? "oggi" : "sempre";
  renderEsitoGara();
  renderSfidaFine();
  $("fineOggi").innerHTML = pannelloOggi(g, true);
  mostraSchede("schedeFine", "fineOggi", "fineSempre", g, schedaFine);
}

// Regole complete: si aprono e chiudono con "❓ Come si gioca" (in alto e sotto i moduli)
function apriRegole() {
  const apri = $("regoleTendina").hidden;
  $("regoleTendina").hidden = !apri;
  $("infoBtn").classList.toggle("aperto", apri);
  if (apri) $("regoleTendina").scrollIntoView({ behavior: "smooth", block: "nearest" });
}
["infoBtn", "comeBtn"].forEach((id) => ($(id).onclick = apriRegole));

function aggiornaSuonoBtn() { $("suonoBtn").textContent = Suono.attivo ? "🔊" : "🔇"; }
$("suonoBtn").onclick = () => { Suono.imposta(!Suono.attivo); aggiornaSuonoBtn(); if (Suono.attivo) Suono.scelta(); };
aggiornaSuonoBtn();

// Installare il sito come app: icona sul telefono e gioco a tutto schermo, senza passare dagli store.
// Se il browser offre la sua finestra "Installa" (Chrome) il tasto apre quella, altrimenti spiega i passi da fare:
// su iPhone si installa solo da Safari, e dentro Instagram, Facebook o TikTok non si può (va aperto il browser vero).
let richiestaInstalla = null; // l'offerta di installazione del browser (evento beforeinstallprompt), quando arriva
let appenaInstallata = false;
function comeInstallare() {
  const ua = navigator.userAgent;
  const dentroUnApp = /Instagram|FBAN|FBAV|FB_IAB|TikTok|musical_ly|; wv\)/i.test(ua);
  if (/iPhone|iPad|iPod/.test(ua) || (navigator.platform === "MacIntel" && navigator.maxTouchPoints > 1)) {
    return dentroUnApp || /CriOS|FxiOS|EdgiOS/.test(ua) ? "ios-altro" : "ios";
  }
  if (/Android/.test(ua)) return dentroUnApp ? "android-altro" : "android";
  return null; // computer: il tasto compare solo se il browser offre l'installazione
}
const SITO = location.host || "www.sportfantasy.it";
const PASSI_INSTALLA = {
  ios: `<b>Su iPhone:</b> tocca <b>Condividi</b> (il quadrato con la freccia in su; se non lo vedi è dentro i tre puntini •••) e poi <b>«Aggiungi alla schermata Home»</b>.`,
  "ios-altro": `<b>Su iPhone si installa da Safari:</b> apri <b>${SITO}</b> con Safari, tocca Condividi e poi «Aggiungi alla schermata Home».`,
  android: `<b>Su Android:</b> tocca i <b>tre puntini ⋮</b> in alto a destra e poi <b>«Installa app»</b> (oppure «Aggiungi a schermata Home»).`,
  "android-altro": `<b>Da qui non si può installare:</b> apri <b>${SITO}</b> con Chrome, tocca i tre puntini ⋮ e poi «Installa app».`,
};
function aggiornaInstalla() {
  const aperta = matchMedia("(display-mode: standalone)").matches || navigator.standalone === true; // già aperto dall'icona
  $("installaBtn").hidden = aperta || appenaInstallata || !(richiestaInstalla || comeInstallare());
  if ($("installaBtn").hidden) $("installaBox").hidden = true;
}
$("installaBtn").onclick = async () => {
  if (richiestaInstalla) {
    const richiesta = richiestaInstalla;
    richiestaInstalla = null; // l'offerta del browser vale una volta sola
    richiesta.prompt();
    try { await richiesta.userChoice; } catch (e) {}
    return aggiornaInstalla();
  }
  $("installaBox").innerHTML = `<p>${PASSI_INSTALLA[comeInstallare()]}</p>` +
    `<p>Avrai l'icona del gioco sul telefono e il gioco a tutto schermo. Serve sempre internet.</p>`;
  $("installaBox").hidden = !$("installaBox").hidden;
};
addEventListener("beforeinstallprompt", (e) => { e.preventDefault(); richiestaInstalla = e; aggiornaInstalla(); });
addEventListener("appinstalled", () => { appenaInstallata = true; richiestaInstalla = null; aggiornaInstalla(); });
aggiornaInstalla();

// Cambia nome utente: con conferma; il telefono dimentica il nome e si torna alla registrazione
$("esciBtn").onclick = () => {
  $("esciTesto").innerHTML = `Vuoi uscire da <b>${esc(stato.utente)}</b> e scegliere un nuovo nome? Le partite di ` +
    `${esc(stato.utente)} restano in classifica con quel nome, ma non potrai più rientrarci: il nome resta occupato.`;
  $("esciConferma").hidden = false;
  $("esciBtn").hidden = true;
};
$("esciNo").onclick = () => { $("esciConferma").hidden = true; $("esciBtn").hidden = false; };
$("esciSi").onclick = async () => {
  $("esciConferma").hidden = true;
  $("esciBtn").hidden = false;
  $("nome").value = "";
  moduliMostrati = null;
  await api("esci");
};

$("registrazione").onsubmit = async (e) => {
  e.preventDefault();
  // chi arriva dal link di una sfida si registra ed entra subito nella sfida (se è ancora valida)
  const codice = sfidaLink;
  await api("registra", codice ? { nome: $("nome").value, sfida: codice } : { nome: $("nome").value });
  if (!stato || !stato.utente || !codice) return;
  togliLinkSfida();
  sfidaInfo = null;
  const a = sfidaCompleta() ? stato.sfida.aperta : null;
  if (a && a.stato === "corso") {
    apriVelo(`<h2>⚔️ Sei in sfida con <span>${esc(a.con)}</span>!</h2>
      <p>${a.partite === 1 ? "Vale la tua prossima partita." : `Valgono le tue prossime ${a.partite} partite: conta la migliore.`}
        ${a.lui.migliore !== null ? `Da battere: <b class="oro">${a.lui.migliore.toFixed(2)}</b>` : `${esc(a.con)} non ha ancora giocato.`}</p>
      <button class="main" type="button" data-az="ok">Gioca</button>`, { ok: chiudiVelo });
  }
};

$("nuovaBtn").onclick = async () => {
  mostraFormazione = false;
  rosaAperta = null;
  await api("nuova");
};

$("vediFormazione").onclick = () => { mostraFormazione = true; render(); window.scrollTo({ top: 0 }); };

$("drawBtn").onclick = async () => {
  mostraFormazione = false;
  $("drawBtn").disabled = true;
  if (stato.completa) return api("nuova");
  $("estrazione").scrollIntoView({ behavior: "smooth", block: "start" });
  await api("sorteggia", {}, rullo());
  // a sorteggio finito: riquadri in alto e lista dei giocatori subito sotto
  if (stato.sorteggiata) $("estrazione").scrollIntoView({ behavior: "smooth", block: "start" });
};

$("draw").onclick = async (e) => {
  if (e.target.id === "vediClassifica") { mostraFormazione = false; render(); return; }
  if (e.target.closest("#capToggle")) { capitanoOn = !capitanoOn; Suono.tic(); render(); return; }
  const btn = e.target.closest(".player");
  if (!btn) return;
  $("draw").querySelectorAll(".player").forEach((b) => (b.disabled = true));
  Suono.scelta();
  const capitano = !stato.capitano && (capitanoOn || stato.capitano_obbligato);
  capitanoOn = false;
  // Il giocatore va in campo subito, senza aspettare il server (che conferma un attimo dopo e aggiorna bonus e punteggio).
  // Se la richiesta fallisce si torna alla situazione di prima.
  const prima = stato;
  const g = stato.sorteggiata && stato.sorteggiata.giocatori.find((x) => String(x.id) === btn.dataset.id);
  const posto = g ? stato.slot.findIndex((s) => s.ruolo === g.ruolo && !s.giocatore) : -1;
  if (g && posto >= 0) {
    const subito = JSON.parse(JSON.stringify(stato));
    subito.slot[posto].giocatore = { nome: g.nome, squadra: stato.sorteggiata.nome, stagione: stato.sorteggiata.stagione,
      media_voto: g.media_voto, fantamedia: g.fantamedia, capitano, top11: !!g.top11 };
    const bonusCap = capitano ? g.bonus_capitano : 0;
    if (capitano) subito.capitano = { nome: g.nome, media_voto: g.media_voto, bonus: bonusCap };
    subito.totale = Math.round((subito.totale + g.fantamedia) * 100) / 100;
    subito.punteggio = Math.round((subito.punteggio + g.fantamedia + bonusCap) * 100) / 100;
    subito.sorteggiata = null;
    subito.puo_sorteggiare = false; // lo Spin si riattiva con la risposta del server
    subito.respin = { rimasti: stato.respin.rimasti, annata: false, squadra: false };
    stato = subito;
    render();
  }
  window.scrollTo({ top: 0, behavior: "smooth" });
  await api("scegli", capitano ? { id: btn.dataset.id, capitano: 1 } : { id: btn.dataset.id }, null, prima);
};

// ogni apertura o refresh della pagina fa ripartire la partita da zero; chi arriva dal link di una sfida vede subito l'invito
api("avvio").then(() => { if (sfidaLink && stato) guardaSfida(sfidaLink); });
</script>
</body>
</html>
