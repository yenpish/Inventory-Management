# Inventory code map

Paths are relative to the repository root. Use PhpStorm Search Everywhere for a file/class and Find Usages for a method. This describes implemented code, not a proposed architecture. See INVENTORY_STUDY_GUIDE.md for the reasoning and demonstration sequence.

## HTTP entry points

All inventory reads require authentication. Write routes additionally require the manage-inventory gate. The web middleware supplies sessions/CSRF; inventory responses use private/no-store cache headers.

| Route / name | Handler and exact responsibility |
| --- | --- |
| GET /login, login | SessionController::create: render login |
| POST /login, login.store | SessionController::store: invoke LoginRequest authentication, regenerate session, redirect |
| POST /logout, logout | SessionController::destroy: logout, invalidate session, regenerate CSRF token |
| GET /dashboard | InventoryController::dashboard: actionable stock/equipment queues and recent sessions/replacements/movements |
| GET /items, /categories, /locations | InventoryController::items/categories/locations: filtered, paginated catalogue reads |
| GET /{kind}/create; POST /{kind} | CatalogController::create/store: administrator catalogue forms and inserts; kind restricted to categories/items/locations |
| GET /{kind}/{record}/edit; PUT /{kind}/{record} | CatalogController::edit/update: safe catalogue changes and stock/type guards |
| GET /stock-balances, balances.index | InventoryController::balances: recorded positions, location/search/level filters |
| GET /movements, movements.index | InventoryController::movements: history, Malaysian date filters, transfer-aware type filtering |
| GET/POST /stock/{operation}, stock.create/store | StockController::create/store: receive/issue/adjust forms, server actor and existing service calls; adjustment reason required |
| GET /stock-counts, counts.index | StockCountController::index: immutable observations with item/location scope and pagination |
| GET /stock-counts/create, counts.create | StockCountController::create/options: eligible choices, recorded quantities, saved minimums, new token |
| POST /stock-counts/preview, counts.preview | StockCountController::preview: exact discrepancy review without operational writes |
| POST /stock-counts, counts.store | StockCountController::store: confirm against reviewed recorded quantity and redirect to the Item overview |
| GET /stock-transfers/create; POST /stock-transfers | StockTransferController::create/store: linked branch distribution form and service call |
| GET /equipment, equipment.index | EquipmentController::index: search tag/serial/brand/model/item and filter item/location/status |
| GET /equipment/create; POST /equipment | EquipmentController::create/store: register one asset unit with locked eligibility and duplicate-tag handling |
| GET /equipment/{equipment}, equipment.show | EquipmentAssignmentController::show: current state/custody and a combined UNION ALL paginated Activity feed |
| POST /equipment/{equipment}/assignments | EquipmentAssignmentController::store: validated assignment with token |
| POST /equipment/{equipment}/assignments/{assignment}/return | EquipmentAssignmentController::update: return the specific assignment with token |
| GET/POST /equipment/{equipment}/actions/{action} | EquipmentActionController::create/store: status-appropriate transfer/repair/complete-repair/retire/dispose forms and service call |

The route declarations are in `routes/web.php`; controllers are in `app/Http/Controllers/`. `bootstrap/app.php` is framework bootstrap, not a second business router.

## Form Requests: app/Http/Requests

| Class | Responsibility |
| --- | --- |
| LoginRequest | Normalise email; validate credentials; email/IP attempt limit; authenticate via web guard |
| CatalogRequest | Authorise admin; normalise code; validate catalogue fields, unique codes and eligible/current parent references |
| InventoryFilterRequest | Validate common search, status, item/category/location, stock level, transaction type, page and Malaysian date-range inputs |
| StockRequest | Admin receive/issue payload, quantity string, optional reason/reference, required UUID |
| StockCountRequest | Admin count/preview payload; required count/reason/key; expected quantity required for confirmation |
| StockTransferRequest | Admin item/source/destination, different locations, quantity, reason/reference, key |
| StoreEquipmentRequest | Admin registration; active asset Item and Location; tag normalisation/uniqueness; initial statuses |
| EquipmentFilterRequest | Authenticated equipment search, references, status and pagination |
| AssignEquipmentRequest | Admin recipient/department and required UUID |
| ReturnEquipmentRequest | Admin return and required UUID |
| EquipmentActionRequest | Admin reason/outcome/key; required transfer destination; optional repair destination; location excluded from retirement/disposal |

Requests validate supported shape/references. Services repeat mutable-state checks under locks. Hidden IDs, quantities and keys remain untrusted input.

## Business services

### app/StockManager.php

- `receive()` / `issue()` / `adjust()`: existing public stock entry points; delegate to `record()`.
- `record()`: signed change, eligibility, item/location/balance locks, before/after arithmetic, balance plus immutable movement, rollback/deadlock retry.
- `parseQuantity()` / `formatQuantity()`: private exact integer ten-thousandth conversion; reject floats/exponents/excess digits.
- `previousSubmission()`: compare completed stock movement identity for an optional key.
- `previewCount()`: eligible position, non-negative observation/minimum, current recorded value and exact difference; no mutation.
- `parseCountQuantity()`: reuse parser and map errors to the relevant count field; reject negative values.
- `count()`: required count key, identity normalisation, locked reviewed-quantity check, nested adjustment if needed, minimum/current position and StockCount in one transaction.
- `previousCount()`: compare completed observation identity; matching retry has no new effect.
- `transfer()`: required transfer key, positive exact quantity, locked item/locations, nested source issue and destination receipt, linked StockTransfer; rollback covers both sides.
- `previousTransfer()`: compare completed transfer identity and reject changed retries.

### app/EquipmentAssignmentManager.php

- `assign()`: active eligible unit, open reservation/history and assigned status.
- `returnEquipment()`: validate requested active assignment, complete it once, clear reservation and make available; does not move location.
- `record()`: equipment lock, token validation/normalisation, shared ledger, transactional execution and unique-race recovery.
- `previousSubmission()`: compare action/user/equipment/recipient or assignment identity; return prior result with submissionReplayed flag.

Existing service APIs retain optional-key compatibility. HTTP writes require keys. Omitting a key in an internal call is not idempotent.

### app/EquipmentLifecycleManager.php

- `record()`: required key/action/reason, equipment lock, replay check, item and ordered location locks, destination eligibility and status transition, immutable EquipmentEvent, controlled current state and shared ledger.
- `previous()`: compare action, actor, unit, reason and effective destination before treating an event request as replay.

There is no hidden assignment inside Transfer and no transfer inside Return. A repair action may explicitly include a destination. Retirement accepts available/maintenance; disposal accepts retired. These are the same service rules used by HTTP.

### app/QuantityFormatter.php

- `format()`: remove unnecessary fractional zeros on a decimal string. Display only; no float conversion or stock decisions.

## Models: app/Models

| Model | Relationships / special rules |
| --- | --- |
| ItemCategory | items(); active cast and soft-deletion behaviour |
| Item | category() with archived parent; stockBalances(), stockMovements(), equipment(); saving guard prevents type changes while equipment depends on it |
| Location | parent/children and inventory relationships; ancestor walk prevents self/descendant cycles; archived history references retained |
| User | Authenticatable account; hashed password/boolean admin casts; admin is not a publicly assignable registration field |
| StockBalance | item()/location() with archived parents; quantity/minimum decimal casts; unique position; reject ownership changes/deletion |
| StockMovement | item()/location()/user(); outgoingTransfer()/incomingTransfer(); decimal/date casts; reject updates/deletes |
| StockCount | item()/location()/user()/movement(); decimal observation/difference/minimum and immutable date; reject updates/deletes |
| StockTransfer | item()/fromLocation()/toLocation()/user()/issueMovement()/receiptMovement(); exact decimal/date; reject updates/deletes |
| Equipment | item()/location()/assignments()/currentAssignment()/events(); Statuses and RegistrationStatuses; availableActions(); applyEvent(); guard current status/location and assigned archive |
| EquipmentAssignment | equipment()/assignedBy()/returnedBy(); immutable timestamps; assignment identity cannot change; one completion only; submissionReplayed is runtime-only |
| EquipmentEvent | equipment()/user()/fromLocation()/toLocation(); action Labels; immutable date/history; runtime replay flag |
| EquipmentSubmission | assignment()/event(); exactly one result on creation; immutable completed-token ledger |

Relations use explicit foreign-key names where they differ from Laravel defaults. Model guards are bypassed by raw SQL/bulk operations; foreign keys and unique indexes remain database rules.

## Schema migrations

Read all historical files in `database/migrations/` in timestamp order for a fresh clone. Do not modify applied files to change an existing installation.

New supervisor-workflow migrations:

| File | Change |
| --- | --- |
| 2026_11_25_155443_create_stock_counts_table.php | Immutable observation table, signed discrepancy, optional correction and unique key |
| 2026_11_25_155524_add_minimum_quantity_to_stock_balances.php | Nullable per-position minimum; existing rows get no configured threshold |
| 2026_11_25_155918_create_equipment_events_table.php | Transfer/lifecycle facts, before/after states and location FKs, actor and UTC DATETIME |
| 2026_11_25_155919_extend_equipment_submissions_for_events.php | Nullable assignment result plus event result FK; forward-only to preserve event submissions |
| 2026_11_25_160403_create_stock_transfers_table.php | Exact quantity, source/destination, uniquely linked issue/receipt movements, actor/date/key |

The earlier UTC correction is also forward-only. New installs use normal migrate; database reset/rollback is not the operational upgrade path. All five changes were tested on a fresh disposable MariaDB database before applying normally to verified Inventory.

## Views and frontend

| Path | Role |
| --- | --- |
| resources/views/auth/login.blade.php | Session login and field errors |
| resources/views/components/app-layout.blade.php | Responsive shell, bounded title, user menu, global feedback |
| resources/views/components/navigation.blade.php | Current section, compact sidebar/drawer links and accessible labels |
| resources/views/components/record-input.blade.php | Labels, required/optional distinction, old input and field feedback |
| resources/views/components/form-errors.blade.php | Error summary |
| resources/views/components/table-panel.blade.php | Pagination and filtered/unfiltered empty states |
| resources/views/components/movement-table.blade.php | Stock history, exact quantity display, transfer IDs/locations and expanded details |
| resources/views/inventory/dashboard.blade.php | Real summaries and recent movements |
| resources/views/inventory/items.blade.php; resources/views/inventory/categories.blade.php; resources/views/inventory/locations.blade.php | Existing catalogue lists |
| resources/views/inventory/record-form.blade.php | Existing catalogue create/edit |
| resources/views/inventory/balances.blade.php | Recorded quantities, minimum filter and next stock actions |
| resources/views/inventory/stock-form.blade.php | Existing receive/issue entry and page-load availability |
| resources/views/inventory/movements.blade.php | History/date/type filters and count-history link |
| resources/views/inventory/count-form.blade.php | Count entry plus server-rendered review/confirmation; saved minimum reuse |
| resources/views/inventory/counts.blade.php | Observations including zero-correction counts |
| resources/views/inventory/transfer-form.blade.php | Linked source/destination stock entry |
| resources/views/equipment/index.blade.php | Search/filter list and tag link |
| resources/views/equipment/create.blade.php | Physical-unit registration and prerequisite links |
| resources/views/equipment/show.blade.php | State/location/custody workbench, metadata/cleanup links and one combined paginated Activity feed |
| resources/views/equipment/action.blade.php | Compact transfer/repair/completion/retirement/disposal form |
| resources/css/app.css | Tailwind import, shared controls and responsive table/sidebar rules |
| resources/js/app.js | Sidebar preference, mobile drawer, submit interaction, labelled stock snapshot and minimum reuse |

No new SPA, chart library or modal-heavy framework was introduced. Generated public/build files are not the source to edit.

## Authentication and setup

- `app/Providers/AppServiceProvider.php`: manage-inventory gate reads is_admin.
- `app/Http/Controllers/SessionController.php`: login/logout session lifecycle.
- `app/Console/Commands/CreateAdministrator.php`: app:create-admin, private password prompts and database guard.
- `app/Console/Commands/PromoteAdministrator.php`: app:promote-admin, existing-account confirmation and database guard.
- `config/app.php`: UTC application timezone.
- `config/database.php`: UTC MySQL/MariaDB sessions; private values come from environment, not committed credentials.
- `config/auth.php`, `config/session.php`, `bootstrap/app.php`: normal framework authentication/session setup.
- `composer.json`, `composer.lock`, `package.json`, `package-lock.json`, `vite.config.js`: dependency/build definitions; README explains a separate local clone/database.

## Tests and verification entry points

| File | Main coverage |
| --- | --- |
| tests/TestCase.php and phpunit.xml | Force normal tests onto SQLite memory; remove working connections |
| tests/Pest.php | Shared test-case binding |
| tests/Feature/InventoryFoundationTest.php | Catalogue relationships, uniqueness, hierarchy safeguards |
| tests/Feature/AuthenticationTest.php | Login, sessions, route boundaries and viewer/admin behaviour |
| tests/Feature/CreateAdministratorTest.php | Safe provisioning/promotion behaviour |
| tests/Feature/InventoryPagesTest.php | Search/filter/pagination reads |
| tests/Feature/InventoryWriteTest.php | Catalogue validation, permissions and guards |
| tests/Feature/InventoryRenderingTest.php | Clean rendered Blade and compact existing UI |
| tests/Feature/StockManagerTest.php | Exact arithmetic, ranges, history and rollback |
| tests/Feature/StockUiTest.php | HTTP receipt/issue, insufficient stock, tokens and asset exclusion |
| tests/Feature/StockCountTest.php | Preview/confirmation, discrepancy/zero counts, thresholds, stale requests, eligibility and rollback |
| tests/Feature/StockTransferTest.php | Linked records, source/destination consistency, replay, insufficiency/overflow and rollback |
| tests/Feature/EquipmentRegistrationTest.php | Identity, duplicates, eligibility, stock compatibility and rendering |
| tests/Feature/EquipmentAssignmentTest.php | Custody, invalid operations, preservation and layout regression |
| tests/Feature/EquipmentSubmissionTest.php | Old replay after full cycles, conflicting details, form tokens and atomic ledger failure |
| tests/Feature/EquipmentLifecycleTest.php | Transfer/custody distinction, repair/retirement/disposal, guards, replay and two-unit replacement |
| tests/MariaDbStockTest.php + MariaDbStockWorker.php | Opt-in disposable engine stock/timestamp/first-balance races |
| tests/MariaDbEquipmentConcurrencyTest.php + MariaDbEquipmentWorker.php | Opt-in disposable assignment/return/token races |
| tests/InventoryWorkflowMariaDbTest.php + InventoryWorkflowWorker.php | New supervisor HTTP scenario and observed lock waits for counts, transfers and conflicting equipment actions |
| tests/MariaDbEquipmentTest.php | Separate explicit rollback-only working-Inventory smoke check; not the default or the new disposable workflow check |

The new engine check requires `INVENTORY_WORKFLOW_MARIADB=1`. It creates only `inventory_workflow_verify_<24 hex characters>`, validates the selected database, uses separate worker connections and drops only its own created database in finally. A forcibly killed process can leave a disposable database; do not substitute a working database to recover it.

## What is deliberately not here

No external Helpdesk calls, deployment, purchasing/accounting, vendor tickets, recipient accounts, scanner integration or legal disposal approvals. See the study guide's limitation section before describing future ideas as implemented features.


## Demo-ready additions

| Path | Responsibility |
| --- | --- |
| app/RecordManager.php | find(), deleteReason(), archiveReason(), change(): locked dependency-aware cleanup, historical retention and parent-aware restore |
| app/Http/Controllers/RecordManagementController.php | Older URLs share the compact sealed Delete confirmation; archive/restore retain existing permission checks |
| app/Http/Controllers/OperationalDetailController.php | Item/Location related-data queries, eager loading, context and separate pagination |
| app/Http/Controllers/EquipmentController.php | edit()/update() lock and change validated metadata only |
| app/Http/Requests/EquipmentMetadataRequest.php | Admin brand/model/optional serial validation |
| app/Models/StockBalance.php | withCountStatus() scope: SQL minimum comparison and latest physical-count timestamp |
| resources/views/components/navigation.blade.php | Primary sidebar only; individual count history activates Stocktakes; no duplicate stock navigation component |
| resources/views/components/stock-actions.blade.php | Single administrator action group, optional item/location context |
| resources/views/components/stock-positions.blade.php | Shared readable positions/minimums/count status |
| resources/views/components/equipment-registers.blade.php | Related equipment with current custody |
| resources/views/inventory/item-detail.blade.php | Positions, shortages, count history, recent operations and correction action |
| resources/views/inventory/location-detail.blade.php | Hierarchy, stock and status-filtered equipment |
| resources/views/equipment/edit.blade.php | Metadata only; no identity/status/location editing |
| app/Console/Commands/PrepareDemo.php | app:demo, fixed marked local demo database; interactive reset/private account setup |
| database/seeders/DemoInventorySeeder.php | Guarded fictional scenario using existing managers |
| config/database.php | demo connection fixed to inventory_demo, no URL override, UTC session |
| tests/Feature/RecordManagementTest.php | Sealed single-record deletion, archive/restore history, legacy-request rejection and viewer permissions |
| tests/Feature/OperationalPagesTest.php | Action uniqueness, counts, related details, metadata restrictions, reasoned corrections and repair shortcut |
| tests/Feature/DemoEnvironmentTest.php | Refuse unsafe/nonlocal/noninteractive setup before network access |
| tests/InventoryUxMariaDbTest.php | Opt-in disposable MariaDB detail/cleanup checks; optional real-browser server and post-journey DB assertions |
| docs/DEMO_WALKTHROUGH.md | Safe demo startup, click sequence, fictional values/results, fallback and supervisor questions |

Additional authenticated reads: GET /items/{item} (items.show), GET /locations/{location} (locations.show). Admin cleanup: GET/POST /records/{kind}/{record} (records.show/update), with whitelisted kinds. Equipment metadata: GET /equipment/{equipment}/edit and PUT /equipment/{equipment}. Stock correction: GET/POST /stock/adjust, using StockManager::adjust(), existing token protection and a required reason. ReturnEquipmentRequest accepts an optional next=repair shortcut; it does not itself move or repair equipment.

INVENTORY_UX_BROWSER=layout starts the same disposable server for read-only layout/role checks without requiring the full mutation journey. The UX verification opts in via INVENTORY_UX_MARIADB=1 and creates only inventory_ux_verify_<24 hex>. INVENTORY_UX_BROWSER=1 additionally waits up to ten minutes for a manual browser journey on port 8010 and its disposable completion marker. It asserts final balances/history before stopping the server and dropping only its own database. These tests are outside the normal isolated Feature/Unit suites. Do not run them against a manually chosen database.


## Direct cleanup and new feature map

| Entry point / path | Implemented responsibility |
| --- | --- |
| POST /record-batches/preview; POST /record-batches | RecordBatchController previews exact selection and confirms typed CONFIRM; labels action redirects equipment selection to a read-only sheet |
| app/RecordBatchManager.php | preview(), seal(), open(), target(), execute(), confirm(): eligibility/snapshots, encrypted connection/user-bound expiry, durable replay hash, ordered locks and all-or-nothing writes |
| app/RecordManager.php | Existing changes plus batched listing eligibility, restore reasons and current locking dependency reads |
| resources/views/components/record-selection.blade.php | One selected count, visible select-all and concise Delete/Archive/Restore/Clear selection; equipment labels |
| resources/views/components/record-row-actions.blade.php | Stable View/Edit/Archive/Delete controls; dependency explanations move to the review page |
| resources/views/inventory/confirm-records.blade.php | Named selection, consequences, mixed-block feedback and one typed confirmation |
| app/DemoWorkspace.php | candidate(), assertSafe(), lock(), plan(), fingerprint(), perform(), queries(): fixed marked local demo only, exact dependent counts, stale-preview rejection, atomic ordered deletions/restoration |
| app/Http/Middleware/ProtectDemoWorkspace.php | Demo HTTP-write mutex; appended to web middleware in bootstrap/app.php |
| GET /stocktakes | StocktakeController::index, stocktakes.index: completed sessions and pagination |
| GET /stocktakes/create | StocktakeController::create: location worksheet, current eligible positions |
| POST /stocktakes/preview; POST /stocktakes | StocktakeController::preview/store: multi-item discrepancy review and sealed confirmation |
| GET /stocktakes/{stocktake} | StocktakeController::show, stocktakes.show: full linked observations and printable report |
| app/StocktakeManager.php | preview(): exact shared count preview, blank/ID validation; confirm(): ordered item/location/position locks, stale minimum/quantity checks, existing count service, entry links and outer transaction |
| app/Models/Stocktake.php | Immutable completed header; belongsTo location/user, hasMany entries |
| app/Models/StocktakeEntry.php | Immutable link; belongsTo stocktake/item/observation (StockCount); no duplicate session/item or observation link |
| GET /equipment/{equipment}/replace | EquipmentReplacementController::create: assigned-unit context and eligible same-item spare choices |
| POST /equipment/{equipment}/replace/preview; POST /replacements | EquipmentReplacementController::preview/store: both tags/destinations/custody, sealed review and accepted handover |
| GET /replacements; GET /replacements/{replacement} | EquipmentReplacementController::index/show: persisted association history and unit drill-downs |
| app/EquipmentReplacementManager.php | preview()/eligible()/confirm(): current custody/snapshots, both unit locks, shared managers for return/repair/optional movement/assignment, header and replay result in one transaction |
| app/Models/EquipmentReplacement.php | Immutable header; faultyEquipment/spareEquipment, returnedAssignment/replacementAssignment, repairEvent/spareTransferEvent, user relationships |
| resources/views/equipment/replace*.blade.php and replacement-detail.blade.php | Contextual side-by-side review and historical handover detail |
| GET /equipment/{equipment}/label; GET /equipment-labels?ids[]=... | AssetLabelController::show/index, labels.show/index: authenticated single/selected identities; up to 100, no writes |
| resources/views/equipment/labels.blade.php | Compact text identity labels; optional serial; Print labels |
| resources/css/app.css; resources/js/app.js | A4 report/label print styles and data-print handler; checkbox selection/live count; submit/back-navigation state |
| resources/views/inventory/dashboard.blade.php | Four actionable queue cards, stock/equipment lists, recent stocktakes/replacements and stock history |
| StockBalance::operational()/uncounted(); Equipment::operational() | Shared eligible-parent and first-count query scopes for accurate dashboard/list drill-downs |

### New migrations and safeguards

- 2026_11_26_135843_create_record_operations_table.php: UUID result ledger, user FK, payload hash/count/timestamps. This control metadata survives demo Clear/Restore.
- 2026_11_26_141625_create_stocktake_sessions.php: stocktakes header and stocktake_entries links, restrictive foreign keys and uniqueness.
- 2026_11_26_142536_create_equipment_replacements_table.php: persistent cross-unit/custody/event association and unique submission key; UTC completed_at DATETIME.

DemoWorkspace::queries explicitly removes replacement headers before referenced equipment facts. It removes selected count-to-session links and only headers left without other observations. It never disables foreign keys. Permanent removal in Deleted Items confirms safely scoped dependencies and blocks outside-location effects; ordinary Delete retains history. Clear/Restore do not modify accounts, reset auto-increment counters or erase the replay ledger.

Factories: StocktakeFactory, StocktakeEntryFactory and EquipmentReplacementFactory construct coherent fictional related facts through existing managers where needed. DemoInventorySeeder now includes one matching multi-item stocktake and a completed linked replacement followed by return/repair completion, leaving LT-001/LT-002 available for a new demonstration.

### Focused verification paths

- tests/Feature/RecordBatchTest.php: visible/direct deletion, bulk mixed eligibility, archive/restore/old replay, stale/tampered/connection-bound confirmation, permission and mid-batch rollback.
- tests/Feature/DemoCleanupTest.php: guarded complete/selective cleanup, account preservation, full restoration, stale/replayed clears, failed deletion rollback, shared-session and cross-unit association handling. Only this isolated SQLite test mocks the strict guard; production has no test bypass.
- tests/Feature/StocktakeTest.php: exact multi-item/blank/zero/matching observations, preserved minimums, stale quantity/minimum rollback, replay and immutable viewer-readable evidence.
- tests/Feature/EquipmentReplacementTest.php: complete linked handover, no implicit movement, current recipient/cycle checks, invalid parents/spares, changed replay, atomic failure and viewer protection.
- tests/Feature/AssetLabelTest.php: selected/single escaped labels, optional serials, archived references, invalid IDs and read-only effects.
- tests/Feature/OperationalDashboardTest.php: actual queue counts, matching drill-downs, completed records, excluded ineligible parents and honest emptiness.
- tests/RecordCleanupMariaDbTest.php with RecordCleanupWorker.php: separately initialised temporary MariaDB only; real server/marker/environment guard checks, clear replay and distinct-user stocktake/replacement lock waits. Optional bounded live browser server on port 8010. No ordinary database name can substitute for its strict server/datadir guard.

Stocktake reports/labels use normal browser printing; no physical print/attachment or specific printer stock is verified. Verify normal pending migrations on your own target; the latest read-only check confirms the recoverable-deletion migration is already applied on working Inventory. Read DEMO_WALKTHROUGH.md for click-level demonstration steps.

## Deletion and developer tooling

| File | Responsibility |
| --- | --- |
| app/RecordBatchManager.php | review() creates one sealed scope; confirm() executes atomic Delete or existing Archive/Restore with replay protection |
| app/InventoryPurger.php | deletionPlan(), recordSummaries(), deleteRecords(): dependency summary, outside-scope checks, parent/shared-header locks and FK-ordered deletion |
| app/Http/Controllers/RecordBatchController.php | Administrator confirmation and submit endpoints; no typed word for Delete |
| resources/views/inventory/confirm-records.blade.php | One compact confirmation, scrollable bulk list, related total and concise blocked reason |
| app/LocalMaintenance.php | Developer actual-server checks, private eight-hour grant and advisory mutex |
| app/Console/Commands/EnableLocalMaintenance.php | Interactive terminal enablement; no data deletion |
| app/Console/Commands/PurgeInventory.php | Interactive local selective/full cleanup and optional private JSON snapshot |
| tests/Feature/RecordDeletionTest.php | Company deletion, dependencies, permissions, cancellation, stale/replay and rollback |
| tests/RecordDeletionMariaDbTest.php, tests/RecordDeletionWorker.php | Actual MariaDB lock waits, shared stocktakes, replacement integrity and optional browser fixture |
| tests/Feature/LocalMaintenanceTest.php, tests/LocalMaintenanceMariaDbTest.php | Preserved developer service/CLI safety and removed client-route checks |

No Local maintenance or demo-reset HTTP routes/views/controllers remain. Full resets stay in CLI tooling. The older records.show URL renders the same compact confirmation; unsealed records.update deletion is refused. Detail screens expose shared Archive/Delete controls rather than Manage record. Collapsed separators are slightly brighter; expanded navigation is unchanged.

## Recoverable deletion and navigation (1 December 2026)

| File / route | Responsibility |
| --- | --- |
| app/DeletedRecordManager.php | trashPlan()/trash(): owned-entity recoverable removal; review()/confirm(): sealed mixed-type restoration or FK-ordered permanent removal, parent locks and preserved archive state |
| app/Http/Controllers/DeletedRecordController.php | Administrator-only union search/type filter/pagination, validated selection and deliberate history acknowledgement |
| GET /deleted-items; POST /deleted-items/confirmation; POST /deleted-items | Sidebar-footer Deleted Items listing, compact review and atomic confirmation |
| 2026_12_01_013656_add_recoverable_deletion_to_inventory_records.php | removed_at and archived_before_removal on Categories, Items, Locations and Equipment; old deleted_at archive values remain intact; rollback guard |
| resources/views/inventory/deleted-records.blade.php | Shared responsive table, individual/bulk Restore and Delete permanently |
| tests/Feature/DeletedRecordsTest.php | Recoverable state, old archives, parent validation, history/custody, replay, filters/pagination and permissions |
| tests/Feature/NavigationOrganisationTest.php | No repeated stock navigation, Stocktakes/count discovery, compact empty states and location equipment pagination/filter scope |

RecordBatchManager normal Delete now calls DeletedRecordManager rather than InventoryPurger::deleteRecords. SoftDeletes still hides unavailable records; removed_at distinguishes Deleted Items from Archive. Normal archive/restore refuses removed records. Existing stock/equipment service eligibility checks remain, with an explicit removed guard before equipment returns. Historical withTrashed relationships still resolve identities. Permanent removal reuses InventoryPurger's graph/scope analysis; shared stocktakes and replacement counterparts retain existing safety rules.

OperationalDetailController::location queries only the selected Stock/Equipment section with 15-row pagination. Physical counts retain their existing routes and are reached contextually from Stocktakes. Removed stock-navigation Blade component is intentionally absent. The latest read-only check confirms the recoverable-deletion migration is already applied on working Inventory; this navigation task adds/applies no migration.

## Navigation and workflow audit

| Area | Before | Current entry and return path |
| --- | --- | --- |
| Stock counting | New stock count and Start stocktake opened different forms from main pages | Count stock in Stocktakes or contextual stock actions opens stocktakes.create; supports one or several existing positions |
| Count observations | Individual count history link opened Physical count history, with New stock count and Stocktake sessions buttons | Count history at counts.index; one compact back link to stocktakes.index, search/filter/related records |
| Unlisted positions / minimums | Shared the primary single-count entry | Secondary link inside stocktake-form to existing counts.create; minimum changes and opening positions remain available |
| Deleted Items | Account menu | Administrator footer of navigation.blade.php, above Collapse sidebar, including drawer and keyboard tooltip |
| Details | No consistent parent link | app-layout backUrl/backLabel; Item/Location/Equipment lists, Replacements list, Stocktakes list or Deleted Items for a removed record |
| Catalogue edit cancellation | Always listing | Items/Locations return to the edited record; Categories return to category listing |
| Replacement review | Confirm or Start again | Also Cancel to faulty Equipment; replacement form back label names the unit |

StocktakeController::create now validates optional Item context and narrows the existing position query. It explicitly excludes archived Items because StockBalance::item includes archived identities for history. POST preview/store, StocktakeManager, StockManager, arithmetic/locking/replay and existing routes remain unchanged.

resources/css/app.css defines compact page-back feedback and shared record-actions/record-toolbar pointer/focus treatment. icon.blade.php includes a trash path in the existing SVG style. app-layout renders an optional named-route back link and no Account deletion entry. movement-table/stock-positions label removed identities Deleted rather than Archived.

tests/Feature/WorkflowNavigationTest.php exercises actual rendered hierarchy, role visibility, context filtering, unavailable Item rejection, one-item worksheet review/report/history, unchanged blank stock and deterministic record parents/cancellation. Existing Stocktake, StockCount, DeletedRecords and operational tests preserve the backend matrices. Browser journeys use only the disposable MariaDB fixture, never working records.

## Count review and large-location fixes

- StocktakeController::preview: validated packed decimal-string counts or ordinary array, replacing the 200-field restriction with a 10,000-entry/1MB safety bound.
- POST /stocktakes/edit (stocktakes.edit): encrypted reviewed-count editing, same worksheet and reason; no persistence.
- POST /stock-counts/edit (counts.edit): encrypted specialised count editing, including its minimum and fresh submission key.
- GET /stocktakes/edit and /stocktakes/preview: StocktakeController::recover restores failed review inputs and errors. GET /stock-counts/edit and /stock-counts/preview reopen the specialised form after errors. Existing POST/store routes remain compatible.
- resources/js/app.js: worksheet search, 50-row visible paging, cross-page input retention, entered-only JSON transport; quantities stay strings.
- filters.blade.php: single error owner for catalogue/equipment/deleted listings. app.css: consolidated record-action wrapping, 14rem desktop action column and responsive worksheet controls.
- tests/Feature/StocktakeWorkflowCorrectionTest.php: 205-position partial/full counts, explicit zero, 15-entry editing, fresh calculations, token boundaries, error recovery and duplicate-error regression.
- RecordDeletionMariaDbTest optional workflow browser fixture: isolated C-Com paper/toner/cable scenario, 208 positions and final database assertions, alongside existing lock-wait verification. Working Inventory is never seeded by this test.
