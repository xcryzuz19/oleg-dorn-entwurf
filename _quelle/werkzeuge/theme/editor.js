/* Oleg Dorn – Bearbeiten-Modus
   Texte anklicken und tippen, Größe/Gelb/Link/Absätze, Fotos aus der Mediathek austauschen, speichern.
   Wird nur für angemeldete Redakteure geladen (bearbeiten.php), Besucher bekommen davon nichts. */
(() => {
  "use strict";
  const E = window.ODE;
  if (!E || !E.rest) return;
  const D = document, root = D.documentElement;
  const read = id => { try { return JSON.parse(D.getElementById(id).textContent || "{}"); } catch (_) { return {}; } };
  const ORIG = read("ode-orig");           // "STELLE~TEXT" -> { k: "p"|"g", o: ursprüngliches HTML }
  const STATE = new Map();                 // Textstelle -> Zustand
  const FOTOS = {};                        // Foto-Platz -> neue Mediathek-ID (0 = Original)
  const esc = s => String(s).replace(/[&<>"]/g, c => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;" }[c]));
  const unwrap = x => x.replaceWith(...x.childNodes);
  const norm = h => String(h).replace(/\u00ad|&shy;|\u200b/g, "").replace(/[ \t\n\r\f]+/g, " ").trim();
  const ICON = {
    cam: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 8h3l2-3h6l2 3h3v11H4z"/><circle cx="12" cy="13" r="3.6"/></svg>',
    pen: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 20l1-4L16 5l3 3L8 19z"/><path d="M14 7l3 3"/></svg>',
    link: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M10 14a4 4 0 0 0 6 .4l3-3a4 4 0 0 0-5.7-5.7l-1.2 1.2"/><path d="M14 10a4 4 0 0 0-6-.4l-3 3a4 4 0 0 0 5.7 5.7l1.2-1.2"/></svg>',
    weg: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 5h12M12 5l-3 14"/><path d="M15 15l5 5M20 15l-5 5"/></svg>'
  };
  // feste Stufen, passend zum Schriftbild der Website (Klassen stehen im Stylesheet der Seite)
  const GROESSEN = [["t-s", "Klein"], ["", "Normal"], ["t-l", "Groß"], ["t-xl", "Sehr groß"]];
  const SEL_GROESSE = "span.t-s, span.t-l, span.t-xl";
  const SEL_FORMAT = "b, strong, i, em, u, font, " + SEL_GROESSE + ", span.t-gelb";
  let aktiv = null, feld = null, gespeichert = false, verlassen = false;

  /* ---------- Seite vorbereiten (Scroll-Effekte sind im Bearbeiten-Modus aus, siehe site.js) ---------- */
  root.classList.add("od-edit");

  function prep(el) {
    el.querySelectorAll("span.w").forEach(unwrap);   // Wort-Animation („Aussage“), falls vorhanden
    const tw = D.createTreeWalker(el, NodeFilter.SHOW_TEXT); let n;
    while ((n = tw.nextNode())) if (n.data.indexOf("\u00ad") >= 0) n.data = n.data.replace(/\u00ad/g, "");
    el.querySelectorAll('svg, a[href^="tel:"], a[href^="mailto:"], img').forEach(x => { x.contentEditable = "false"; });
  }
  function html(el) {
    const c = el.cloneNode(true);
    c.querySelectorAll("span.w, font, span[style]:not([class])").forEach(unwrap);
    c.querySelectorAll("div, p").forEach(x => { x.before(D.createElement("br")); unwrap(x); });
    c.querySelectorAll("[contenteditable]").forEach(x => x.removeAttribute("contenteditable"));
    c.querySelectorAll(SEL_FORMAT + ", a:not([href^='tel:']):not([href^='mailto:'])").forEach(x => { if (!x.textContent.trim() && !x.querySelector("svg, img, br")) x.remove(); });
    return c.innerHTML.replace(/\u00ad|&shy;|\u200b/g, "")
      .replace(/ &nbsp;|&nbsp; /g, " ")                               // Reste vom Tippen (Leerzeichen am Ende)
      .replace(/^(\s|&nbsp;|<br\s*\/?>)+|(\s|&nbsp;|<br\s*\/?>)+$/gi, "");
  }
  const textOf = h => { const t = D.createElement("template"); t.innerHTML = h; return norm(t.content.textContent || ""); };

  /* ---------- Textstellen und neue Absätze ----------
     Eine Textstelle (data-t) kann neue Absätze bzw. Listenpunkte direkt dahinter haben (data-tn = gleiche Kennung). */
  const zusatz = host => { const o = []; let x = host.nextElementSibling; while (x && x.dataset.tn === host.dataset.t) { o.push(x); x = x.nextElementSibling; } return o; };
  const feldVon = x => (x && x.closest) ? x.closest("[data-t], [data-tn]") : null;
  function hostVon(x) {
    const f = feldVon(x);
    if (!f) return null;
    if (f.dataset.t) return STATE.has(f) ? f : null;
    let h = f.previousElementSibling;
    while (h && h.dataset.t !== f.dataset.tn) h = h.previousElementSibling;
    return h && STATE.has(h) ? h : null;
  }
  function editierbar(x, label) { x.contentEditable = "true"; x.spellcheck = true; x.setAttribute("aria-label", label); }
  function neuerAbsatz(host, nach, inhalt) {
    const n = D.createElement(host.tagName);
    const cls = [...host.classList].filter(c => !/^bsve-|^ode-/.test(c)).join(" ");
    if (cls) n.className = cls;
    n.dataset.tn = host.dataset.t;
    if (host.hasAttribute("data-aus")) n.setAttribute("data-aus", "1");
    editierbar(n, host.tagName === "LI" ? "Neuer Listenpunkt" : "Neuer Absatz");
    if (inhalt) n.append(inhalt);
    nach.after(n);
    return n;
  }
  const wert = host => ({ h: html(host), n: zusatz(host).map(html).filter(textOf), aus: host.hasAttribute("data-aus") });
  const sig = v => JSON.stringify([norm(v.h), v.n.map(norm), v.aus]);
  const schnapp = host => ({ h: host.innerHTML, n: zusatz(host).map(x => x.innerHTML), aus: host.hasAttribute("data-aus") });
  function setAus(host, an) { [host, ...zusatz(host)].forEach(x => { if (an) x.setAttribute("data-aus", "1"); else x.removeAttribute("data-aus"); }); }
  function zurueck(host, snap) {
    host.innerHTML = snap.h;
    zusatz(host).forEach(x => x.remove());
    let last = host;
    snap.n.forEach(h => { const t = D.createElement("template"); t.innerHTML = h; last = neuerAbsatz(host, last, t.content); });
    setAus(host, snap.aus);
    [host, ...zusatz(host)].forEach(prep);
  }

  const els = [...D.querySelectorAll("[data-t]")].filter(el => !el.closest(".ode-ui"));
  els.forEach(el => {
    prep(el);
    const [p, g] = el.dataset.t.split("~");
    const o = ORIG[el.dataset.t];
    const mehr = E.g[g] || [1, 1];
    const art = mehr[0] > 1 ? "mehr" : "";
    const s = { p, g, mehr, art, orig: o ? o.o : null, over: o ? o.k : "", scope: o ? o.k : (art === "mehr" ? "g" : "p"), changed: false,
      absatz: /^(P|LI)$/.test(el.tagName) };
    STATE.set(el, s);
    editierbar(el, "Text bearbeiten");
    zusatz(el).forEach(x => { prep(x); editierbar(x, el.tagName === "LI" ? "Listenpunkt" : "Absatz"); });
    s.start = html(el);                  // HTML beim Laden (Original, falls noch nicht geändert)
    s.init = schnapp(el);
    s.startSig = sig(wert(el));
  });

  /* ---------- Bedienelemente ---------- */
  const ui = (cls, inner) => { const d = D.createElement("div"); d.className = cls + " ode-ui"; d.innerHTML = inner; D.body.append(d); return d; };
  const bar = ui("ode-bar", `
    <span class="ode-badge">${ICON.pen}Bearbeiten</span>
    <span class="ode-msg" aria-live="polite"></span>
    <span class="ode-acts">
      <button type="button" class="ode-b ode-ghost" data-b="hilfe">Hilfe</button>
      <button type="button" class="ode-b ode-ghost" data-b="verwerfen" hidden>Verwerfen</button>
      <button type="button" class="ode-b ode-primary" data-b="speichern" disabled>Speichern</button>
      <button type="button" class="ode-b ode-ghost" data-b="fertig">Fertig</button>
    </span>`);
  bar.setAttribute("role", "region"); bar.setAttribute("aria-label", "Bearbeiten-Modus");
  const msg = bar.querySelector(".ode-msg");
  const zielListe = () => (E.ziele || []).map(x => `<option value="${esc(x.u)}">${esc(x.t)}</option>`).join("");
  const pop = ui("ode-pop", `
    <div class="ode-row" role="toolbar" aria-label="Text gestalten">
      <button type="button" data-a="b" title="Fett (Strg + B)" aria-label="Fett"><b>B</b></button>
      <button type="button" data-a="i" title="Kursiv (Strg + I)" aria-label="Kursiv"><i>I</i></button>
      <button type="button" data-a="gr" class="ode-txt" title="Schriftgröße" aria-haspopup="true" aria-expanded="false">Größe <span aria-hidden="true">▾</span></button>
      <button type="button" data-a="gelb" class="ode-txt ode-gelb" title="In Gelb hervorheben (auf hellem Grund in Orange, damit es lesbar bleibt)" aria-pressed="false"><i aria-hidden="true"></i>Gelb</button>
      <button type="button" data-a="link" class="ode-txt" title="Link einfügen oder ändern (Strg + K)">${ICON.link}<span>Link</span></button>
      <button type="button" data-a="weg" title="Formatierung entfernen" aria-label="Formatierung entfernen">${ICON.weg}</button>
    </div>
    <div class="ode-menu" hidden>${GROESSEN.map(([c, l]) => `<button type="button" data-g="${c}"><span class="${c}">${l}</span></button>`).join("")}</div>
    <div class="ode-linkbox" hidden>
      <label class="ode-lbl">Wohin soll der Link führen?
        <input type="text" class="ode-url" inputmode="url" autocomplete="off" spellcheck="false" placeholder="https://www.beispiel.de">
      </label>
      <select class="ode-seite" aria-label="Abschnitt dieser Seite wählen"><option value="">… oder einen Abschnitt dieser Seite wählen</option>${zielListe()}</select>
      <div class="ode-lrow">
        <button type="button" class="ode-b ode-primary" data-l="ok">Übernehmen</button>
        <button type="button" class="ode-b ode-hell" data-l="weg">Link entfernen</button>
        <button type="button" class="ode-b ode-hell" data-l="x">Abbrechen</button>
      </div>
    </div>
    <div class="ode-row ode-row2">
      <button type="button" data-a="absatz" class="ode-txt" title="Neuen Absatz dahinter einfügen (Enter)">+ Absatz</button>
      <button type="button" data-a="loeschen" class="ode-txt" title="Diesen neuen Absatz löschen">Absatz löschen</button>
      <button type="button" data-a="aus" class="ode-txt" title="Für Besucher ausblenden">Ausblenden</button>
      <span class="ode-sep ode-sep2"></span>
      <button type="button" data-a="orig" class="ode-txt" title="Ursprünglichen Text wiederherstellen">↺ Original</button>
      <button type="button" data-a="ok" class="ode-txt ode-ok">Fertig</button>
    </div>
    <div class="ode-scope" hidden><span class="ode-where"></span>
      <span class="ode-seg" role="group" aria-label="Wo ändern?"><button type="button" data-s="g">Überall ändern</button><button type="button" data-s="p">Nur hier</button></span>
    </div>`);
  pop.hidden = true;
  const menu = pop.querySelector(".ode-menu"), box = pop.querySelector(".ode-linkbox");
  const urlIn = box.querySelector(".ode-url"), seiteIn = box.querySelector(".ode-seite");
  const note = ui("ode-note", "");
  note.hidden = true;
  const layer = ui("ode-flayer", "");
  const fmenu = ui("ode-fmenu", "");
  fmenu.hidden = true;

  let noteT = 0;
  function zeige(htmlText, opt = {}) {
    clearTimeout(noteT);
    note.className = "ode-note ode-ui" + (opt.fehler ? " is-fehler" : "");
    note.innerHTML = `<div>${htmlText}</div>` + (opt.knopf ? `<button type="button" class="ode-b ode-primary" data-n="go">${esc(opt.knopf)}</button>` : "") + '<button type="button" class="ode-x" data-n="x" aria-label="Schließen">×</button>';
    note.hidden = false;
    note.querySelector('[data-n="x"]').onclick = () => { note.hidden = true; };
    if (opt.knopf) note.querySelector('[data-n="go"]').onclick = opt.tun;
    if (!opt.bleibt) noteT = setTimeout(() => { note.hidden = true; }, opt.fehler ? 12000 : 5000);
  }

  function offen() {
    let n = 0;
    STATE.forEach(s => { if (s.changed) n++; });
    return n + Object.keys(FOTOS).length;
  }
  function update() {
    const n = offen();
    msg.textContent = n ? `${n} ${n === 1 ? "Änderung" : "Änderungen"} noch nicht gespeichert`
      : gespeichert ? "Gespeichert. Alles ist online." : (matchMedia("(hover: none)").matches ? "Tippen Sie auf einen Text oder ein Foto." : "Klicken Sie auf einen Text oder ein Foto.");
    bar.classList.toggle("is-offen", n > 0);
    bar.classList.toggle("is-ok", !n && gespeichert);
    bar.querySelector('[data-b="speichern"]').disabled = !n;
    bar.querySelector('[data-b="verwerfen"]').hidden = !n;
  }
  function check(host) {
    const s = STATE.get(host);
    s.changed = sig(wert(host)) !== s.startSig;
    [host, ...zusatz(host)].forEach(x => {
      x.classList.toggle("ode-neu", s.changed);
      if (x !== host) x.toggleAttribute("data-leer", !textOf(x.innerHTML));
    });
    update();
  }

  /* ---------- Leiste über dem Text ---------- */
  const wo = s => `Dieser Text steht ${s.mehr[0]}-mal auf der Seite.`;
  // Element am Anfang der Auswahl (bei markiertem ganzen Wort: das Element selbst)
  const auswahlElement = () => {
    const s = getSelection();
    if (!feld || !s.rangeCount) return null;
    const r = s.getRangeAt(0);
    let n = r.startContainer;
    if (n.nodeType === 1 && !r.collapsed && n.childNodes[r.startOffset]) n = n.childNodes[r.startOffset];
    return n.nodeType === 1 ? n : n.parentNode;
  };
  const inFormat = sel => {
    const e = auswahlElement();
    const x = e && e.closest ? e.closest(sel) : null;
    return x && feld.contains(x) && x !== feld ? x : null;
  };
  const imLink = () => inFormat("a");
  function popFuellen() {
    if (!aktiv) return;
    const s = STATE.get(aktiv);
    const sc = pop.querySelector(".ode-scope");
    sc.hidden = s.art !== "mehr";
    if (s.art === "mehr") {
      sc.querySelector(".ode-where").textContent = wo(s);
      sc.querySelectorAll("[data-s]").forEach(b => b.setAttribute("aria-pressed", String(b.dataset.s === s.scope)));
    }
    const q = a => pop.querySelector(`[data-a="${a}"]`);
    const li = aktiv.tagName === "LI", extra = feld && feld !== aktiv, aus = aktiv.hasAttribute("data-aus");
    q("orig").hidden = !(s.orig != null || s.changed);
    q("absatz").hidden = !s.absatz;
    q("absatz").textContent = li ? "+ Listenpunkt" : "+ Absatz";
    q("absatz").title = (li ? "Neuen Listenpunkt" : "Neuen Absatz") + " dahinter einfügen (Enter)";
    q("loeschen").hidden = !extra;
    q("loeschen").textContent = li ? "Punkt löschen" : "Absatz löschen";
    q("aus").hidden = !s.absatz;
    q("aus").textContent = aus ? "Einblenden" : "Ausblenden";
    q("aus").title = aus ? "Wieder für Besucher anzeigen" : (li ? "Diesen Listenpunkt" : "Diesen Absatz") + " für Besucher ausblenden";
    // Links in Links gehen nicht (z. B. Knöpfe und Karten, die selbst ein Link sind)
    q("link").hidden = !!(aktiv.closest("a") || (feld && feld.closest("a")));
    q("link").querySelector("span").textContent = imLink() ? "Link ändern" : "Link";
    q("gelb").setAttribute("aria-pressed", String(!!inFormat("span.t-gelb")));
  }
  function platz() {
    if (!aktiv || pop.hidden) return;
    const ziel = feld || aktiv;
    const r = ziel.getBoundingClientRect(), pw = pop.offsetWidth, ph = pop.offsetHeight;
    const hd = D.getElementById("nav"), ab = D.getElementById("wpadminbar");
    const oben = Math.max(hd ? hd.getBoundingClientRect().bottom : 0, ab ? ab.getBoundingClientRect().bottom : 0, 0) + 8;
    const unten = innerHeight - bar.offsetHeight - 8;
    let top = r.top - ph - 10;
    if (top < oben) top = r.bottom + 10;
    if (top + ph > unten) top = Math.max(oben, unten - ph);
    const left = Math.min(Math.max(8, r.left), innerWidth - pw - 8);
    pop.style.transform = `translate(${Math.round(left)}px, ${Math.round(top)}px)`;
  }
  function zuklappen() { menu.hidden = true; box.hidden = true; pop.querySelector('[data-a="gr"]').setAttribute("aria-expanded", "false"); }
  function oeffnen(host, f) {
    feld = f || host;
    if (aktiv !== host) {
      aktiv = host;
      STATE.get(host).snap = schnapp(host);
      fmenu.hidden = true;
      zuklappen();
    }
    pop.hidden = false;
    popFuellen();
    platz();
  }
  function schliessen(host) {
    const s = STATE.get(host);
    zusatz(host).forEach(x => { if (!textOf(html(x))) x.remove(); });
    if (!textOf(html(host))) {
      const z = zusatz(host)[0];
      if (z) { host.innerHTML = z.innerHTML; z.remove(); }          // der nächste Absatz rückt nach
      else { zurueck(host, s.snap); zeige("Ein Text kann nicht ganz leer sein. Er wurde wiederhergestellt. Zum Entfernen gibt es „Ausblenden“.", { fehler: true }); }
    }
    check(host);
    // gleicher Text an weiteren Stellen: gleich mit anzeigen
    if (s.changed && s.scope === "g") {
      STATE.forEach((o, x) => { if (x !== host && o.g === s.g && o.over !== "p") { x.innerHTML = host.innerHTML; prep(x); } });
    }
    if (aktiv === host) { aktiv = null; feld = null; pop.hidden = true; zuklappen(); }
  }

  D.addEventListener("focusin", e => {
    const h = hostVon(e.target);
    if (h) oeffnen(h, feldVon(e.target));
  });
  D.addEventListener("focusout", e => {
    const h = hostVon(e.target);
    if (!h) return;
    setTimeout(() => { const a = D.activeElement; if (hostVon(a) === h || pop.contains(a)) return; schliessen(h); }, 0);
  });
  D.addEventListener("input", e => {
    const h = hostVon(e.target);
    if (h) { check(h); popFuellen(); }
  }, true);
  D.addEventListener("selectionchange", () => { if (aktiv && !pop.hidden) popFuellen(); });
  // Fokus war im Link-Feld der Leiste und geht woandershin: Bearbeitung dieser Stelle beenden
  pop.addEventListener("focusout", () => setTimeout(() => { const a = D.activeElement; if (aktiv && !pop.contains(a) && hostVon(a) !== aktiv) schliessen(aktiv); }, 0));

  /* ---------- Formatieren ---------- */
  function bereich() {   // markierter Text im Feld, sonst der ganze Text
    const s = getSelection();
    if (s.rangeCount) {
      const r = s.getRangeAt(0);
      if (!r.collapsed && feld.contains(r.startContainer) && feld.contains(r.endContainer)) return r;
    }
    const r = D.createRange(); r.selectNodeContents(feld); return r;
  }
  function waehle(nodes) {
    nodes = nodes.filter(n => n.isConnected);
    if (!nodes.length) return;
    const r = D.createRange(); r.setStartBefore(nodes[0]); r.setEndAfter(nodes[nodes.length - 1]);
    const s = getSelection(); s.removeAllRanges(); s.addRange(r);
  }
  // Auswahl von Formaten (sel) befreien und ggf. neu einpacken (neu = Klasse für <span>)
  function formatieren(sel, neu) {
    if (!feld) return;
    const r = bereich();
    const frag = r.extractContents();
    frag.querySelectorAll(sel).forEach(unwrap);
    let teile;
    if (neu) { const w = D.createElement("span"); w.className = neu; w.append(frag); teile = [w]; }
    else teile = [...frag.childNodes];
    if (!teile.length) return;
    const f2 = D.createDocumentFragment(); teile.forEach(t => f2.append(t));
    r.insertNode(f2);
    // umgebende Formate an der Stelle aufteilen, damit die Auswahl wirklich neu formatiert ist
    let a;
    while ((a = teile[0].parentElement) && a !== feld && (a = a.closest(sel)) && feld.contains(a) && a !== feld) {
      const vorne = a.cloneNode(false), hinten = a.cloneNode(false);
      const rv = D.createRange(); rv.setStart(a, 0); rv.setEndBefore(teile[0]); vorne.append(rv.extractContents());
      const rh = D.createRange(); rh.setStartAfter(teile[teile.length - 1]); rh.setEnd(a, a.childNodes.length); hinten.append(rh.extractContents());
      a.before(vorne); a.after(hinten); unwrap(a);
      [vorne, hinten].forEach(x => { if (!x.textContent) x.remove(); });
    }
    feld.querySelectorAll(SEL_FORMAT).forEach(x => { if (!x.textContent && !x.querySelector("br, svg")) x.remove(); });
    feld.normalize();
    waehle(teile);
    check(aktiv); popFuellen();
  }

  /* ---------- Links ---------- */
  let linkRange = null, linkEl = null;
  function linkOeffnen() {
    if (!feld) return;
    const s = getSelection(), r = s.rangeCount ? s.getRangeAt(0) : null;
    linkEl = imLink();
    if (!linkEl && (!r || r.collapsed || !feld.contains(r.startContainer))) { zeige("Markieren Sie zuerst die Wörter, die zum Link werden sollen, und klicken Sie dann auf „Link“."); return; }
    linkRange = r ? r.cloneRange() : null;
    menu.hidden = true;
    urlIn.value = linkEl ? linkEl.getAttribute("href") : "";
    seiteIn.value = [...seiteIn.options].some(o => o.value && o.value === urlIn.value) ? urlIn.value : "";
    box.querySelector('[data-l="weg"]').hidden = !linkEl;
    box.hidden = false;
    platz();
    urlIn.focus();
  }
  function linkZu() { box.hidden = true; if (feld) { feld.focus(); if (linkRange) { const s = getSelection(); s.removeAllRanges(); s.addRange(linkRange); } } platz(); }
  function linkSetzen() {
    let u = urlIn.value.trim();
    if (!u) { if (linkEl) linkWeg(); else linkZu(); return; }
    if (/^www\./i.test(u)) u = "https://" + u;
    else if (/^[^\s@/]+@[^\s@/]+\.[a-z]{2,}$/i.test(u)) u = "mailto:" + u;
    else if (/^[a-z0-9-]+(\.[a-z0-9-]+)+(\/\S*)?$/i.test(u)) u = "https://" + u;
    if (!/^(https?:\/\/[^\s]+|\/[^\s]*|#[A-Za-z][\w-]*|mailto:[^\s]+|tel:[+0-9 ()/-]+)$/i.test(u)) { zeige("Bitte eine vollständige Adresse eingeben, z. B. https://www.beispiel.de, oder unten einen Abschnitt wählen.", { fehler: true }); urlIn.focus(); return; }
    const extern = /^https?:\/\//i.test(u) && new URL(u).origin !== location.origin;
    if (!linkEl) {
      const r = linkRange;
      const frag = r.extractContents();
      frag.querySelectorAll("a").forEach(unwrap);
      linkEl = D.createElement("a");
      linkEl.append(frag);
      r.insertNode(linkEl);
    }
    linkEl.setAttribute("href", u);
    if (extern) { linkEl.target = "_blank"; linkEl.rel = "noopener"; } else { linkEl.removeAttribute("target"); linkEl.removeAttribute("rel"); }
    box.hidden = true;
    feld.focus(); waehle([linkEl]);
    check(aktiv); popFuellen(); platz();
  }
  function linkWeg() {
    const a = linkEl; box.hidden = true;
    if (a) { const kids = [...a.childNodes]; unwrap(a); feld.focus(); waehle(kids); check(aktiv); }
    popFuellen(); platz();
  }
  seiteIn.addEventListener("change", () => { if (seiteIn.value) urlIn.value = seiteIn.value; });
  urlIn.addEventListener("keydown", e => {
    if (e.key === "Enter") { e.preventDefault(); linkSetzen(); }
    if (e.key === "Escape") { e.preventDefault(); e.stopPropagation(); linkZu(); }
  });
  box.addEventListener("click", e => {
    const b = e.target.closest("[data-l]"); if (!b) return;
    if (b.dataset.l === "ok") linkSetzen();
    if (b.dataset.l === "weg") linkWeg();
    if (b.dataset.l === "x") linkZu();
  });

  /* ---------- Absätze ---------- */
  function caretSetzen(el, anfang) {
    const c = D.createRange(); c.selectNodeContents(el); c.collapse(!!anfang);
    const s = getSelection(); s.removeAllRanges(); s.addRange(c);
  }
  function teilen(f) {   // Enter: Text hinter dem Cursor wird zum neuen Absatz
    const sel = getSelection(); if (!sel.rangeCount) return;
    const r = sel.getRangeAt(0);
    if (!r.collapsed) r.deleteContents();
    const rest = D.createRange(); rest.setStart(r.startContainer, r.startOffset); rest.setEnd(f, f.childNodes.length);
    const n = neuerAbsatz(aktiv, f, rest.extractContents());
    [f, n].forEach(x => {
      x.querySelectorAll(SEL_FORMAT + ", a").forEach(y => { if (!y.textContent && !y.querySelector("svg, img")) y.remove(); });
      if (x.lastChild && x.lastChild.nodeName === "BR" && x.childNodes.length > 1) x.lastChild.remove();
    });
    n.focus(); caretSetzen(n, true);
    check(aktiv);
    return n;
  }
  const amRand = (f, r, anfang) => {
    const t = D.createRange();
    if (anfang) { t.setStart(f, 0); t.setEnd(r.startContainer, r.startOffset); } else { t.setStart(r.endContainer, r.endOffset); t.setEnd(f, f.childNodes.length); }
    return t.toString().replace(/[\u200b\s]/g, "") === "" && !t.cloneContents().querySelector("img, svg");
  };
  function zusammen(f) {   // Absatz f an den vorherigen anhängen
    const vor = f.previousElementSibling;
    if (!vor || hostVon(vor) !== aktiv) return;
    while (vor.lastChild && vor.lastChild.nodeName === "BR") vor.lastChild.remove();
    const n0 = vor.childNodes.length;
    vor.append(...[...f.childNodes].filter(x => x.nodeName !== "BR" || f.childNodes.length > 1));
    f.remove();
    vor.focus();
    const c = D.createRange(); c.setStart(vor, Math.min(n0, vor.childNodes.length)); c.collapse(true);
    const s = getSelection(); s.removeAllRanges(); s.addRange(c);
    check(aktiv);
  }

  /* ---------- Tastatur und Eingabe ---------- */
  const ERLAUBT = /^(insertText|insertReplacementText|insertLineBreak|insertCompositionText|insertFromComposition|deleteCompositionText|historyUndo|historyRedo|formatBold|formatItalic|insertFromPaste|delete(?!ByDrag)\w*)$/;
  function enter(f, mitUmschalt) {
    if (mitUmschalt) { if (!D.execCommand("insertLineBreak")) D.execCommand("insertHTML", false, "<br>"); return; }
    if (STATE.get(aktiv).absatz) teilen(f); else f.blur();
  }
  D.addEventListener("beforeinput", e => {
    const h = hostVon(e.target);
    if (!h) return;
    if (e.inputType === "insertParagraph") { e.preventDefault(); enter(feldVon(e.target), false); return; }   // Enter auf Handys ohne Tastendruck-Ereignis
    if (!ERLAUBT.test(e.inputType)) e.preventDefault();
  }, true);
  D.addEventListener("keydown", e => {
    const h = hostVon(e.target);
    if (!h) return;
    const f = feldVon(e.target);
    if (e.key === "Enter" && !e.isComposing) { e.preventDefault(); enter(f, e.shiftKey); return; }
    if (e.key === "Escape") {
      e.preventDefault(); e.stopPropagation();
      if (!box.hidden || !menu.hidden) { zuklappen(); return; }
      zurueck(h, STATE.get(h).snap); check(h); (D.activeElement && D.activeElement.blur && D.activeElement.blur()); return;
    }
    const sel = getSelection(), r = sel.rangeCount ? sel.getRangeAt(0) : null;
    if (e.key === "Backspace" && f !== h && r && r.collapsed && amRand(f, r, true)) { e.preventDefault(); zusammen(f); return; }
    if (e.key === "Delete" && r && r.collapsed && amRand(f, r, false)) {
      const nx = f.nextElementSibling;
      if (nx && nx.dataset.tn === h.dataset.t) { e.preventDefault(); zusammen(nx); return; }
    }
    if ((e.ctrlKey || e.metaKey) && /^k$/i.test(e.key)) { e.preventDefault(); if (!pop.querySelector('[data-a="link"]').hidden) linkOeffnen(); return; }
    if ((e.ctrlKey || e.metaKey) && /^u$/i.test(e.key)) e.preventDefault();
    if (e.key === " ") e.stopPropagation();
  }, true);
  D.addEventListener("paste", e => {
    const h = hostVon(e.target);
    if (!h) return;
    e.preventDefault();
    const t = ((e.clipboardData || window.clipboardData).getData("text/plain") || "").replace(/\r/g, "");
    const teile = STATE.get(h).absatz ? t.split(/\s*\n\s*/).filter(Boolean) : [t.replace(/\s*\n\s*/g, " ")];
    teile.forEach((x, i) => { if (i) teilen(feld); D.execCommand("insertText", false, x); });
  }, true);
  D.addEventListener("drop", e => { if (feldVon(e.target)) e.preventDefault(); }, true);

  // Klicks in der Leiste über dem Text
  pop.addEventListener("mousedown", e => { if (e.target.closest("button")) e.preventDefault(); });
  pop.addEventListener("click", e => {
    const b = e.target.closest("button"); if (!b || !aktiv || b.dataset.l) return;
    const el = aktiv, s = STATE.get(el);
    if (b.dataset.g != null) {
      formatieren(SEL_GROESSE, b.dataset.g); zuklappen(); platz(); feld.focus(); return;
    }
    if (b.dataset.s) { s.scope = b.dataset.s; check(el); popFuellen(); (feld || el).focus(); return; }
    const a = b.dataset.a;
    if (a !== "gr") menu.hidden = true;
    if (a !== "link") box.hidden = true;
    if (a === "b") D.execCommand("bold");
    if (a === "i") D.execCommand("italic");
    if (a === "gr") {
      menu.hidden = !menu.hidden;
      b.setAttribute("aria-expanded", String(!menu.hidden));
      platz(); return;
    }
    if (a === "gelb") { if (inFormat("span.t-gelb")) formatieren("span.t-gelb", ""); else formatieren("span.t-gelb", "t-gelb"); }
    if (a === "weg") formatieren(SEL_FORMAT, "");
    if (a === "link") { if (box.hidden) linkOeffnen(); else linkZu(); return; }
    if (a === "absatz") {
      const n = neuerAbsatz(el, feld || el, null);
      n.setAttribute("data-leer", "");
      n.focus(); caretSetzen(n, true); check(el); popFuellen(); platz(); return;
    }
    if (a === "loeschen" && feld && feld !== el) {
      const vor = feld.previousElementSibling; feld.remove(); feld = null;
      vor.focus(); caretSetzen(vor, false); check(el); popFuellen(); platz(); return;
    }
    if (a === "aus") {
      setAus(el, !el.hasAttribute("data-aus")); check(el);
      if (el.hasAttribute("data-aus")) zeige("Ausgeblendet: Besucher sehen diesen Text nach dem Speichern nicht mehr. Mit „Einblenden“ holen Sie ihn zurück.");
    }
    if (a === "orig") {
      if (s.orig != null) { el.innerHTML = s.orig; zusatz(el).forEach(x => x.remove()); setAus(el, false); prep(el); }
      else zurueck(el, s.init);
      feld = el;
      if (s.over) s.scope = s.over;
      check(el);
      if (s.orig != null && s.over === "g" && s.art === "mehr") zeige("Das Original gilt nach dem Speichern wieder überall, wo dieser Text steht.");
    }
    if (a === "ok") { (feld || el).blur(); return; }
    popFuellen(); platz();
    (feld && feld.isConnected ? feld : el).focus();
  });

  /* ---------- Links führen im Bearbeiten-Modus nicht weg von der Seite ---------- */
  D.addEventListener("click", e => {
    const t = e.target;
    if (!t.closest || t.closest(".ode-ui, #wpadminbar, .media-modal, .media-modal-backdrop, [id^='__wp-uploader']")) return;
    const a = t.closest("a[href]");
    if (hostVon(t)) {
      if (a) e.preventDefault();
      e.stopPropagation();
      return;
    }
    if (a) {
      const u = new URL(a.href, location.href), intern = u.origin === location.origin;
      if (intern && u.pathname === location.pathname && u.hash) return;   // Sprung innerhalb der Seite (Menü, Impressum): wie gewohnt
      e.preventDefault(); e.stopPropagation();
      if (/^(tel|mailto):/.test(u.protocol)) { zeige(`Dieser Link wählt <b>${esc(decodeURIComponent(u.pathname))}</b>. Telefonnummer und E-Mail lassen sich hier nicht ändern.`); return; }
      const name = (a.textContent || "").replace(/\u00ad/g, "").replace(/\s+/g, " ").trim().slice(0, 60);
      zeige(intern ? `Link zur Seite <b>${esc(name || u.pathname)}</b>` : `Link nach außen: <b>${esc(u.hostname)}</b>`,
        { knopf: intern ? "Seite öffnen" : "In neuem Tab öffnen", bleibt: true, tun: () => { note.hidden = true; if (intern) location.href = u.href; else window.open(u.href, "_blank", "noopener"); } });
    }
  }, true);

  /* ---------- Fotos ---------- */
  const fbtns = [];
  D.querySelectorAll("img[data-foto]").forEach(el => {
    const slot = el.dataset.foto, f = E.fotos[slot];
    if (!f || el.closest(".ode-ui")) return;
    el.loading = "eager";
    const b = D.createElement("button");
    b.type = "button"; b.className = "ode-fbtn";
    b.innerHTML = ICON.cam + "<span>Foto austauschen</span>";
    b.title = f.l;
    b.addEventListener("click", e => { e.preventDefault(); e.stopPropagation(); fotoMenu(slot, b); });
    layer.append(b);
    fbtns.push([el, b]);
  });
  // Sichtbarer Ausschnitt eines Elements (Karussell und Bildrahmen schneiden ab)
  function sichtbar(el) {
    const r = el.getBoundingClientRect();
    let l = r.left, t = r.top, rr = r.right, u = r.bottom;
    for (let p = el.parentElement; p && p !== D.body; p = p.parentElement) {
      const cs = getComputedStyle(p);
      if (cs.overflowX === "visible" && cs.overflowY === "visible") continue;
      const q = p.getBoundingClientRect();
      if (cs.overflowX !== "visible") { l = Math.max(l, q.left); rr = Math.min(rr, q.right); }
      if (cs.overflowY !== "visible") { t = Math.max(t, q.top); u = Math.min(u, q.bottom); }
    }
    return { l, t, r: rr, u, w: rr - l, h: u - t };
  }
  function fotoPlatz() {
    const zu = !!(D.getElementById("recht") && !D.getElementById("recht").hidden) || D.body.classList.contains("nav-offen");
    fbtns.forEach(([el, b]) => {
      const s = sichtbar(el), cs = getComputedStyle(el);
      if (zu || s.w < 60 || s.h < 60 || cs.visibility === "hidden" || cs.display === "none") { b.hidden = true; return; }
      b.hidden = false;
      const klein = s.w < 190 || s.h < 120;
      b.classList.toggle("is-klein", klein);
      // oben rechts im sichtbaren Teil (unten liegen oft Texte auf dem Bild)
      const oben = Math.max(s.t, (D.getElementById("nav") || bar).getBoundingClientRect().bottom + 6);
      const x = s.r - 12, y = Math.min(oben, s.u - 50) + 12;
      b.style.transform = `translate(${Math.round(x + scrollX)}px, ${Math.round(y + scrollY)}px) translate(-100%, 0)`;
    });
  }
  let fotoMenuSlot = null;
  function fotoMenu(slot, btn) {
    const f = E.fotos[slot];
    const eigen = slot in FOTOS ? !!FOTOS[slot] : f.eigen;
    fotoMenuSlot = slot;
    if (aktiv) (feld || aktiv).blur();
    fmenu.innerHTML = `<b>${esc(f.l)}</b>${f.h ? `<p>${esc(f.h)}</p>` : ""}<p class="ode-fakt">Zurzeit: ${eigen ? "eigenes Foto" : "ursprüngliches Foto"}</p>
      <button type="button" class="ode-b ode-primary" data-f="pick">Foto aus der Mediathek wählen</button>
      ${eigen ? '<button type="button" class="ode-b ode-ghost" data-f="orig">Ursprüngliches Foto</button>' : ""}
      <button type="button" class="ode-b ode-ghost" data-f="x">Abbrechen</button>`;
    fmenu.hidden = false;
    const r = btn.getBoundingClientRect(), w = fmenu.offsetWidth, h = fmenu.offsetHeight;
    const left = Math.min(Math.max(8, r.left + r.width / 2 - w / 2), innerWidth - w - 8);
    let top = r.bottom + 10;
    if (top + h > innerHeight - bar.offsetHeight - 8) top = r.top - h - 10;
    fmenu.style.transform = `translate(${Math.round(left)}px, ${Math.round(Math.max(8, top))}px)`;
  }
  fmenu.addEventListener("click", e => {
    const b = e.target.closest("button"); if (!b) return;
    const slot = fotoMenuSlot;
    fmenu.hidden = true;
    if (b.dataset.f === "pick") waehlen(slot);
    if (b.dataset.f === "orig") { const f = E.fotos[slot]; setzeFoto(slot, 0, f.o, f.os, f.w, f.hh); }
  });
  D.addEventListener("pointerdown", e => { if (!fmenu.hidden && !fmenu.contains(e.target) && !e.target.closest(".ode-fbtn")) fmenu.hidden = true; }, true);
  function waehlen(slot) {
    if (!window.wp || !wp.media) { zeige("Die Mediathek konnte nicht geladen werden. Bitte laden Sie die Seite neu.", { fehler: true }); return; }
    const f = E.fotos[slot];
    const frame = wp.media({ title: "Foto wählen: " + f.l, button: { text: "Dieses Foto verwenden" }, library: { type: "image" }, multiple: false });
    frame.on("select", () => {
      const a = frame.state().get("selection").first().toJSON();
      const s = a.sizes || {}, q = a.width && a.height ? a.width / a.height : 0;
      const best = s.large || s["1536x1536"] || s.full || a;
      // alle Größen mit gleichem Seitenverhältnis, damit der Browser passend lädt
      const set = Object.values(s).filter(x => x.width && x.height && q && Math.abs(x.width / x.height - q) < .02).map(x => `${x.url} ${x.width}w`).join(", ");
      setzeFoto(slot, a.id, best.url, set, a.width, a.height);
      if (!a.alt) zeige("Tipp: Tragen Sie in der Mediathek beim Foto einen <b>Alternativtext</b> ein (was zu sehen ist). Das hilft blinden Besuchern und bei Google.");
    });
    frame.on("open", () => { try { frame.content.mode("browse"); } catch (_) {} });   // gleich die vorhandenen Fotos zeigen
    frame.open();
  }
  function setzeFoto(slot, id, url, srcset, w, h) {
    D.querySelectorAll(`img[data-foto="${CSS.escape(slot)}"]`).forEach(img => {
      img.srcset = srcset || "";
      img.src = url;
      if (w && h) { img.width = w; img.height = h; }
      img.classList.add("da", "ode-neu");
    });
    if (!!id === !!E.fotos[slot].eigen && !id) delete FOTOS[slot]; else FOTOS[slot] = id;
    update();
    setTimeout(fotoPlatz, 50);
  }

  /* ---------- Speichern, Verwerfen, Fertig ---------- */
  async function speichern() {
    if (aktiv) (feld || aktiv).blur();
    await new Promise(r => setTimeout(r, 10));
    const texte = new Map(), fertig = [];
    for (const [el, s] of STATE) {
      if (!s.changed) continue;
      const v = wert(el);
      if (!textOf(v.h)) { el.focus(); zeige("Ein Text ist leer. Bitte etwas hineinschreiben oder „Original“ wählen.", { fehler: true }); return; }
      const o = s.orig != null ? s.orig : s.start;
      const e = { h: v.h, n: v.n, aus: v.aus, o };
      if (s.scope === "g") {
        texte.set(s.g, Object.assign({ k: s.g }, e));
        if (s.over === "p") texte.set(s.p, { k: s.p, h: null });
      } else texte.set(s.p, Object.assign({ k: s.p }, e));
      fertig.push(el);
    }
    const btn = bar.querySelector('[data-b="speichern"]');
    btn.disabled = true; msg.textContent = "Wird gespeichert …";
    try {
      const r = await fetch(E.rest, {
        method: "POST", credentials: "same-origin",
        headers: { "Content-Type": "application/json", "X-WP-Nonce": E.nonce },
        body: JSON.stringify({ route: E.route, texte: [...texte.values()], fotos: FOTOS })
      });
      const j = await r.json().catch(() => ({}));
      if (!r.ok) {
        throw new Error(r.status === 401 || r.status === 403
          ? "Sie sind nicht mehr angemeldet. Bitte melden Sie sich in einem neuen Tab bei WordPress an und klicken Sie dann hier noch einmal auf „Speichern“."
          : (j.message || "Das Speichern hat nicht geklappt. Bitte versuchen Sie es noch einmal."));
      }
      fertig.forEach(el => {
        const s = STATE.get(el), v = wert(el), o = s.orig != null ? s.orig : s.start;
        if (norm(v.h) === norm(o) && !v.n.length && !v.aus) { s.orig = null; s.over = ""; }
        else { s.orig = o; s.over = s.scope; }
        s.startSig = sig(v); s.changed = false;
        [el, ...zusatz(el)].forEach(x => x.classList.remove("ode-neu"));
      });
      Object.keys(FOTOS).forEach(k => { E.fotos[k].eigen = !!FOTOS[k]; delete FOTOS[k]; });
      D.querySelectorAll("img[data-foto].ode-neu").forEach(x => x.classList.remove("ode-neu"));
      gespeichert = true;
      zeige("Gespeichert. Die Änderungen sind jetzt online.");
    } catch (err) {
      zeige(esc(err.message), { fehler: true, bleibt: true });
    }
    update();
  }
  bar.addEventListener("click", e => {
    const b = e.target.closest("button"); if (!b) return;
    if (b.dataset.b === "speichern") speichern();
    if (b.dataset.b === "verwerfen" && confirm("Alle noch nicht gespeicherten Änderungen verwerfen?")) { verlassen = true; location.reload(); }
    if (b.dataset.b === "fertig") {
      if (offen() && !confirm("Sie haben Änderungen, die noch nicht gespeichert sind. Ohne Speichern beenden?")) return;
      verlassen = true; location.href = E.ende;
    }
    if (b.dataset.b === "hilfe") hilfe();
  });
  addEventListener("beforeunload", e => { if (offen() && !verlassen) { e.preventDefault(); e.returnValue = ""; } });

  /* ---------- Hilfe ---------- */
  function hilfe() {
    const h = ui("ode-help", `<div class="ode-help-in" role="dialog" aria-modal="true" aria-label="So bearbeiten Sie diese Seite">
      <b class="ode-h">So bearbeiten Sie diese Seite</b>
      <ul>
        <li><b>Text ändern:</b> Text anklicken und lostippen. Gelb umrandet heißt: wird gerade bearbeitet.</li>
        <li><b>Gestalten:</b> Wörter markieren, dann in der kleinen Leiste <b>B</b> (fett), <i>I</i> (kursiv), <b>Größe</b>, <b>Gelb</b> oder <b>Link</b>. Ohne Markierung gilt es für den ganzen Text.</li>
        <li><b>Enter</b> beginnt in Absätzen und Listen einen neuen Absatz bzw. Punkt, in Überschriften beendet es die Eingabe. <b>Umschalt + Enter</b> macht einen Zeilenumbruch, <b>Esc</b> nimmt die Eingabe zurück.</li>
        <li><b>Ausblenden</b> nimmt einen Absatz oder Listenpunkt von der Seite, ohne ihn zu löschen. <b>Einblenden</b> holt ihn zurück.</li>
        <li><b>Foto austauschen:</b> am Foto oben rechts auf „Foto austauschen“ klicken und ein Bild aus der Mediathek wählen oder hochladen.</li>
        <li><b>Orange gestrichelt</b> heißt: geändert, aber noch nicht gespeichert. Erst <b>Speichern</b> macht es öffentlich.</li>
        <li>Steht ein Text an mehreren Stellen, wählen Sie <b>Überall ändern</b> oder <b>Nur hier</b>.</li>
        <li><b>Impressum und Datenschutz</b> öffnen Sie ganz unten auf der Seite und bearbeiten sie genauso.</li>
        <li>Die Seite zeigt sich beim Bearbeiten ohne Bewegungseffekte, damit alles gut erreichbar ist. Für Besucher bleibt alles wie gewohnt.</li>
      </ul>
      <p>Jede Änderung lässt sich unter <a href="${esc(E.uebersicht)}">Website → Geänderte Texte</a> rückgängig machen.</p>
      <button type="button" class="ode-b ode-primary">Verstanden</button></div>`);
    const zu = () => { h.remove(); try { localStorage.setItem("odeHilfe", "1"); } catch (_) {} };
    h.querySelector("button").addEventListener("click", zu);
    h.addEventListener("click", e => { if (e.target === h) zu(); });
    h.addEventListener("keydown", e => { if (e.key === "Escape") { e.stopPropagation(); zu(); } });
    h.querySelector("button").focus();
  }

  /* ---------- Start ---------- */
  let raf = 0;
  const neu = () => { if (raf) return; raf = requestAnimationFrame(() => { raf = 0; platz(); fotoPlatz(); }); };
  addEventListener("scroll", neu, { passive: true, capture: true });   // auch das Karussell
  addEventListener("resize", neu);
  addEventListener("load", neu);
  addEventListener("hashchange", () => setTimeout(neu, 30));
  if (window.ResizeObserver) new ResizeObserver(neu).observe(D.body);
  setInterval(fotoPlatz, 1500);
  fotoPlatz();
  update();
  let gesehen = false;
  try { gesehen = !!localStorage.getItem("odeHilfe"); } catch (_) {}
  if (!gesehen) setTimeout(hilfe, 400);
})();
