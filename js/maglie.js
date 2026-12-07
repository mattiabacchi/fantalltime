// Le maglie delle squadre (colori e motivo) e il disegno del campo con i giocatori.
// I file js/ si caricano in fila, nell'ordine scritto in fondo a index.php, e insieme formano lo script
// che prima stava dentro index.php: le funzioni di un file si possono usare da tutti gli altri.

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
