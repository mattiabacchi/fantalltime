// La sfida a un amico: tasto, pagina delle sfide, inviti, esiti e rivincite.
// I file js/ si caricano in fila, nell'ordine scritto in fondo a index.php, e insieme formano lo script
// che prima stava dentro index.php: le funzioni di un file si possono usare da tutti gli altri.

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
    return scritto ? mostraErrore("Nessuna sfida con questo codice: forse è stata eliminata, oppure il codice è scritto male")
      : veloNota("Sfida non trovata", "Questo link non è più valido: forse la sfida è stata eliminata. Lanciane una tu!");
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
        ? `<div class="conferma"><p>${sconfitta ? `<b>${esc(a.con)} ha già un punteggio</b>: se lasci adesso conta come una sconfitta.` : !a.lui ? "La sfida viene cancellata e il link non vale più." : "La sfida viene annullata, senza vincitori."}</p>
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
