# Inventory Management

A Laravel 13 application for exact stock quantities and individually tagged equipment. Blade, Tailwind CSS and small JavaScript behaviours provide the interface; MariaDB/MySQL stores operational data. Login is required throughout. Administrators maintain records and record operations; viewers inspect data, history and printable reports/labels. There is no public registration.

## Implemented workflows

- Categories, Items and Locations: create/edit, search, filters and pagination.
- Equipment registration, custody assignments/returns, physical transfers, repairs, retirement and disposal.
- Exact receiving, issuing, reasoned corrections, per-location minimums, physical counts and linked stock transfers.
- **Stocktakes:** count several existing positions at one location, leave blank positions uncounted, review discrepancies together and confirm one atomic session. Completed sessions retain their observations and a printable report.
- **Replace equipment:** select an available unit of the same asset Item, review the recipient and both destinations, then atomically return/repair the faulty unit and transfer/assign the spare. A permanent replacement record links both identities and underlying history.
- **Asset labels:** Print asset label on an equipment record, or select equipment rows and Print selected labels. A4 print CSS includes asset tag, item, brand/model and optional serial. No scanner, barcode package or physical-print guarantee is implied.
- **Operational dashboard:** actionable low-stock, never-counted, maintenance and spare queues, plus recent stocktakes, replacements and movements. Counts use actual records, with no forecasts or mixed-unit quantity totals.

## Delete, Archive and bulk cleanup

Categories, Items, Locations and Equipment have administrator **Actions** columns with View, supported Edit, Archive/Restore and Delete in a stable Actions area. Delete always opens a review: unused records can be deleted normally; used records show their dependencies and supported alternatives. Ordinary deletion never erases operational history.

A compact toolbar shows one selected count, a select-all-displayed checkbox and Delete, Archive, Restore and Clear selection. Accessible row checkboxes have no repeated visible labels. Bulk actions review up to 100 records of one type. Typed CONFIRM completes the exact selection. Mixed eligibility makes no changes; changed records/dependencies are rechecked under locks and the whole operation rolls back on failure. Selection does not extend silently to other pages. Sealed confirmations bind the user, database, action and reviewed records, expire after 30 minutes and use a persistent replay ledger. Reusing a completed confirmation cannot repeat an archive after restoration or a destructive clear after sample restoration.

Archive controls visibility, independently of retirement/disposal. Assigned equipment cannot be archived. Positive stock, live dependent equipment and active sub-locations prevent inappropriate parent archiving. Restoration requires archived parents to be restored first and preserves active/status flags. Brand/model/serial edits cannot change equipment identity, location or lifecycle state.

Ordinary operations preserve working audit records. The explicitly enabled local maintenance path below is only for deliberately removing fictional experiments. Correct a mistaken movement using **Item → Record correction** with a reason; supersede an incorrect count with an honest new count/stocktake. Return an incorrect current custody assignment and record the correct one. Do not rewrite stock types/units after history exists. For wrongly classified PCs, verify the actual units, register them under a new asset Item, record a documented signed correction removing the erroneous stock representation, then archive the zero-stock legacy Item. Do not falsely report that the physical PCs disappeared.

## Local developer cleanup (disabled by default)

For fictional experiments on your own machine only. **No setup command clears existing data.** As an administrator, open **Account menu → Local maintenance**. The page identifies the actual database/server and explains enablement. Do not enable this on a deployed/company environment.

1. Set `INVENTORY_LOCAL_MAINTENANCE=true` in your private local environment (`APP_ENV=local`). If configuration was cached, run `php artisan config:clear` and restart a long-running local server.
2. Run `php artisan app:enable-local-maintenance` interactively. Check the displayed server/database, then type its exact name. This creates a private, encrypted eight-hour grant in ignored storage; it changes no database records. Only the local loopback server on this machine, the verified connection and `inventory_management` (or marked `inventory_demo`) are permitted. Remote servers, other database names and production environment are refused.
3. For one or several records: select up to 100 rows of the same type in Categories, Items, Locations or Equipment → **Delete** → **Delete permanently with related data**. Review names, grouped counts, replacement counterparts and stocktake effects; optionally **Download affected data**. Type `PURGE inventory_management` (or `PURGE inventory_demo`) and accept permanent history removal, then confirm.
4. To clear the workspace: **Local maintenance → Clear all inventory data → Review deletion scope**. Type the exact displayed database name, acknowledge removal of all listed history, then confirm. Accounts, schema, migrations, login and the replay ledger remain. No migration reset, TRUNCATE or foreign-key disabling is used.
5. Turn maintenance off by setting the flag to false (clear cached configuration/restart if applicable) or deleting `storage/app/private/local-maintenance.grant`. An expired grant blocks writes while the flag remains on; renew or disable it.

Category purges expand to their items; Item purges include equipment and stock history across locations. Equipment purges remove its activity, custody, submission keys and replacement links, preserving the other unit's custody/status. Shared stocktakes keep surviving lines and derive their displayed totals from them; empty headers are removed.

Location purges include descendants and any equipment with current **or historical** references to those locations. For stock items touching that subtree, **all positions, counts, transfers and movements across every location are reset**, while unselected Item definitions remain. This broad scope prevents leaving one transfer side or an inconsistent later balance; review it carefully before confirming. It can affect records outside the selection.

Confirmations expire after 30 minutes, bind the user/server/grant and fingerprint all operational records. Changes require a new preview. Transactions, restrictive foreign keys, a MariaDB advisory mutex shared by HTTP writes and retained operation results protect atomicity, stale previews and repeat submissions. Stop other application instances, independent CLI jobs and SQL editors first: those writers do not take the HTTP mutex. Close old operational forms after purging; intentionally removed stock/equipment history also removes its submission keys.

The optional affected-data JSON contains no user/password/session tables. It is a data snapshot, **not a complete restorable backup**; keep it privately and use a full local database backup when needed. Export is capped at 50,000 rows. This maintenance implementation is intended for small local prototypes, uses a whole-workspace fingerprint and does not support remote/container-hosted database identity matching. No maintenance flag or grant has been enabled on the real working database during verification.

## Fresh local clone

Use your own computer and database server; never point a clone at another developer's operational Inventory or Helpdesk database.

Requirements: 64-bit PHP 8.4, Composer 2, required Laravel extensions, PDO MySQL for the application and PDO SQLite for tests; Node.js 22.12+ supported by locked Vite, npm and MariaDB/MySQL with InnoDB. Development uses MariaDB 10.4. Install lockfile versions, not dependency updates.

```powershell
git clone https://github.com/yenpish/Inventory-Management.git inventory-management
cd inventory-management
composer install
Copy-Item .env.example .env
php artisan key:generate --no-interaction
npm ci
```

Create an empty `inventory_management` database on **your own server**. Configure private `.env` values: `APP_ENV=local`, `APP_NAME="Inventory Management"`, matching `APP_URL`, `DB_CONNECTION=mysql`, own host/port/user/password and `DB_DATABASE=inventory_management`. Administrator provisioning deliberately checks this database name. Keep the unique application key private, `SESSION_DOMAIN=null` for host-only cookies and separate cookies/keys from other applications. Resolve any `DB_URL` override before migrating. Do not copy another person's `.env`, accounts or company data.

Verify the target first:

```shell
php artisan config:clear
php artisan config:show database.default
php artisan config:show database.connections.mysql.host
php artisan config:show database.connections.mysql.port
php artisan config:show database.connections.mysql.database
php artisan migrate:status --no-interaction
```

After confirming your own server/database:

```shell
php artisan migrate --no-interaction
php artisan app:create-admin
npm run build
php artisan test --compact
php artisan serve
```

The administrator command prompts privately for credentials, with no default password. Passwords require at least 12 characters, mixed case, a number and symbol, with a 72-byte bcrypt limit. `php artisan app:promote-admin` promotes an existing account after confirmation. Existing ordinary accounts remain viewers. There is no account-management or password-reset UI.

Use Artisan's printed address, or a separately configured Herd site matching APP_URL. Keep the database running: sessions/cache default to database storage. The compiled build is enough to run; `npm run dev` is optional. Do not use setup/reset shortcuts that regenerate keys or migrate before target verification. Never use fresh/reset/rollback to upgrade working Inventory.

## Existing installations and migrations

Three additive migrations support this update:

- `2026_11_26_135843_create_record_operations_table`: durable confirmation/replay results.
- `2026_11_26_141625_create_stocktake_sessions`: stocktake headers and observation links.
- `2026_11_26_142536_create_equipment_replacements_table`: cross-unit handover associations.

No applied migration was rewritten. Verify your active server/database, review migrate:status and use normal migrate before opening the updated application. These tables were verified on fresh isolated SQLite and disposable MariaDB installations. The working server was offline during this update, so its new migrations were deliberately left pending. Working records/accounts were not altered. Some earlier UTC/history migrations are forward-only; rollback is not an upgrade strategy.

## Isolated demo workspace

In your local project, `php artisan app:demo --account` prepares only the marked `inventory_demo` database and privately sets your chosen login. It does not edit `.env` or seed working Inventory. An unknown random initial password prevents a shared default login. Existing demo activity is preserved on repeat setup. Use the separate-terminal connection/session/cache settings in [DEMO_WALKTHROUGH.md](docs/DEMO_WALKTHROUGH.md).

The demo-only sidebar **Demo data controls** provides:

- **Clear demo data**: typed DEMO confirmation removes fictional catalogue, balances, stock/equipment history, stocktakes and replacements while retaining schema, users, login and the replay ledger.
- **Restore sample demo**: restores the documented fictional scenario into an empty workspace without replacing accounts.
- **Selective cleanup**: select Items or Equipment and review all affected history before typed confirmation. Item deletion removes both transfer sides. Selected asset Items also remove their registrations/history. Shared stocktakes retain other items' observations; empty session headers are removed. Linked replacement records are removed when a selected device is removed, while unselected devices and their custody remain intact.

Every control checks local environment, the actual selected database, fixed demo connection and marker. HTTP writes in this demo are serialised with the marker lock so another request cannot add records between cleanup checks and deletion. Stale previews are rejected. Raw SQL and independently running CLI writers bypass that HTTP mutex: do not run them alongside demo cleanup. These demo controls remain independent of the separately enabled local maintenance path below.

The old CLI `app:demo --reset --account` remains a separate, explicitly confirmed rebuild of only the fixed marked demo database; it replaces the demo account too. Prefer UI Clear/Restore for experiments. This command cannot reset working Inventory or Helpdesk.

## Data integrity and limits

Quantities use DECIMAL(18,4): up to 14 integer and four fractional digits. Accept plain decimal strings or integers; floats, exponents, excessive precision, zero movement changes and overflow are rejected. StockManager uses scaled integer arithmetic and transactions with row locks and bounded deadlock retries. Item locking also serialises first receipts before a balance row exists. Issues cannot create negative balances. Display trimming uses decimal strings, not floats.

Stocktake entries reuse StockManager counts. One session supports up to 200 submitted positions; blank counts stay uncounted, zero is a real observation and minimums remain unchanged. A changed reviewed quantity/minimum or invalid item/location aborts the whole session. There are no saved drafts, offline counts or automatic consumption tracking.

Replacement supports an assigned faulty unit and an available spare of the same asset Item. Recipient identity is taken from the reviewed current assignment, never silently substituted. Both units are locked in ID order and all nested actions roll back together. Blank destinations mean keep physical location; no transfer is invented. This is not purchasing, warranty/vendor management or an approval workflow.

All stored operational dates use UTC DATETIME, with connection session timezone +00:00. Display uses Asia/Kuala_Lumpur. Dates have second precision; same-second timeline ordering is stable for display, not subsecond evidence. Historical names mostly resolve through current related catalogue records. Direct SQL, bulk updates, suppressed model events and privileged database users can bypass model protections; this is not a tamper-proof compliance log. A new submission key means new intent. Ordinary catalogue metadata uses last-write-wins updates; no new concurrent hierarchy-edit guarantee is claimed.

Labels use browser printing, A4/two columns, 10mm page margins and compact text. Check print scale against your own paper/label stock. No physical printing or attachment was performed by the application review.

Authentication uses normal web sessions/CSRF, login throttling, generic failure messages and session regeneration. POST logout invalidates the session and CSRF state. Protected views are private/no-store. For deployment use HTTPS, APP_ENV=production and APP_DEBUG=false; secure cookies default on in production. This work does not deploy anything.

## Tests and engine verification

```shell
php artisan test --compact
vendor/bin/pint --dirty --format agent
npm run build
git diff --check
```

Normal tests are forced to SQLite memory with working connections removed. They create fictional fixtures only. SQLite does not verify InnoDB locking or exact MariaDB decimal storage. Opt-in root-level tests cover those separately:

- `tests/MariaDbStockTest.php`: `M2_MARIADB_VERIFY=1`, random disposable DB; timestamp conversion, decimal boundaries, rollback, first receipts and competing issues.
- `tests/MariaDbEquipmentConcurrencyTest.php`: `M3_MARIADB_CONCURRENCY=1`, random disposable DB; custody/replays and actual lock waits.
- `tests/InventoryWorkflowMariaDbTest.php`: `INVENTORY_WORKFLOW_MARIADB=1`, random disposable DB; linked transfers, counts and lifecycle conflicts.
- `tests/RecordCleanupMariaDbTest.php`: `INVENTORY_DEMO_CLEANUP_VERIFY=1`, **separately initialised temporary MariaDB on port 3311 only**, datadir containing `inventory-cleanup-maria-<32 hex>` and marked inventory_demo. Prepare that disposable instance using your local MariaDB tools and app:demo on that test port. It refuses the ordinary server and checks real cleanup, marker/environment denial, clear replay, stale stocktake and a concurrently claimed spare with different administrators. `INVENTORY_CLEANUP_BROWSER=1` additionally serves the isolated instance on port 8010 for a bounded manual browser review.

Run lock-observation suites sequentially on one server; simultaneous engine suites can interfere with lock-observation timing. Test-server database-creation/diagnostic privileges are needed. Never substitute a working database. Dispose of only the verified temporary instance after testing. The tests do not embed real credentials.

See [the study guide](docs/INVENTORY_STUDY_GUIDE.md), [code map](docs/INVENTORY_CODE_MAP.md) and [demo walkthrough](docs/DEMO_WALKTHROUGH.md). The latest learning-source text export is generated separately and excludes environment files, dependencies, runtime data and generated assets.

## Licence

Built on Laravel, distributed under the MIT licence.

`tests/LocalMaintenanceMariaDbTest.php` is opt-in with `INVENTORY_LOCAL_CLEANUP_VERIFY=1` and `DB_PORT=3311`. It verifies the separately initialised `inventory-cleanup-maria-<32 hex>` datadir before creating a temporary **inventory_management** on that disposable server; it refuses an existing database or grant. It tests actual local identity, expired grants, foreign keys, a waiting stale purge, clear/replay and preserved accounts. `INVENTORY_LOCAL_CLEANUP_BROWSER=1` exposes that temporary workspace on port 8010 for bounded browser checks and asserts every inventory table is empty afterwards. Never direct it at the ordinary server.
