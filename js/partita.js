// La partita: render() che ridisegna lo schermo, lista dei giocatori, capitano, modificatore,
// rullo dello Spin, respin, scelta del modulo e del campo.
// I file js/ si caricano in fila, nell'ordine scritto in fondo a index.php, e insieme formano lo script
// che prima stava dentro index.php: le funzioni di un file si possono usare da tutti gli altri.

function render() {
  $("errore").innerHTML = "";
  applicaCampo();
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
  renderCampo();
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

// Riga "🏟️ Campo: Stadium" sotto le carte e, se aperto, il riquadro con i 4 campi (quello scelto cerchiato d'oro)
function renderCampo() {
  const aperto = !$("campiBox").hidden;
  $("campoBtn").innerHTML = `🏟️ Campo:${pallinoCampo(campoScelto())}<b>${campoScelto()[0]}</b> ${aperto ? "▾" : "›"}`;
  $("campiBox").innerHTML = Object.entries(CAMPI).map(([chiave, c]) =>
    `<button type="button" class="${c === campoScelto() ? "on" : ""}" data-campo="${chiave}">${pallinoCampo(c)}${c[0]}</button>`).join("");
}
$("campoBtn").onclick = () => { $("campiBox").hidden = !$("campiBox").hidden; renderCampo(); };
// La scelta si vede subito (mini-campi compresi), poi il server la salva; se dice di no si torna al campo di prima
$("campiBox").onclick = async (e) => {
  const btn = e.target.closest("button[data-campo]");
  if (!btn || btn.dataset.campo === stato.campo) return;
  const prima = stato;
  stato = { ...stato, campo: btn.dataset.campo };
  render();
  Suono.scelta();
  await api("campo", { campo: btn.dataset.campo }, null, prima);
};
