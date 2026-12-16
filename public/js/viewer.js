// RedLine review viewer: PDF.js renders each page to a canvas; markups live in an SVG overlay whose
// coordinates are page-relative (0..1), so they line up at any zoom. The item list in the side panel
// carries every markup as text, so the whole review can be read and answered without the drawing.
import * as pdfjsLib from '../vendor/pdfjs/pdf.min.mjs';

const cfg = JSON.parse(document.getElementById('viewer-data').textContent);
const VENDOR = new URL('../vendor/pdfjs/', import.meta.url).href;
pdfjsLib.GlobalWorkerOptions.workerSrc = VENDOR + 'pdf.worker.min.mjs';

const PENS = {
  red: { label: 'Add', name: 'Red' },
  yellow: { label: 'Delete', name: 'Yellow' },
  blue: { label: 'Comment', name: 'Blue' },
};
const TOOLS = { pen: 'Freehand', cloud: 'Revision cloud', arrow: 'Arrow', rect: 'Rectangle', pin: 'Pin' };
const SVGNS = 'http://www.w3.org/2000/svg';

const pagesEl = document.getElementById('pages');
const panel = document.getElementById('panel');
const live = document.getElementById('live');
const zoomLabel = document.getElementById('zoom-label');
const dlg = document.getElementById('note-dlg');

let state = null;
let docId = null;
let pdfDoc = null;
let pages = [];
let scale = 1;
let fitMode = true;
let tool = 'select';
let pen = 'red';
let penSeen = false;      // once a stylus is used, fingers pan and only the stylus draws
let drawing = null;
let selectedId = null;
let observer = null;

// ---------------------------------------------------------------- helpers
const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
function el(tag, attrs = {}, text) {
  const e = document.createElement(tag);
  for (const [k, v] of Object.entries(attrs)) e.setAttribute(k, v);
  if (text !== undefined) e.textContent = text;
  return e;
}
function svgEl(tag, attrs = {}) {
  const e = document.createElementNS(SVGNS, tag);
  for (const [k, v] of Object.entries(attrs)) e.setAttribute(k, v);
  return e;
}
function announce(msg) {
  live.textContent = '';
  setTimeout(() => { live.textContent = msg; }, 30);
}
function showError(err) {
  announce(err.message);
  window.alert(err.message);
}
async function api(path, body) {
  const opts = body === undefined
    ? { headers: { Accept: 'application/json' } }
    : { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': cfg.csrf }, body: JSON.stringify(body) };
  const res = await fetch(cfg.api + path, { credentials: 'same-origin', ...opts });
  let data;
  try { data = await res.json(); } catch { data = { error: 'The server sent an unexpected response.' }; }
  if (!res.ok) throw new Error(data.error || 'Request failed');
  return data;
}
function allMarkups() {
  return state.reviews.flatMap((r) => r.markups.map((m) => ({ ...m, review: r })));
}
function myReview() { return state.reviews.find((r) => r.mine) || null; }
function itemLabel(m) {
  return (state.reviews.length > 1 ? m.review.initials + '-' : '#') + m.number;
}

// ---------------------------------------------------------------- PDF loading and layout
async function loadDocument() {
  const d = state.documents.find((x) => x.id === docId);
  const dl = document.getElementById('download-link');
  if (dl) dl.href = d.url + '?download=1';
  pagesEl.replaceChildren(el('p', { class: 'v-loading' }, 'Loading drawing…'));
  if (observer) observer.disconnect();
  try {
    pdfDoc = await pdfjsLib.getDocument({
      url: d.url, withCredentials: true, isEvalSupported: false,
      cMapUrl: VENDOR + 'cmaps/', cMapPacked: true,
      standardFontDataUrl: VENDOR + 'standard_fonts/', wasmUrl: VENDOR + 'wasm/',
    }).promise;
  } catch (e) {
    pagesEl.replaceChildren(el('p', { class: 'notice' }, 'This PDF could not be displayed. Use “Download original PDF” to open it.'));
    console.error(e);
    return;
  }
  pages = [];
  pagesEl.replaceChildren();
  for (let n = 1; n <= pdfDoc.numPages; n++) {
    const page = await pdfDoc.getPage(n);
    const vp = page.getViewport({ scale: 1 });
    const holder = el('section', { class: 'page-holder', 'aria-label': `Page ${n} of ${pdfDoc.numPages}`, id: `page-${n}` });
    const label = el('p', { class: 'page-label' }, `Page ${n} of ${pdfDoc.numPages}`);
    const wrap = el('div', { class: 'page' });
    const canvas = el('canvas', { 'aria-hidden': 'true' });
    const svg = svgEl('svg', { class: 'overlay', viewBox: `0 0 ${vp.width} ${vp.height}`, preserveAspectRatio: 'none', 'aria-hidden': 'true', focusable: 'false' });
    wrap.append(canvas, svg);
    holder.append(label, wrap);
    pagesEl.append(holder);
    const pg = { num: n, page, holder, wrap, canvas, svg, W: vp.width, H: vp.height, renderedAt: 0, task: null };
    pages.push(pg);
    attachDrawing(pg);
  }
  observer = new IntersectionObserver((entries) => {
    for (const en of entries) if (en.isIntersecting) renderPage(pages.find((p) => p.holder === en.target));
  }, { root: pagesEl, rootMargin: '400px' });
  pages.forEach((p) => observer.observe(p.holder));
  if (fitMode) fitWidth(); else layout();
}

function fitWidth() {
  if (!pages.length) return;
  const avail = Math.max(200, pagesEl.clientWidth - 32);
  const maxW = Math.max(...pages.map((p) => p.W));
  scale = avail / maxW;
  layout();
}

function layout() {
  const ratio = pagesEl.scrollHeight ? pagesEl.scrollTop / pagesEl.scrollHeight : 0;
  for (const pg of pages) {
    pg.wrap.style.width = `${Math.round(pg.W * scale)}px`;
    pg.wrap.style.height = `${Math.round(pg.H * scale)}px`;
    pg.renderedAt = 0;
  }
  zoomLabel.textContent = `${Math.round(scale * 100)}%`;
  pagesEl.scrollTop = ratio * pagesEl.scrollHeight;
  drawAllMarkups();
  // render whatever is visible now; the observer handles the rest while scrolling
  const top = pagesEl.getBoundingClientRect();
  for (const pg of pages) {
    const r = pg.holder.getBoundingClientRect();
    if (r.bottom > top.top - 400 && r.top < top.bottom + 400) renderPage(pg);
  }
}

async function renderPage(pg) {
  if (!pg || pg.renderedAt === scale) return;
  pg.renderedAt = scale;
  const dpr = Math.min(window.devicePixelRatio || 1, 2);
  // keep the canvas under ~16 megapixels so large-format sheets don't exhaust memory
  const s = Math.min(scale * dpr, Math.sqrt(16e6 / (pg.W * pg.H)));
  const vp = pg.page.getViewport({ scale: s });
  if (pg.task) pg.task.cancel();
  pg.canvas.width = Math.floor(vp.width);
  pg.canvas.height = Math.floor(vp.height);
  pg.task = pg.page.render({ canvas: pg.canvas, canvasContext: pg.canvas.getContext('2d'), viewport: vp });
  try { await pg.task.promise; } catch (e) { if (e?.name !== 'RenderingCancelledException') console.error(e); }
}

// ---------------------------------------------------------------- markup drawing (SVG)
function cloudPath(x, y, w, h, r) {
  const seg = (len) => Math.max(2, Math.round(len / (2 * r)));
  let d = `M${x},${y}`;
  const edge = (x0, y0, x1, y1) => {
    const n = seg(Math.hypot(x1 - x0, y1 - y0));
    const rr = Math.hypot(x1 - x0, y1 - y0) / n / 2;
    for (let i = 1; i <= n; i++) {
      const px = x0 + ((x1 - x0) * i) / n, py = y0 + ((y1 - y0) * i) / n;
      d += ` A${rr.toFixed(2)},${rr.toFixed(2)} 0 0 1 ${px.toFixed(2)},${py.toFixed(2)}`;
    }
  };
  edge(x, y, x + w, y); edge(x + w, y, x + w, y + h); edge(x + w, y + h, x, y + h); edge(x, y + h, x, y);
  return d + ' Z';
}

function shapeEl(spec, pg) {
  const { W, H } = pg;
  const unit = 1 / scale; // SVG user units per CSS pixel
  const g = svgEl('g', { class: `mk pen-${spec.pen}${spec.status === 'closed' ? ' closed' : ''}${spec.id && spec.id === selectedId ? ' sel' : ''}` });
  if (spec.id) g.dataset.id = spec.id;
  const geo = spec.geometry;
  let anchor = [0, 0];
  switch (spec.tool) {
    case 'pen': {
      const pts = geo.points.map(([x, y]) => `${(x * W).toFixed(1)},${(y * H).toFixed(1)}`).join(' ');
      g.append(svgEl('polyline', { points: pts, class: spec.pen === 'yellow' ? 'stroke hl' : 'stroke' }));
      anchor = geo.points[0];
      break;
    }
    case 'rect':
      g.append(svgEl('rect', { x: geo.x * W, y: geo.y * H, width: geo.w * W, height: geo.h * H, class: spec.pen === 'yellow' ? 'stroke fill-hl' : 'stroke' }));
      anchor = [geo.x, geo.y];
      break;
    case 'cloud':
      g.append(svgEl('path', { d: cloudPath(geo.x * W, geo.y * H, geo.w * W, geo.h * H, unit * 9), class: spec.pen === 'yellow' ? 'stroke fill-hl' : 'stroke' }));
      anchor = [geo.x, geo.y];
      break;
    case 'arrow': {
      const x1 = geo.x1 * W, y1 = geo.y1 * H, x2 = geo.x2 * W, y2 = geo.y2 * H;
      g.append(svgEl('line', { x1, y1, x2, y2, class: 'stroke' }));
      const a = Math.atan2(y2 - y1, x2 - x1), len = unit * 14;
      const p = (da) => `${(x2 - len * Math.cos(a + da)).toFixed(1)},${(y2 - len * Math.sin(a + da)).toFixed(1)}`;
      g.append(svgEl('polygon', { points: `${x2},${y2} ${p(0.4)} ${p(-0.4)}`, class: 'head' }));
      if (spec.text) {
        // keep the note on the page: write it toward the page's interior, just above or below the tail
        const rightHalf = x1 > W / 2;
        const ty = y2 >= y1 ? y1 - unit * 8 : y1 + unit * 16;
        const t = svgEl('text', { x: x1 + (rightHalf ? unit * 4 : -unit * 4), y: ty, 'text-anchor': rightHalf ? 'end' : 'start', 'font-size': unit * 13, class: 'callout' });
        t.textContent = spec.text.length > 48 ? spec.text.slice(0, 47) + '…' : spec.text;
        g.append(t);
      }
      anchor = [geo.x1, geo.y1];
      break;
    }
    case 'pin':
      anchor = [geo.x, geo.y];
      break;
  }
  if (spec.number) {
    const r = unit * 10;
    const cx = anchor[0] * W - (spec.tool === 'pin' ? 0 : r * 0.6), cy = anchor[1] * H - (spec.tool === 'pin' ? 0 : r * 0.6);
    g.append(svgEl('circle', { cx, cy, r, class: 'balloon' }));
    const t = svgEl('text', { x: cx, y: cy + unit * 4.5, 'text-anchor': 'middle', 'font-size': unit * 12, class: 'balloon-num' });
    t.textContent = spec.label ?? spec.number;
    g.append(t);
  }
  return g;
}

function drawAllMarkups() {
  if (!state) return;
  const list = allMarkups().filter((m) => m.document_id === docId);
  for (const pg of pages) {
    [...pg.svg.querySelectorAll('g.mk:not(.tmp)')].forEach((n) => n.remove());
    for (const m of list.filter((x) => x.page === pg.num)) {
      pg.svg.append(shapeEl({ ...m, label: itemLabel(m).replace('#', '') }, pg));
    }
  }
}

// ---------------------------------------------------------------- drawing interaction
function pointIn(e, pg) {
  const r = pg.svg.getBoundingClientRect();
  const clamp = (v) => Math.min(1, Math.max(0, v));
  return [clamp((e.clientX - r.left) / r.width), clamp((e.clientY - r.top) / r.height)];
}

function geometryOf(d) {
  const [x0, y0] = d.start, [x1, y1] = d.end ?? d.start;
  switch (d.tool) {
    case 'pen': return d.points.length >= 2 ? { points: d.points } : null;
    case 'rect': case 'cloud': {
      const g = { x: Math.min(x0, x1), y: Math.min(y0, y1), w: Math.abs(x1 - x0), h: Math.abs(y1 - y0) };
      return g.w > 0.005 && g.h > 0.005 ? g : null;
    }
    case 'arrow': return Math.hypot(x1 - x0, y1 - y0) > 0.01 ? { x1: x0, y1: y0, x2: x1, y2: y1 } : null;
    case 'pin': return { x: x0, y: y0 };
  }
  return null;
}

function updateTouchMode() {
  pagesEl.dataset.tool = tool;
  pagesEl.classList.toggle('stylus', penSeen);
}

function attachDrawing(pg) {
  const svg = pg.svg;
  svg.addEventListener('pointerdown', (e) => {
    if (e.pointerType === 'pen' && !penSeen) { penSeen = true; updateTouchMode(); }
    if (tool === 'select' || !cfg.staff) {
      const g = e.target.closest?.('g.mk');
      if (g?.dataset.id) selectItem(Number(g.dataset.id), true);
      return;
    }
    if (e.pointerType === 'touch' && penSeen) return;
    if (e.pointerType === 'mouse' && e.button !== 0) return;
    const r = myReview();
    if (r && r.released_at) { showError(new Error('You already released your review of this revision, so it can’t be changed.')); return; }
    e.preventDefault();
    svg.setPointerCapture(e.pointerId);
    const p = pointIn(e, pg);
    drawing = { pg, tool, pen, start: p, end: p, points: [p], pointerId: e.pointerId, tmp: null };
    if (tool === 'pin') { finishDrawing(); return; }
    redrawTemp();
  });
  svg.addEventListener('pointermove', (e) => {
    if (!drawing || e.pointerId !== drawing.pointerId) return;
    const p = pointIn(e, pg);
    drawing.end = p;
    if (drawing.tool === 'pen') {
      const last = drawing.points[drawing.points.length - 1];
      if (Math.hypot(p[0] - last[0], p[1] - last[1]) > 0.0015) drawing.points.push([+p[0].toFixed(5), +p[1].toFixed(5)]);
    }
    redrawTemp();
  });
  const end = (e) => { if (drawing && e.pointerId === drawing.pointerId) finishDrawing(); };
  svg.addEventListener('pointerup', end);
  svg.addEventListener('pointercancel', (e) => { if (drawing && e.pointerId === drawing.pointerId) { drawing.tmp?.remove(); drawing = null; } });
}

function redrawTemp() {
  const d = drawing;
  d.tmp?.remove();
  const geometry = d.tool === 'pen' ? { points: d.points.length > 1 ? d.points : [d.start, d.start] } : geometryOf(d) ?? null;
  if (!geometry) return;
  d.tmp = shapeEl({ tool: d.tool, pen: d.pen, geometry }, d.pg);
  d.tmp.classList.add('tmp');
  d.pg.svg.append(d.tmp);
}

async function finishDrawing() {
  const d = drawing;
  drawing = null;
  const geometry = geometryOf(d);
  if (!geometry) { d.tmp?.remove(); return; }
  const kind = `${PENS[d.pen].name} pen (${PENS[d.pen].label}), ${TOOLS[d.tool].toLowerCase()} on page ${d.pg.num}`;
  const res = await askNote({ title: 'New item', desc: kind, text: '' });
  d.tmp?.remove();
  if (!res) return;
  await createMarkup({ document_id: docId, page: d.pg.num, pen: d.pen, tool: d.tool, geometry, text: res.text });
}

async function ensureMyReview() {
  let r = myReview();
  if (!r) {
    state = await api(`/submissions/${cfg.submissionId}/review`, {});
    r = myReview();
  }
  return r;
}

async function createMarkup(body) {
  try {
    const r = await ensureMyReview();
    const out = await api(`/reviews/${r.id}/markups`, body);
    state = out.state;
    selectedId = out.id;
    drawAllMarkups();
    renderPanel();
    const m = allMarkups().find((x) => x.id === out.id);
    announce(`Item ${m ? itemLabel(m) : ''} saved.`);
  } catch (e) { showError(e); }
}

// ---------------------------------------------------------------- note dialog
function askNote({ title, desc, text, choosePage = false, choosePen = false }) {
  return new Promise((resolve) => {
    dlg.querySelector('#note-dlg-h').textContent = title;
    dlg.querySelector('#note-dlg-desc').textContent = desc || '';
    const ta = dlg.querySelector('#note-text');
    ta.value = text || '';
    const pageField = dlg.querySelector('#note-page-field');
    const penField = dlg.querySelector('#note-pen-field');
    pageField.hidden = !choosePage;
    penField.hidden = !choosePen;
    if (choosePage) { const inp = dlg.querySelector('#note-page'); inp.max = pages.length; inp.value = Math.min(Number(inp.value) || 1, pages.length); }
    if (choosePen) dlg.querySelector('#note-pen').value = pen;
    dlg.returnValue = '';
    const onClose = () => {
      dlg.removeEventListener('close', onClose);
      if (dlg.returnValue !== 'save') { resolve(null); return; }
      resolve({
        text: ta.value.trim(),
        page: Math.max(1, Math.min(pages.length, Number(dlg.querySelector('#note-page').value) || 1)),
        pen: dlg.querySelector('#note-pen').value,
      });
    };
    dlg.addEventListener('close', onClose);
    dlg.showModal();
    ta.focus();
  });
}

// ---------------------------------------------------------------- side panel
function responseBadge(m) {
  if (!m.team_response) return '';
  const cls = m.team_response === 'disagree' ? 'st-returned' : 'st-submitted';
  return `<span class="badge ${cls}">Team: ${esc(state.responses[m.team_response])}</span>`;
}

function itemHtml(m, r) {
  const me = state.me;
  const editable = r.mine && !r.released_at && me.canReview;
  const docName = state.documents.length > 1 ? ` · ${esc(state.documents.find((d) => d.id === m.document_id)?.filename)}` : '';
  const comments = m.comments.map((c) => `
      <li class="comment${c.is_staff ? ' staff' : ''}">
        <p class="meta"><strong>${esc(c.author)}</strong>${c.is_staff ? ' (reviewer)' : ''} · ${esc(c.created_at)}${c.response ? ` · <span class="badge">${esc(state.responses[c.response])}</span>` : ''}</p>
        <p>${esc(c.body).replace(/\n/g, '<br>')}</p>
      </li>`).join('');
  const canReply = me.canComment && (me.access === 'staff' || r.released_at) && !editable;
  const respSelect = me.canRespond ? `
      <div class="field">
        <label for="resp-${m.id}">Response</label>
        <select id="resp-${m.id}" name="response">
          <option value="">No change</option>
          ${Object.entries(state.responses).map(([k, v]) => `<option value="${k}"${m.team_response === k ? ' selected' : ''}>${esc(v)}</option>`).join('')}
        </select>
      </div>` : '';
  return `
    <li class="item pen-${m.pen}${m.status === 'closed' ? ' closed' : ''}${m.id === selectedId ? ' sel' : ''}" id="item-${m.id}" data-id="${m.id}" tabindex="-1">
      <div class="item-head">
        <button type="button" class="item-num pen-${m.pen}" data-act="show" aria-label="Item ${esc(itemLabel(m))}: show on the drawing, page ${m.page}">${esc(itemLabel(m))}</button>
        <span class="item-type"><span class="swatch pen-${m.pen}" aria-hidden="true"></span>${PENS[m.pen].label}</span>
        <span class="meta">${TOOLS[m.tool]} · Page ${m.page}${docName}</span>
        <span class="badge ${m.status === 'closed' ? 'st-approved' : ''}">${m.status === 'closed' ? 'Closed' : 'Open'}</span>
        ${responseBadge(m)}
      </div>
      <p class="item-text">${m.text ? esc(m.text).replace(/\n/g, '<br>') : '<span class="meta">No note.</span>'}</p>
      ${editable ? `<div class="item-actions"><button type="button" class="linklike" data-act="edit">Edit note</button> <button type="button" class="linklike danger" data-act="delete">Delete item</button></div>` : ''}
      ${comments ? `<ul class="comments" aria-label="Replies to item ${esc(itemLabel(m))}">${comments}</ul>` : ''}
      ${canReply ? `
      <form class="reply stack" data-id="${m.id}">
        ${respSelect}
        <div class="field">
          <label for="reply-${m.id}">${me.canRespond ? 'Reply to the reviewer' : 'Reply to the team'}</label>
          <textarea id="reply-${m.id}" name="body" rows="2" maxlength="4000"></textarea>
        </div>
        <div class="actions">
          <button class="btn small" type="submit">Send</button>
          ${me.access === 'staff' && r.released_at ? `<button type="button" class="btn small ghost" data-act="status">${m.status === 'closed' ? 'Reopen item' : 'Close item'}</button>` : ''}
        </div>
      </form>` : ''}
    </li>`;
}

function releaseFormHtml(r) {
  const opts = Object.entries(state.dispositions).map(([k, v]) => `<option value="${k}">${esc(v)}</option>`).join('');
  return `
    <form method="post" action="${esc(cfg.base)}reviews/${r.id}/release" class="card release stack" id="release"
          data-confirm="Release this review to the team now? You won't be able to change its items afterwards.">
      <input type="hidden" name="csrf" value="${esc(cfg.csrf)}">
      <h3>Release your review</h3>
      <div class="field">
        <label for="disposition">Disposition</label>
        <select id="disposition" name="disposition" required><option value="">Choose…</option>${opts}</select>
      </div>
      <div class="field">
        <label for="summary">Summary for the team</label>
        <textarea id="summary" name="summary" rows="3" maxlength="4000"></textarea>
      </div>
      <div class="actions"><button class="btn" type="submit">Release to team</button></div>
      <p class="hint">The team can't see your redlines until you release them.</p>
    </form>`;
}

function renderPanel() {
  const me = state.me;
  let html = '';
  const mine = myReview();
  if (me.access === 'staff' && me.canReview && !mine) {
    html += `<p class="card tip">Choose a tool and a pen color, then draw on the drawing to start your review. Each markup becomes a numbered item with a note.</p>`;
  }
  if (!state.reviews.length && me.access !== 'staff') {
    html += `<p class="card">No review has been released for this revision yet. You'll get an email when it is.</p>`;
  }
  for (const r of state.reviews) {
    const open = r.markups.filter((m) => m.status === 'open').length;
    html += `
      <section class="review-block" aria-labelledby="rv-${r.id}">
        <h3 id="rv-${r.id}">Review by ${esc(r.reviewer)}
          ${r.released_at ? `<span class="badge st-approved">Released</span>` : `<span class="badge st-draft">Draft${r.mine ? '' : ' (not visible to team)'}</span>`}</h3>
        <p class="meta">${r.markups.length} item${r.markups.length === 1 ? '' : 's'}, ${open} open${r.released_at ? ` · Released ${esc(r.released_at)}` : ''}</p>
        ${r.disposition_label ? `<p class="disposition"><strong>${esc(r.disposition_label)}</strong></p>` : ''}
        ${r.summary ? `<p class="summary">${esc(r.summary).replace(/\n/g, '<br>')}</p>` : ''}
        ${r.markups.length ? `<ol class="items" aria-label="Items in ${esc(r.reviewer)}'s review">${r.markups.map((m) => itemHtml({ ...m, review: r }, r)).join('')}</ol>` : '<p>No items yet.</p>'}
        ${r.mine && !r.released_at && me.canReview ? releaseFormHtml(r) : ''}
      </section>`;
  }
  panel.innerHTML = html;
}

function selectItem(id, fromDrawing = false) {
  selectedId = id;
  const m = allMarkups().find((x) => x.id === id);
  if (!m) return;
  const go = async () => {
    if (m.document_id !== docId) {
      docId = m.document_id;
      const sel = document.getElementById('doc-select');
      if (sel) sel.value = String(docId);
      await loadDocument();
    }
    drawAllMarkups();
    panel.querySelectorAll('.item.sel').forEach((n) => n.classList.remove('sel'));
    const li = document.getElementById(`item-${id}`);
    li?.classList.add('sel');
    if (fromDrawing) { li?.scrollIntoView({ block: 'nearest', behavior: 'smooth' }); li?.focus({ preventScroll: true }); }
    else {
      const pg = pages.find((p) => p.num === m.page);
      if (pg) {
        const g = pg.svg.querySelector(`g.mk[data-id="${id}"]`);
        const box = g?.getBoundingClientRect();
        const pr = pagesEl.getBoundingClientRect();
        if (box && box.width) pagesEl.scrollBy({ top: box.top - pr.top - pr.height / 3, left: box.left - pr.left - pr.width / 3, behavior: 'smooth' });
        else pg.holder.scrollIntoView({ behavior: 'smooth' });
      }
      announce(`Showing item ${itemLabel(m)} on page ${m.page}.`);
    }
  };
  go();
}

panel.addEventListener('click', async (e) => {
  const btn = e.target.closest('button[data-act]');
  if (!btn) return;
  const li = btn.closest('.item');
  const id = Number(li?.dataset.id);
  const m = allMarkups().find((x) => x.id === id);
  try {
    if (btn.dataset.act === 'show') selectItem(id);
    if (btn.dataset.act === 'edit') {
      const res = await askNote({ title: `Edit item ${itemLabel(m)}`, desc: `${PENS[m.pen].name} pen (${PENS[m.pen].label}), page ${m.page}`, text: m.text });
      if (res) { state = (await api(`/markups/${id}/update`, { text: res.text })).state; renderPanel(); drawAllMarkups(); announce('Note updated.'); }
    }
    if (btn.dataset.act === 'delete') {
      if (!window.confirm(`Delete item ${itemLabel(m)}? Later items are renumbered.`)) return;
      state = (await api(`/markups/${id}/delete`, {})).state;
      renderPanel(); drawAllMarkups(); announce('Item deleted.');
    }
    if (btn.dataset.act === 'status') {
      state = (await api(`/markups/${id}/status`, { status: m.status === 'closed' ? 'open' : 'closed' })).state;
      renderPanel(); drawAllMarkups();
      announce(`Item ${itemLabel(m)} ${m.status === 'closed' ? 'reopened' : 'closed'}.`);
      document.querySelector(`#item-${id} [data-act="status"]`)?.focus();
    }
  } catch (err) { showError(err); }
});

panel.addEventListener('submit', async (e) => {
  const form = e.target.closest('form.reply');
  if (!form) return; // the release form is a normal POST
  e.preventDefault();
  const id = Number(form.dataset.id);
  const body = form.elements.body.value.trim();
  const response = form.elements.response ? form.elements.response.value : '';
  try {
    state = (await api(`/markups/${id}/comments`, { body, response })).state;
    renderPanel(); drawAllMarkups();
    announce('Reply sent.');
    document.getElementById(`reply-${id}`)?.focus();
  } catch (err) { showError(err); }
});

// ---------------------------------------------------------------- toolbar
function wireToolbar() {
  document.querySelectorAll('[data-zoom]').forEach((b) => b.addEventListener('click', () => {
    const z = b.dataset.zoom;
    if (z === 'fit') { fitMode = true; fitWidth(); return; }
    fitMode = false;
    scale = Math.min(6, Math.max(0.1, z === 'in' ? scale * 1.25 : scale / 1.25));
    layout();
  }));
  document.querySelectorAll('[data-tool]').forEach((b) => b.addEventListener('click', () => {
    tool = b.dataset.tool;
    document.querySelectorAll('[data-tool]').forEach((x) => x.setAttribute('aria-pressed', String(x === b)));
    updateTouchMode();
    announce(tool === 'select' ? 'Pan and select.' : `${TOOLS[tool]} tool, ${PENS[pen].name} pen.`);
  }));
  document.querySelectorAll('[data-pen]').forEach((b) => b.addEventListener('click', () => {
    pen = b.dataset.pen;
    document.querySelectorAll('[data-pen]').forEach((x) => x.setAttribute('aria-pressed', String(x === b)));
    announce(`${PENS[pen].name} pen: ${PENS[pen].label}.`);
  }));
  document.getElementById('doc-select')?.addEventListener('change', async (e) => {
    docId = Number(e.target.value);
    await loadDocument();
  });
  document.getElementById('add-item-kbd')?.addEventListener('click', async () => {
    const r = myReview();
    if (r && r.released_at) { showError(new Error('You already released your review of this revision.')); return; }
    const res = await askNote({ title: 'Add an item', desc: 'Places a numbered pin near the top-left corner of the page you choose.', text: '', choosePage: true, choosePen: true });
    if (!res) return;
    const count = allMarkups().filter((m) => m.document_id === docId && m.page === res.page && m.tool === 'pin').length;
    await createMarkup({ document_id: docId, page: res.page, pen: res.pen, tool: 'pin', geometry: { x: 0.03, y: Math.min(0.95, 0.04 + 0.035 * count) }, text: res.text });
  });
  let t;
  window.addEventListener('resize', () => { clearTimeout(t); t = setTimeout(() => { if (fitMode) fitWidth(); }, 150); });
  updateTouchMode();
}

// ---------------------------------------------------------------- start
(async function init() {
  try {
    state = await api(`/submissions/${cfg.submissionId}`);
  } catch (e) {
    panel.textContent = e.message;
    return;
  }
  renderPanel();
  if (!state.documents.length) { pagesEl.replaceChildren(el('p', {}, 'This revision has no files.')); return; }
  docId = state.documents[0].id;
  wireToolbar();
  await loadDocument();
})();
