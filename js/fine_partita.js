// La rosa di una partita della classifica, i gol, la festa e i coriandoli di fine partita.
// I file js/ si caricano in fila, nell'ordine scritto in fondo a index.php, e insieme formano lo script
// che prima stava dentro index.php: le funzioni di un file si possono usare da tutti gli altri.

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
