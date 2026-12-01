# My day port: screenshots

- `kpone/kpone-<role>-<width>.png`: `/my-day` built from `feature/myday-port-3` (which holds ports 1 to 3), at 1440, 1366 and 390 px, for one synthetic `.test` account per role. The database was a disposable PostgreSQL 18 (`kpone_myday`, port 55491) seeded with `migrate:fresh --seed` and `KPOnePresentationSeeder`. No real `.env` was used. The database has no visits, sales, claims or roster, so most figures read 0 or a dash: these shots show the layout, not busy data.
- `demo/demo-<role>-<width>.png`: the owner's demo (`docs/demo/project` on `docs/handover-2026-12-01`, the same files as the artifact), signed in as each role through its own shell (`index.html`), at 1440 and 390 px. The demo's "ma" is KPOne's `medical_assistant`.
- No page scrolls sideways at any of the widths shot (the page's scroll width equals the viewport width).
