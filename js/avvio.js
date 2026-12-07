// Classifiche, regole, suono, installazione, uscita, registrazione, i tasti della partita e, in
// fondo, l'avvio del gioco. È l'ultimo file: quando parte, tutti gli altri sono già caricati.
// I file js/ si caricano in fila, nell'ordine scritto in fondo a index.php, e insieme formano lo script
// che prima stava dentro index.php: le funzioni di un file si possono usare da tutti gli altri.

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
