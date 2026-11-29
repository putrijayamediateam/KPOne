const { chromium } = require('playwright');
(async () => {
  const [page, w = '1440', out, click = '', extra = ''] = process.argv.slice(2);
  const b = await chromium.launch();
  const p = await b.newPage({ viewport: { width: +w, height: 900 }, deviceScaleFactor: 1 });
  const errs = [];
  p.on('pageerror', e => errs.push(String(e).slice(0, 300)));
  p.on('console', m => { if (m.type() === 'error') errs.push(m.text().slice(0, 300)); });
  await p.goto(`http://localhost:5199/.harness/index.html?page=${encodeURIComponent(page)}${extra}`);
  await p.waitForTimeout(3500);
  if (click) { await p.getByRole('button', { name: click }).first().click(); await p.waitForTimeout(500); }
  await p.screenshot({ path: out, fullPage: true });
  console.log(errs.slice(0, 5).join('\n') || 'no errors');
  await b.close();
})();
