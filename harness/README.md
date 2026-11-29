# Port screenshot harness (no PHP needed)

KPOne side: copy this folder to `<repo>/.harness/` (add `.harness/` to `.git/info/exclude`), create stub files for the
Wayfinder imports under `resources/js/routes/` (see the stubs used for `@/routes`, `@/routes/profile`, ...), then
`npx vite --config .harness/vite.config.ts` (port 5199). Mock props live in `mocks/<Dir>__<Page>.json` and shared
props in `mocks/_shared.json`. `shot.js <Dir/Page> <width> <out.png> [button to click]` takes a full-page shot, `shotv.js`
a viewport shot after scrolling.

Demo side: download the demo `project/*.dc.html` files into one folder, add `demo-support.js` as `support.js` (a minimal stand-in for
the demo runtime: bindings, sc-for, sc-if, dc-import), `python3 -m http.server 5301`, then `shot2.js http://localhost:5301/<Name>.dc.html 1440 out.png`.
The demo sidebar is partial and its menu panel can open on focus: compare the content area only.
