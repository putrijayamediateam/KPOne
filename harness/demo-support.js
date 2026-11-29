// Minimal stand-in for the demo's dc runtime (not the real one): bindings, sc-for, sc-if, dc-import, helmet.
(function () {
  const cache = {};
  async function loadPage(name) {
    if (cache[name]) return cache[name];
    const html = await (await fetch(name + '.dc.html')).text();
    const doc = new DOMParser().parseFromString(html, 'text/html');
    return (cache[name] = { doc });
  }
  class DCLogic {
    constructor(props) { this.props = props || {}; this.state = null; this._r = null; }
    setState(s) { this.state = s; this._r && this._r(); }
  }
  window.DCLogic = DCLogic;
  const ev = (expr, scope) => { try { return new Function('s', 'with(s){return (' + expr + ')}')(scope); } catch (e) { return undefined; } };
  const single = v => { const m = /^\s*\{\{([\s\S]+?)\}\}\s*$/.exec(v); return m ? m[1] : null; };
  const interp = (v, scope) => v.replace(/\{\{([\s\S]+?)\}\}/g, (_, e) => { const r = ev(e, scope); return r == null ? '' : String(r); });
  function makeComp(doc, props) {
    const sc = doc.querySelector('script[data-dc-script]');
    const dp = JSON.parse(sc.getAttribute('data-props') || '{}'); const p = {};
    Object.keys(dp).forEach(k => { if (k[0] !== '$' && dp[k] && 'default' in dp[k]) p[k] = dp[k].default; });
    Object.assign(p, props);
    const C = new Function('DCLogic', sc.textContent + '\nreturn Component;')(DCLogic);
    return new C(p);
  }
  async function build(node, scope, out) {
    if (node.nodeType === 3) { out.appendChild(document.createTextNode(interp(node.nodeValue, scope))); return; }
    if (node.nodeType !== 1) return;
    const tag = node.tagName.toLowerCase();
    if (tag === 'helmet') { node.childNodes.forEach(n => { if (n.nodeType === 1) document.head.appendChild(n.cloneNode(true)); }); return; }
    if (tag === 'sc-if') { const e = single(node.getAttribute('value') || ''); const v = e ? ev(e, scope) : node.getAttribute('value'); if (v && v !== 'false') for (const c of node.childNodes) await build(c, scope, out); return; }
    if (tag === 'sc-for') {
      const e = single(node.getAttribute('list')); const list = ev(e, scope) || []; const as = node.getAttribute('as');
      for (let i = 0; i < list.length; i++) { const s2 = Object.create(scope); s2[as] = list[i]; s2.index = i; for (const c of node.childNodes) await build(c, s2, out); }
      return;
    }
    if (tag === 'dc-import') {
      const props = {}; for (const a of node.attributes) { if (a.name.startsWith('hint') || a.name === 'name' || a.name === 'page') continue; const e = single(a.value); props[a.name.replace(/-(\w)/g, (_, c) => c.toUpperCase())] = e ? ev(e, scope) : a.value; props[a.name] = props[a.name.replace(/-(\w)/g, (_, c) => c.toUpperCase())]; }
      const { doc } = await loadPage(node.getAttribute('name'));
      const comp = makeComp(doc, props); const host = document.createElement('div'); host.style.display = 'contents'; out.appendChild(host);
      const draw = async () => { const vals = Object.assign({}, comp.renderVals ? comp.renderVals() : {}); const frag = document.createDocumentFragment(); const root = doc.querySelector('x-dc'); for (const c of root.childNodes) await build(c, vals, frag); host.replaceChildren(frag); };
      comp._r = draw; await draw(); return;
    }
    const el = document.createElement(tag === 'x-dc' ? 'div' : tag);
    for (const a of node.attributes) {
      if (a.name.startsWith('hint-')) continue;
      const e = single(a.value);
      if (/^on[a-z]/i.test(a.name) && e) { const f = ev(e, scope); if (typeof f === 'function') el.addEventListener(a.name.slice(2).toLowerCase(), f); continue; }
      const v = e ? ev(e, scope) : interp(a.value, scope);
      if (a.name === 'value' && tag === 'input') el.setAttribute('value', v == null ? '' : v); else if (v != null) el.setAttribute(a.name, String(v));
    }
    for (const c of node.childNodes) await build(c, scope, el);
    out.appendChild(el);
  }
  window.addEventListener('DOMContentLoaded', async () => {
    const root = document.querySelector('x-dc'); const doc = document;
    const comp = makeComp(doc, {}); const host = document.createElement('div'); host.id = 'dc-host'; root.after(host); root.style.display = 'none';
    const draw = async () => { const vals = comp.renderVals(); const frag = document.createDocumentFragment(); for (const c of root.childNodes) await build(c, vals, frag); host.replaceChildren(frag); };
    comp._r = draw; await draw(); document.title += ' ';
  });
})();
