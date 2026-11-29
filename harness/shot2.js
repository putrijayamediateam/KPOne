const { chromium } = require('playwright');
(async () => {
  const [url, w, out, click] = process.argv.slice(2);
  const b = await chromium.launch();
  const p = await b.newPage({ viewport: { width: +w, height: 900 } });
  const errs = []; p.on('pageerror', e => errs.push(String(e).slice(0, 200)));
  await p.goto(url); await p.waitForTimeout(2500);
  if (click) { await p.getByRole('button', { name: click }).first().click(); await p.waitForTimeout(500); }
  await p.screenshot({ path: out, fullPage: true });
  console.log(errs.join('\n') || 'ok'); await b.close();
})();
