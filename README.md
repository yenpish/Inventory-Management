# Inventory Management

A Laravel 13 application for exact stock quantities and individually tagged equipment. Blade, Tailwind CSS and small JavaScript behaviours provide the interface. MariaDB/MySQL stores operational data. Login is required throughout. Administrators maintain records and record operations. Viewers inspect data, history and printable reports/labels. There is no public registration.

## Implemented workflows

- Categories, Items and Locations: create/edit, search, filters and pagination.
- Equipment registration, custody assignments/returns, physical transfers, repairs, retirement and disposal.
- Exact receiving, issuing, reasoned corrections, per-location minimums, physical counts and linked stock transfers.
- **Stocktakes:** count several existing positions at one location, leave blank positions uncounted, review discrepancies together and confirm one atomic session. Completed sessions retain their observations and a printable report.
- **Replace equipment:** select an available unit of the same asset Item, review the recipient and both destinations, then atomically return/repair the faulty unit and transfer/assign the spare. A permanent replacement record links both identities and underlying history.
- **Asset labels:** Print asset label on an equipment record, or select equipment rows and Print selected labels. A4 print CSS includes asset tag, item, brand/model and optional serial. Labels include locally generated SVG QR codes linking to the existing protected Equipment record. No public lookup or physical-print guarantee is implied.
- **Operational dashboard:** actionable low-stock, never-counted, maintenance and spare queues, plus recent stocktakes, replacements and movements. Counts use actual records, with no forecasts or mixed-unit quantity totals.

## Quick Find

The authenticated header's **Find** form searches Equipment tags, serials, Item names/codes and brand/model, Item codes/names, and Location codes/names, including sub-locations. Press Enter or Find, then open a result's existing detail page. No new sidebar destination or write workflow is added.

`GET /find` (`find.index`) uses `QuickFindRequest` to validate up to 100 characters, then `QuickFindController::index` runs grouped, parameter-bound Eloquent queries with eager-loaded metadata. Blank searches run no inventory queries. Results show at most ten per type, prioritise exact tags/serials/codes, and ask users to refine searches with further matches. `%`, `_` and `!` are literal search characters. Archived/inactive records retain their existing authenticated read visibility and are labelled. Recoverably deleted records and equipment with deleted parents are excluded. Blade escapes all displayed values. No schema, package, quantity, state or history changes are involved.

Repeated query whitespace is collapsed for ordinary text. A separate exact identifier fallback ignores whitespace in complete tags, serials and codes: `USE - 01` finds `USE-01`, preserving punctuation. This fallback does not expand spaced partial identifiers (`USE- 0`). Enter a complete identifier or use an ordinary partial search without inserted spaces. Saved values and uniqueness are unchanged. Stored identifier normalisation covers ASCII whitespace. Unusual stored Unicode separators are not normalised. Queries remain capped, but contain searches and normalisation can scan rows on large catalogues.

## Issue multiple items

Administrators use **Current Stock → Issue → Issue multiple items**. Choose one source location and type an item code or name in Add stock items. Matching items are visible immediately, with 10 results per page. Search covers all eligible items at the location. Select a result to add its quantity field. Added items stay in the form and removed items become selectable again. The form shows available stock and units. Stock after issue appears only for valid quantities. Reference and notes are shared and optional, as with single-item Issue. Locations load automatically. Changing location asks before clearing selected rows, quantities, reference and notes. Cancelling keeps the draft. Review the issue, then confirm. Edit keeps the draft and Cancel changes no inventory.

Up to 100 different active stock items can be issued together. Quantities use the existing exact four-decimal parser. Browser previews use integer arithmetic and are previews only. Confirmation locks Items in ID order, then the Location and its balances, rechecks eligibility and review snapshots, and calls `StockManager::issue()` for each row inside the existing operation-ledger transaction. Any failure rolls back all deductions and history. Changed stock or records require another review. No equipment, schema or dependency changes are involved.

The encrypted review expires after 30 minutes and belongs to its administrator and database target. A stable form key prevents repeated previews or confirmations from deducting twice. Reusing it with different details is rejected. Opening a new form deliberately starts a new issue. Each item has its own immutable movement, before/after quantities and audit details. The summary links to those movements in Stock History. Batch issue identifies the source, with the batch identifier and shared notes in Details. Use Tab or the arrow keys to move through matching results, and Enter or Space to select one. Adding/removing rows requires JavaScript. Ordinary single-item Issue remains available.

## Bulk receiving from CSV

Administrators use **Current Stock → Receive → Bulk receive → Review CSV → Confirm receipts**. The receipt summary links to the batch's existing Stock History. Viewers cannot open or submit this workflow. Manual Receive is unchanged.

Download the example in the upload form, or use [the five-row fictional CSV](resources/samples/stock-receipts.csv). Its codes are illustrative: replace them with your saved Item and Location codes before uploading. Required headers are `item_code,location_code,quantity`. `reference` is optional. Header order may vary. Use UTF-8, comma-separated CSV with LF/CRLF line endings and exact saved codes, including case. Standard quoted commas, doubled quotes, optional UTF-8 BOM and blank lines are supported. Limits are 100 data rows and 256 KB. Each Item/Location pair appears once. Quantities must be positive, with at most 14 whole digits and four decimal places. Asset, inactive, archived, unknown and recoverably deleted records are rejected. XLSX and other encodings must be exported to UTF-8 CSV first.

Upload/review writes no balances, movements, counts or operation-ledger records, and no preview file or temporary receipt is stored by the application. An encrypted 30-minute token binds the reviewed rows and snapshots to the administrator and database target. Confirmation locks Items and Locations in ID order, checks every stock-position snapshot, and calls `StockManager::receive()` inside one outer ledger transaction. Changed stock, minimums or parent records require a new review. Any row failure rolls the whole batch back. The existing decimal parser and balance-range calculation are shared with manual receiving.

A stable upload-form key prevents repeated upload/confirmation requests from creating another batch. Existing `ramsey/uuid` derives each movement's repeatable row key. The existing `record_operations` ledger records completion. Same-key/different-detail requests are refused. Summaries are reconstructed from actual movements, not session-only results. **Opening a new Bulk receive form deliberately starts a new batch**, even for the same file. This is not invoice/content deduplication. Uploaded files are handled only as PHP request-temporary files. No new tables, migrations or dependencies are required.

Receive Stock and Issue Stock place their alternative workflows above the form using the same secondary-button style. Back and Cancel return from each alternative to its parent Receive or Issue form. Issue retains the source location. Reviews offer an explicit choose-another-file or edit action. Completed summaries return to Current Stock and link to the recorded Stock History. Receipt review shows Ready to receive and Rows with errors, with errors beside their rows. Stock History shows Received, the supplied reference and Bulk receipt. Expand Details for the full Batch identifier. Original stored reasons and batch identifiers remain unchanged and searchable.

For a short demonstration, first prepare fictional stock Items `DEMO-PAPER`, `DEMO-TONER`, `DEMO-PENS` and Locations `DEMO-OFFICE`, `DEMO-STORE` in a verified disposable environment (or create demonstration records manually through the UI). Open Receive, then Bulk receive. Upload the example and show 5 ready to receive with no errors. Cancel to show unchanged stock, then upload and confirm. Open Stock History and retry the old confirmation to show no duplicate receipts. The example has five data rows plus its header. Nothing automatically creates those catalogue records.

`tests/BulkReceiptBrowserTest.php` is an opt-in browser fixture (`INVENTORY_BULK_RECEIPT_BROWSER=1`). It forces a randomly named temporary SQLite file and isolated session/config settings, checks unchanged stock before confirmation and exactly five new receipts after retry, then stops its temporary server and removes its files. It never uses a working MariaDB connection. SQLite tests do not verify MariaDB row-lock contention or full-range DECIMAL persistence.

## Excel and CSV reports

On **Current Stock** or **Stock History**, choose the filters, click **Apply**, then **Export → Excel (.xlsx)** or **CSV (.csv)**. Administrators and viewers can export all matching rows, including matches beyond the current page. Changing a field without applying it does not change the export. Empty results produce column headings only. Escape closes the compact export menu and returns focus to its button.

Current Stock includes recorded quantities, minimums, shortages and the last physical count. Blank minimum/count columns mean not configured/not counted. Stock History separates Transaction, Operation, Reference, Reason, Batch ID, Transfer ID and Stocktake ID. Batch markers do not appear as user reasons. Multiline notes are retained. Movement numbers match the screen, such as `#000001`. Both transfer legs remain separate. Physical-count corrections link to their actual observation/session relationships. Matching counts create no movement and remain in Count history. Archived/deleted historical references follow the normal listing rules. Both report timestamps and filenames use Asia/Kuala_Lumpur (MYT). Database dates remain UTC. Historical names resolve through current related records, as on screen.

**Excel:** OpenSpout 5.16 writes native XLSX with a frozen header, spreadsheet filters, sized columns and native MYT date/time cells. Text is explicitly typed, so codes/references retain leading zeros and formula-like content stays literal without added tabs. All quantities are exact, right-aligned **text**, including small values: DECIMAL(18,4) can exceed Excel's 15-digit numeric precision. These cells are intended for reporting, not automatic spreadsheet totals. Recorded/minimum/movement quantities retain four decimal places; shortages use exact trailing-zero trimming. Text wraps, with row heights capped at three lines; expand a row or use the formula bar to read longer contents. All text remains in the file. Reports beyond Excel's per-sheet row limit continue on another sheet with its own header and filters. Install the updated Composer lockfile; OpenSpout requires PHP 8.4 and DOM, XMLReader, libxml, filter and ZIP extensions. No reporting framework is added.

**CSV:** UTF-8 with a BOM and standard quoting preserves exact quantity strings and codes in the file. Spreadsheet applications can infer numbers and round long quantities or strip identifier zeros: import identifier and quantity columns as **Text** when exact representation matters, or use Excel export. Formula-like text receives a leading tab inside a quoted field; stored values are unchanged. This follows the viewing precautions described by [OWASP](https://community.owasp.org/attacks/CSV_Injection), but no CSV mitigation guarantees safety in every spreadsheet or after saving/reopening. These reports are for inspection, not backups or files for the Bulk receive importer.

Exports stream eager-loaded records in batches of 500 without changing inventory or taking write locks. They report live data, not a frozen database snapshot: concurrent changes can affect a long-running download. No external reporting service or background job is used.

## Labels, Location inventory and restock

QR labels use `bacon/bacon-qr-code` 3.1 (server-side SVG, PHP XMLWriter required). Run `composer install` after pulling. Each QR contains only the configured `APP_URL` plus the existing equipment ID route, without tokens or recipient data. Scanning uses normal login and the intended destination. Internal asset tags remain readable without a serial or scanner. Labels use a 30mm black/white QR with a quiet zone. Check A4 scale/margins and your printer before attachment. Status and custody changes do not change the URL. Purged IDs return 404. Archived/deleted records retain existing protected read-only behaviour.

**Local setup:** set your private `APP_URL` to your own application address before printing labels. This Herd project normally uses `http://inventory-management.test/`. Do not copy another developer's hostname into a separate environment. Labels warn when that address differs from the current site. A phone must resolve and reach the configured hostname/server over an authorised network. Local `.test` names are not automatically reachable from phones. No tunnel, firewall or public exposure has been configured. Moving to another hostname requires reprinting labels or maintaining the old internal address.

Location details → **Print inventory** shows recorded stock positions and physically located equipment, including assigned recipients and maintenance units, with a generation time in MYT. Stock retains balance references for archived/inactive Items but excludes recoverably deleted Items. Equipment follows its normal non-archived listing scope. Sub-locations are excluded, equipment stays separate from quantities, and the report changes no data. Print CSS repeats table headers and avoids splitting rows. Large reports load the full location for printing.

Dashboard → **View restock watchlist**, or Current Stock → **Below minimum**, uses active stock Items and active Locations. Each row shows `max(minimum − recorded, 0)` in its own unit and offers administrators a prefilled Receive link. Computation uses scaled decimal strings/integers, including four-place boundary cases. Storage and StockManager arithmetic are unchanged. These are threshold shortages, not purchasing recommendations. Physical counts and receipts update the watchlist immediately.

Verification-only QR decoding used temporary ZXing/resvg tools, not project dependencies. The dependency security maintenance pass updated 14 packages within their existing major versions and reduced Composer audit findings from 71 across 12 packages to zero. Both installed and locked dependencies passed the audit. Run `composer install` after pulling the updated lockfile, and rerun `composer audit` regularly for newly reported advisories. Physical printing and phone reachability remain environment checks.

## Delete and Archive

Administrators use **Delete** on Categories, Items, Locations and Equipment. One compact Cancel/Delete confirmation moves the selected records to **sidebar → Deleted Items**, without erasing history or requiring a typed word. Delete includes owned Items/equipment or a Location subtree and its current equipment. Removed records are unavailable to ordinary operations and excluded from catalogue/current-stock listings. Historical references remain readable.

Deleted Items provides search, record-type filters, pagination, individual actions and bulk selections across types. Restore recovers only the selected records. Restore active parents first, or include them in the same selection. Records archived before Delete return to Archive, with their original archive timestamp. Existing archives are never reclassified. Equipment custody/status and exact balances are retained. Restore is not a stock correction or an equipment return.

**Delete permanently** is available only in Deleted Items. It shows the exact selected scope and dependency counts, with a required irreversible-deletion acknowledgement, including related history when present. Item scope includes stock history and registered equipment. Category scope includes owned Items. Unselected replacement counterparts and surviving stocktake lines remain. Locations with outside stock/history references are blocked rather than silently deleting outside data. Mixed selections can be conservative: resolve affected Items separately before retrying the Location.

Bulk selections support up to 100 records. Confirmations bind actor/database/expiry, lock records, verify the reviewed workspace and record completed results for safe retries. Concurrent or unrelated inventory changes may require reopening the confirmation. Archive and Restore use ordinary confirmations without a typed word, subject to existing operational restrictions. Retirement/disposal remain equipment lifecycle actions. Truly purged data cannot be restored.

**Return for repair** opens a read-only form while custody remains Assigned. Final submission atomically returns the original assignment and records repair/Maintenance with any selected physical destination. An encrypted actor/database/expiry-bound form token snapshots the unit and assignment. Confirmation locks and rechecks both. The existing operation ledger rejects changed-details retries and safely replays completed requests, including after a later assignment cycle. Invalid or stale input and downstream failures leave no partial return. Ordinary **Return equipment** opens a read-only confirmation showing the unit, recipient and physical location. Cancel or Back leaves custody unchanged. Only **Confirm return** submits the CSRF-protected, replay-safe return. Replace equipment remains the separate linked spare handover. Legacy `next=repair` return submissions are rejected without writes. Existing historical premature returns are not rewritten.

New Equipment registrations append a Registered event with the authenticated actor, initial state and location in the same transaction. Older records are not backfilled: their saved creation date remains visible, without an invented registering user. Equipment details group identity, secondary record controls and the label utility above state-appropriate operational actions and Activity.

Confirmation Cancel returns to the originating record or listing using validated internal context. Listing search/filter parameters are retained. Successful changes return to a listing, since a deleted record is no longer an operational destination. Empty lists omit bulk selection. Filtered Equipment results say No matching equipment.

## Navigation and detail pages

The sidebar is the primary navigation: Dashboard, Catalogue (Items, Categories, Locations), Equipment (Equipment, Replacements), and Stock (Current Stock, Stock History, Stocktakes). Administrator-only **Deleted Items** sits at the bottom, immediately above Collapse sidebar. It is absent from Account settings. Expanded/collapsed layouts, keyboard tooltips and mobile drawer remain.

Current Stock shows balances with Receive, Issue, Transfer and **Count stock** actions. Stock History shows movements. **Stocktakes → Count stock** is the normal starting point for one or several items at a location: enter physical quantities, leave other items blank, review discrepancies and confirm. Each completed session has a report. **Count history** lists all individual observations, including observations within sessions. It has one compact back link to Stocktakes and no competing start buttons.

**Current Stock → Set minimum**, or **Set minimum / Edit minimum** on a position, changes that Item/Location threshold without changing recorded stock or creating a movement, physical count or stocktake. Blank removes an existing minimum. Zero is a configured threshold. A new pair creates a zero balance with no count/transaction, and remains labelled never counted. Only active stock Items/Locations are eligible. Cancel and Back write nothing. Returning from a row retains Current Stock filters. Save uses the existing actor/workspace-bound expiring token and replay ledger, locks Item/Location/balance rows and rejects stale minimums. A receipt recorded after opening the form is preserved.

Stocktakes has separate outlined **Count an unlisted item** and **Set minimum** links. The one-item count form remains compatible with its existing optional minimum field. Ordinary stocktake sessions preserve minimums and reject a review if a minimum changed. Contextual Count stock actions still preselect an Item/Location. The Dashboard metric counts stock positions, with each value below its label: Not configured when no applicable thresholds exist, otherwise zero or the shortage-position count.

Details have compact, deterministic parent links. Item pages show relevant positions/movements or equipment. Location Stock/Equipment sections are scoped to the same Location, with pagination and useful filters. Editing an Item/Location can be cancelled back to that record. Row actions have consistent hover/focus feedback. Deleted history labels are distinct from archived history labels.

## Developer cleanup (CLI only)

There are no Local maintenance or demo-reset pages or links in the company application. Full workspace clears are terminal-only and disabled by default. They are for fictional local experiments, never a deployed company database.

For your own verified local `inventory_management` or marked `inventory_demo`: set the private `INVENTORY_LOCAL_MAINTENANCE=true` flag with `APP_ENV=local`, clear cached configuration if needed, then run `php artisan app:enable-local-maintenance` interactively. Check the actual server/database and type its name. The encrypted private grant lasts eight hours. Enablement deletes nothing.

`php artisan app:purge-inventory --help` describes the command. Supply your local administrator ID and either a record type/IDs or `--clear`. `--export` saves affected-data JSON in ignored private storage. For example, after substituting your own verified IDs:

```shell
php artisan app:purge-inventory 1 items 12 13 --export
php artisan app:purge-inventory 1 --clear --export
```

The command prints the scope, requires `PURGE inventory_management` or `CLEAR inventory_management` (or the actual demo name), then asks separately about erasing history. Unattended use and non-administrator accounts are refused. Users, schema, migrations and replay protection remain. Location cleanup in this developer tool can deliberately reset broader histories across locations. The terminal warns about this. It is separate from the narrower company Delete rules.

Stop other application instances, CLI jobs and SQL editors before developer cleanup. Its advisory mutex also serialises HTTP writes in the enabled local instance. Disable the flag or remove `storage/app/private/local-maintenance.grant` afterwards. Expired grants block writes until renewed/disabled. The JSON snapshot excludes account/session tables and is not a complete restorable backup. Export is capped at 50,000 records and restoration requires developer assistance. Close old operational forms after developer purging. The local identity guard intentionally refuses remote/container-hosted database servers.

## Fresh local clone

Use your own computer and database server. Never point a clone at another developer's operational Inventory or Helpdesk database.

Requirements: 64-bit PHP 8.4, Composer 2, required Laravel extensions, PDO MySQL for the application and PDO SQLite for tests, Node.js 22.12+ supported by locked Vite, npm and MariaDB/MySQL with InnoDB. Development uses MariaDB 10.4. Install lockfile versions, not dependency updates.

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

For this Herd checkout, use `http://inventory-management.test/` as the normal application address, with matching private APP_URL. Artisan's printed address is an alternative for a separate local server. Disposable verification servers are separate from the working site. Keep the database running: sessions/cache default to database storage. The compiled build is enough to run. `npm run dev` is optional. Do not use setup/reset shortcuts that regenerate keys or migrate before target verification. Never use fresh/reset/rollback to upgrade working Inventory.

## Existing installations and migrations

Additive migrations supporting the current workflows:

- `2026_11_26_135843_create_record_operations_table`: durable confirmation/replay results.
- `2026_11_26_141625_create_stocktake_sessions`: stocktake headers and observation links.
- `2026_11_26_142536_create_equipment_replacements_table`: cross-unit handover associations.
- `2026_12_01_013656_add_recoverable_deletion_to_inventory_records`: separate removed state and original archive classification on the four catalogue tables.

No applied migration was rewritten. Verify your active server/database, review migrate:status and use normal migrate before opening the updated application. These tables were verified on fresh isolated SQLite and disposable MariaDB installations. The latest read-only check confirms that working Inventory has the recoverable-deletion migration applied. The workflow/interface corrections add no migration and do not change working records/accounts. Rollback refuses to discard recoverable states while removed records exist. Some earlier UTC/history migrations are forward-only. Rollback is not an upgrade strategy.

## Isolated demo workspace

For an explicit, non-destructive addition of fictional records to the deployed Railway prototype, use [the Railway demo-data procedure](docs/RAILWAY_DEMO_DATA.md). The local command below cannot be used for Railway.

In your local project, `php artisan app:demo --account` prepares only the marked `inventory_demo` database and privately sets your chosen login. It does not edit `.env` or seed working Inventory. An unknown random initial password prevents a shared default login. Existing demo activity is preserved on repeat setup. Use the separate-terminal connection/session/cache settings in [DEMO_WALKTHROUGH.md](docs/DEMO_WALKTHROUGH.md).

For a separate demonstration deployment and physical-phone access, use the isolation and network checklist in [the demonstration guide](docs/DEMO_WALKTHROUGH.md#separate-demonstration-deployment-and-phone-access). Preparing the code or setting APP_URL does not deploy or expose the application. No deployment or phone scan has been verified by this update.

The company sidebar contains no demo controls. To recreate the fictional sample, use `php artisan app:demo --reset --account` interactively on the fixed marked demo connection before the demonstration. This explicitly rebuilds only `inventory_demo`, including its demo account. Choose your own private login again. For account-preserving developer clears, use the guarded CLI cleanup above, then `app:demo` to restore the sample into the empty marked workspace. No setup command silently clears working Inventory.


## Data integrity and limits

Quantities use DECIMAL(18,4): up to 14 integer and four fractional digits. Accept plain decimal strings or integers. Floats, exponents, excessive precision, zero movement changes and overflow are rejected. StockManager uses scaled integer arithmetic and transactions with row locks and bounded deadlock retries. Item locking also serialises first receipts before a balance row exists. Issues cannot create negative balances. Display trimming uses decimal strings, not floats.

Stocktake entries reuse StockManager counts. The worksheet searches and pages 50 positions at a time, retaining entered values across visible pages. Blank means uncounted. An explicit zero remains a real observation. JavaScript sends only entered quantities as decimal strings in one JSON field, avoiding PHP input-field truncation. The server validates packed and ordinary array submissions identically, with safety bounds of 10,000 entries and 1MB of JSON. Browser paging currently loads the location's positions into the page. It is not server-side/offline draft storage.

**Edit counts** on either count review restores quantities, location, reason and any one-item minimum through an encrypted actor/database/expiry-bound POST token. Review again recalculates against current stock and creates a fresh confirmation. Stale confirmation rolls the entire session back and reopens the entered worksheet with one error. Existing locks, exact arithmetic and replay protection remain. Session counts preserve minimums. The specialised one-item form can change a minimum. Success intentionally opens the session report or the counted Item respectively. No stock changes occur merely by editing a review.

Replacement supports an assigned faulty unit and an available spare of the same asset Item. Recipient identity is taken from the reviewed current assignment, never silently substituted. Both units are locked in ID order and all nested actions roll back together. Blank destinations mean keep physical location. No transfer is invented. This is not purchasing, warranty/vendor management or an approval workflow.

All stored operational dates use UTC DATETIME, with connection session timezone +00:00. Display uses Asia/Kuala_Lumpur. Dates have second precision. Same-second timeline ordering is stable for display, not subsecond evidence. Historical names mostly resolve through current related catalogue records. Direct SQL, bulk updates, suppressed model events and privileged database users can bypass model protections. This is not a tamper-proof compliance log. A new submission key means new intent. Ordinary catalogue metadata uses last-write-wins updates. No new concurrent hierarchy-edit guarantee is claimed.

Labels use browser printing, A4/two columns, 10mm page margins and compact text. Check print scale against your own paper/label stock. No physical printing or attachment was performed by the application review.

Authentication uses normal web sessions/CSRF, login throttling, generic failure messages and session regeneration. POST logout invalidates the session and CSRF state. Protected views are private/no-store. For deployment use HTTPS, APP_ENV=production and APP_DEBUG=false. Secure cookies default on in production. This work does not deploy anything.

## Tests and engine verification

```shell
php artisan test --compact
vendor/bin/pint --dirty --format agent
npm run build
git diff --check
```

Normal tests are forced to SQLite memory with working connections removed. They create fictional fixtures only. SQLite does not verify InnoDB locking or exact MariaDB decimal storage. Opt-in root-level tests cover those separately:

- `tests/MariaDbStockTest.php`: `M2_MARIADB_VERIFY=1`, random disposable DB, checking timestamp conversion, decimal boundaries, rollback, first receipts and competing issues.
- `tests/MariaDbEquipmentConcurrencyTest.php`: `M3_MARIADB_CONCURRENCY=1`, random disposable DB, checking custody/replays and actual lock waits.
- `tests/InventoryWorkflowMariaDbTest.php`: `INVENTORY_WORKFLOW_MARIADB=1`, random disposable DB, checking linked transfers, counts and lifecycle conflicts.
- `tests/StockIssueBatchMariaDbTest.php`: `INVENTORY_ISSUE_MARIADB=1`, random disposable DB, checking multiple-item issues, full decimal boundaries, stale review rejection and an observed competing-transfer lock wait.
- `tests/StockIssueBatchBrowserTest.php`: `INVENTORY_ISSUE_BROWSER=1`, temporary SQLite database and loopback server, checking 122 eligible stock positions, browser review/cancellation, confirmed issues and an equipment replacement. This opt-in fixture waits for browser interaction and is excluded from the normal suite.
- `tests/RecordCleanupMariaDbTest.php`: `INVENTORY_DEMO_CLEANUP_VERIFY=1`, **separately initialised temporary MariaDB on port 3311 only**, datadir containing `inventory-cleanup-maria-<32 hex>` and marked inventory_demo. Prepare that disposable instance using your local MariaDB tools and app:demo on that test port. It refuses the ordinary server and checks real cleanup, marker/environment denial, clear replay, stale stocktake and a concurrently claimed spare with different administrators. `INVENTORY_CLEANUP_BROWSER=1` additionally serves the isolated instance on port 8010 for a bounded manual browser review.

Run lock-observation suites sequentially on one server. Simultaneous engine suites can interfere with lock-observation timing. Test-server database-creation/diagnostic privileges are needed. Never substitute a working database. Dispose of only the verified temporary instance after testing. The tests do not embed real credentials.

Minimum-management tests use SQLite in memory. Its NUMERIC affinity can round values near the DECIMAL(18,4) limit. Boundary tests verify the exact decimal string bound to SQL, while full-range persistence and row-lock concurrency require separate disposable MariaDB verification. No MariaDB configuration or working database was accessed for this review.

See [the study guide](docs/INVENTORY_STUDY_GUIDE.md), [code map](docs/INVENTORY_CODE_MAP.md) and [demo walkthrough](docs/DEMO_WALKTHROUGH.md). The latest learning-source text export is generated separately and excludes environment files, dependencies, runtime data and generated assets.

## Licence

Built on Laravel, distributed under the MIT licence.

`tests/LocalMaintenanceMariaDbTest.php` is opt-in with `INVENTORY_LOCAL_CLEANUP_VERIFY=1` and `DB_PORT=3311`. It checks the separately initialised temporary server, local grant rejection, foreign keys, locking and developer clear/replay safety. No maintenance HTTP routes exist.

`tests/RecordDeletionMariaDbTest.php` uses `INVENTORY_DELETE_VERIFY=1`, the same strictly disposable server guard and a random `inventory_delete_verify_*` database. It verifies incoming-receipt/deletion and shared-stocktake lock waits, stale confirmations, replacement preservation and replays. `INVENTORY_DELETE_BROWSER=1` serves a bounded fictional fixture on port 8010 and checks the actual browser deletion results before removing its database.

The multi-item selector has dependency-free JavaScript checks: `node --test tests/StockIssueBatchJavaScriptTest.js`. These check exact preview arithmetic and result filtering. They do not replace browser verification of focus, keyboard interaction or responsive layouts.
