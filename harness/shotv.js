const { chromium } = require('playwright');
(async () => {
  const [page, w, out, click = '', scroll = '0'] = process.argv.slice(2);
  const b = await chromium.launch();
  const p = await b.newPage({ viewport: { width: +w, height: 900 } });
  await p.goto(`http://localhost:5199/.harness/index.html?page=${encodeURIComponent(page)}`);
  await p.waitForTimeout(3500);
  if (click) { await p.getByRole('button', { name: click }).first().click(); await p.waitForTimeout(500); }
  await p.evaluate(y => window.scrollTo(0, y), +scroll); await p.waitForTimeout(300);
  await p.screenshot({ path: out });
  await b.close();
})();
