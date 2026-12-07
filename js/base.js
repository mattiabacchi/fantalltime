// Gli attrezzi che usano tutti gli altri file: etichette dei gol, campi, suoni, la variabile "stato",
// api() che parla con il server (e riallinea() se una risposta si perde) e i messaggi di errore.
// I file js/ si caricano in fila, nell'ordine scritto in fondo a index.php, e insieme formano lo script
// che prima stava dentro index.php: le funzioni di un file si possono usare da tutti gli altri.

const ETICHETTE_GOL = ["😶 Squadra a secco", "🤔 Squadra da rivedere", "👍 Buona squadra", "💪 Grande squadra",
  "🔥 SUPER SQUADRA! 🔥", "👑 Squadra leggendaria 👑"];
const golDi = (punti) => SOGLIE_GOL.filter((s) => punti >= s).length;
// ===== Campi: le superfici su cui si gioca davvero a calcio. [nome, striscia chiara, striscia scura]
// Le chiavi devono essere le stesse di CAMPI in api.php (il server accetta solo quelle)
const CAMPI = {
  stadium: ["Stadium", "#208042", "#1b7139"], // l'erba dello stadio, il campo di sempre
  arena: ["Arena", "#3a3f47", "#30343b"],     // il sintetico scuro delle arene, stile Kings League
  futsal: ["Futsal", "#1f4f9e", "#1a438a"],   // il blu del calcio a 5
  beach: ["Beach", "#c9ab73", "#bb9d66"],     // la sabbia del beach soccer
};
// il campo dell'utente, o quello di tutti se il server non lo dice (o ne dice uno che la pagina non conosce)
const campoScelto = () => CAMPI[stato && stato.campo] || CAMPI.stadium;
// tutti i campi disegnati dal CSS (partita, rosa, mini-campi dei moduli) leggono le strisce da queste due variabili
function applicaCampo() {
  const [, c1, c2] = campoScelto();
  document.documentElement.style.setProperty("--erba1", c1);
  document.documentElement.style.setProperty("--erba2", c2);
}
const pallinoCampo = ([, c1, c2]) => `<span class="pallino-campo" style="--c1:${c1};--c2:${c2}"></span>`;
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

// Quando una mossa della partita va storta (linea caduta o "no" del server), il telefono non indovina: chiede al server
// com'è davvero la partita e ridisegna da lì. Serve se la richiesta era arrivata al server ma la risposta si è persa:
// senza, il telefono non sapeva della squadra sorteggiata e lo Spin restava bloccato (bug del 30 novembre 2026).
// Se non risponde nemmeno il server, si resta come prima.
const DA_RIALLINEARE = ["modulo", "sorteggia", "respin", "scegli"];
async function riallinea() {
  try {
    const json = await (await fetch("api.php?azione=stato")).json();
    if (json.errore) return false;
    stato = json;
    notaGara(json.gara);
    return true;
  } catch (e) {
    return false;
  }
}

// attendi: promessa opzionale da aspettare prima di mostrare la risposta (es. fine dell'effetto slot machine)
// ripristina: stato a cui tornare se la richiesta fallisce (serve quando la pagina ha già mostrato il risultato in anticipo)
async function api(azione, dati = {}, attendi = null, ripristina = null) {
  const opts = azione === "stato" ? {} : { method: "POST", body: new URLSearchParams({ azione, ...dati }) };
  try {
    const r = await fetch("api.php" + (azione === "stato" ? "?azione=stato" : ""), opts);
    const json = await r.json();
    if (attendi) await attendi;
    if (!json.errore) { stato = json; notaGara(json.gara); }
    else if (!(DA_RIALLINEARE.includes(azione) && await riallinea()) && ripristina) stato = ripristina;
    if (stato) render();
    if (json.errore) mostraErrore(json.errore);
  } catch (e) {
    if (attendi) await attendi;
    if (!(DA_RIALLINEARE.includes(azione) && await riallinea()) && ripristina) stato = ripristina;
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
