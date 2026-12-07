// L'immagine 1080x1350 della rosa, disegnata sul telefono, da condividere o salvare.
// I file js/ si caricano in fila, nell'ordine scritto in fondo a index.php, e insieme formano lo script
// che prima stava dentro index.php: le funzioni di un file si possono usare da tutti gli altri.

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
  const [, erba1, erba2] = campoScelto(); // le strisce del campo scelto, come sullo schermo
  for (let i = 0; i < 12; i++) { c.fillStyle = i % 2 ? erba2 : erba1; c.fillRect(PX, PY + (PH / 12) * i, PW, PH / 12 + 1); }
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
