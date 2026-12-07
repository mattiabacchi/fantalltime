// La gara del giorno e della settimana: riquadro, classifica di oggi, conto alla rovescia.
// I file js/ si caricano in fila, nell'ordine scritto in fondo a index.php, e insieme formano lo script
// che prima stava dentro index.php: le funzioni di un file si possono usare da tutti gli altri.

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
