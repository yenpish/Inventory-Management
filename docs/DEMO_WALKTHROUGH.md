# Inventory demonstration

Use only fictional records in **inventory_demo**. Working Inventory keeps its audit history. This guide follows the implemented row actions, stocktake session, linked replacement, label and dashboard screens.

## Prepare the application

Install lockfile dependencies and build assets as described in README. Start your own normal local MariaDB server. Verify the active host/port/database before running normal pending migrations. Three additive migrations introduce confirmation results, stocktake headers/entries and replacement associations; never reset working tables to upgrade.

The working server was offline during implementation, so its new migrations were left pending. Verification used a separately initialised disposable instance, not a replacement for your normal server. Do not change your working port to the test port to run a real presentation.

In the original project terminal:

```powershell
php artisan app:demo --account
npm run build
```

The command prepares only the fixed, marked `inventory_demo`, applies normal migrations there and privately sets your chosen demo login. Use your own email and a unique password at the hidden prompts (12+ characters, mixed case, number and symbol, at most 72 UTF-8 bytes). No shared default login exists and `.env` is not rewritten. Existing demo activity/accounts are preserved; a populated workspace is not silently reseeded. To load the newest fictional sample, use Clear demo data then Restore sample demo in the UI below.

Open a **separate PowerShell terminal** in the project:

```powershell
$env:APP_ENV = 'local'
$env:DB_CONNECTION = 'demo'
$env:SESSION_CONNECTION = 'demo'
$env:DB_CACHE_CONNECTION = 'demo'
$env:DB_QUEUE_CONNECTION = 'demo'
$env:SESSION_COOKIE = 'inventory_demo_session'
$env:APP_URL = 'http://127.0.0.1:8010'
$env:APP_CONFIG_CACHE = Join-Path $env:TEMP (([guid]::NewGuid().ToString()) + '.php')
php artisan serve --host=127.0.0.1 --port=8010 --no-reload
```

Open Artisan's printed address and sign in with the private credentials just chosen. These connection/session/cache overrides keep both operational and runtime database writes isolated. The fresh config-cache path prevents stale working configuration from taking over. Close this terminal after the demonstration; do not copy these overrides into working `.env`.

## Clean sample starting state

Demo data controls appears only to an administrator using the local demo connection. For a repeatable start, select **Clear demo data**, review the affected tables, type `DEMO` and confirm. Your account/login and schema stay. Select **Restore sample demo**, type `DEMO` and confirm. The sample reappears. Restoration is blocked while operational/catalogue records remain. Auto-increment IDs are not reset, so use names/tags rather than hardcoded session numbers.

| Record | Expected state after sample restoration |
| --- | --- |
| DEMO-PAPER / A4 paper | Store 10 ream, minimum 15; Branch 4 ream |
| DEMO-TONER / Printer toner | Store 4 cartridges, minimum 5 |
| DEMO-CABLE / Network cable | Store 38.25 metres; Branch 12.25 metres |
| DEMO-LT-001 / DEMO-LT-002 | Available in Store; completed linked replacement and later return/repair history |
| DEMO-LT-003 | Assigned at Branch to Fictional Daniel, Demo Operations |
| DEMO-LT-004 | Maintenance in Repair Room, with Fictional Mei's returned custody |
| DEMO-MON-001 / DEMO-MON-002 | Retired / Disposed |
| DEMO-TEMP | Available unused registration; safe normal Delete example |
| Stocktakes | One matching opening check of toner and cable in Store |
| Replacements | One earlier linked LT-001 → LT-002 handover; both units later available again |

The Dashboard should show **2 below-minimum positions, 2 never-counted positions, 1 maintenance unit and 3 available spares**, plus recent stocktake/replacement links. These are queries over the fictional records, not hardcoded values. Later manual operations naturally change them.

## 1. Show the operational dashboard

Click **Stock below minimum**. Current Stock opens with exactly the eligible shortage positions. Return to Dashboard and click **Never physically counted**: Branch paper/cable appear with Not counted yet. Maintenance/spare cards open the matching Equipment filter. Recent stocktakes/replacements open their saved reports.

Explain: staff can start with work needing attention rather than generic database counters. Minimums are based on recorded quantities; they are not purchase orders or consumption forecasts.

## 2. Direct Delete, bulk cleanup and Archive/Restore

1. Categories → Add category. Code `DEMO-TRIAL-A`, name `Trial stationery A` → Save category. Add `DEMO-TRIAL-B`, name `Trial stationery B`.
2. Search `DEMO-TRIAL` → Apply. The Actions column provides View, Edit, Archive and red Delete. No generic management page is required to find Delete.
3. Tick Select all displayed records. The counter reads **2 selected**. Delete opens the two exact names and permanent-deletion consequence. Type `CONFIRM` → Confirm delete of 2 records. Both disappear; unrelated categories remain.
4. In Categories, the seeded Accidental demo category has its own direct **Delete** button. Clicking it reviews that one record. Cancel if you want to retain it for another example.
5. Items → A4 paper row. **Delete** opens the dependency review with Archive and local-cleanup alternatives. Positive stock also blocks Archive. Selecting used and unused rows together for deletion produces blocked reasons and no confirmation button; nothing is silently skipped.
6. Items → Status Archived → Apply. The Archived legacy label row offers Restore. Review → type `CONFIRM` → Confirm restore. It returns to the ordinary list. Tick it and use Archive to hide it again without destroying its identity.
7. Equipment → DEMO-TEMP row: direct Delete is supported while unused. Assigned DEMO-LT-003 still offers Delete; its review explains why normal deletion and archiving are blocked.

Explain: Delete really removes an eligible unused row. Archive controls visibility; it is separate from retirement and disposal. Working operational history is corrected through new evidence, not erased.

## 3. Count several supplies in one stocktake

1. Sidebar Stock → **Stocktakes** → **Start stocktake**.
2. Choose **Demo Store** → Load stock positions. One worksheet shows paper, toner and cable with recorded quantities, units and saved minimums.
3. Paper physical count `8.25`; toner `4`; leave cable **blank**. Stocktake reason `Presentation storeroom check` → Review stocktake.
4. Preview shows **2 counted, 1 discrepancy**: paper 10 → 8.25, correction -1.75; toner 4 → 4, correction 0. Cable is not treated as zero.
5. Confirm stocktake. The completed report shows both linked observations, the recording administrator/time, preserved minimums 15/5 and the discrepancy. Print report opens normal browser printing when supported by your browser; no physical print is assumed.
6. Open A4 paper from the report. Store now holds **8.25**; Branch is still **4**. Stock History retains the -1.75 adjustment. Count history retains both the changed and matching observations. Cable remains **38.25** in Store.

Explain: one atomic session replaces several unrelated form submissions. If reviewed quantities/minimums change before confirmation, nothing in that session is saved; review again.

## 4. Receive, distribute and issue

1. On A4 paper → Receive, choose Store, quantity `10`, reference `DEMO-DELIVERY-01` → Receive stock. Store becomes **18.25**.
2. Open A4 paper → Transfer. From Store, To Branch, quantity `3.25`, reason `Presentation branch replenishment`, reference `DEMO-BRANCH-01` → Transfer stock.
3. Stock History shows one transfer ID with **-3.25** at Store and **+3.25** at Branch. Current Stock: Store **15**, Branch **7.25**, company total **22.25** before/after the transfer.
4. Issue `1.25` from Branch → Branch **6**. Attempt to issue `100` from Branch: insufficient-stock feedback appears and balances/history do not change.
5. Locations → Demo Branch shows stock positions and registered equipment/recipient information together.

Explain: transfer is distribution, not external receipt/consumption. An asset Item cannot enter these quantity workflows. Exact arithmetic supports fractional units without binary floating-point rounding.

## 5. Replace an assigned faulty laptop in one operation

1. Equipment → search `DEMO-LT-003` → open its tag. It is Assigned at Branch to Fictional Daniel.
2. **Replace equipment** opens that unit's recipient/location context and available spares.
3. Select `DEMO-LT-002`. Faulty unit destination **Demo Repair Room**; Spare destination **Demo Branch**. Problem `Keyboard failure`; Replacement reason `Keep branch work running` → Review replacement.
4. The paired panels show **LT-003 → Maintenance**, Branch → Repair Room, and **LT-002 → Assigned**, Store → Branch. Both asset tags stay distinct. Confirm the custody/location checkbox → Confirm replacement.
5. The saved replacement detail links both tags, the returned/new assignments and recorded movements/reason. Open LT-003: Maintenance, Repair Room, Unassigned. Open LT-002: Assigned, Branch, Fictional Daniel. Both workbenches link the replacement association.
6. Optionally Complete repair on LT-003, outcome `Keyboard replaced and tested`, destination Store. It becomes Available; its earlier replacement remains evidence and does not claim the unit is still in repair now.

Explain: one transaction reuses the existing return/repair/transfer/assignment managers. A claimed spare or changed recipient prevents partial completion. Blank destinations keep current physical location; the system never invents a move. This workflow requires an assigned faulty unit and a spare of the same asset Item.

## 6. Print an internal asset label

1. Open any tag → **Print asset label**. The label contains tag, item, brand/model and serial only when supplied. Older equipment does not need a manufacturer serial to have a searchable internal identity.
2. Equipment list → select LT-001 and LT-002 → **Print selected labels**. The sheet contains only those selected tags.
3. **Print labels** uses browser printing. A4 CSS gives two text-label columns and hides navigation/account controls. Check printer scale/margins and your paper or label stock before printing. The app does not print, scan or attach a physical label by itself.

## 7. Complete and selective demo cleanup

1. **Demo data controls** → choose DEMO-LT-004 under Equipment → Review selected equipment. The preview counts its custody/events/submission records. Typed `DEMO` deletes that registration and its demo history, not unrelated units.
2. Choose DEMO-PAPER under Items → Review selected items. The preview includes balances, counts, movements, both linked transfer sides and any affected stocktake links/empty headers. Typed `DEMO` removes the complete selected demo scenario. Other stock items stay unchanged.
3. A selected device's linked replacement headers are explicitly included. Unselected devices retain their own current custody/history. Shared stocktake sessions retain other items' observations; a session with no remaining observations is removed.
4. **Clear demo data** → review all dependent counts → type `DEMO` → Confirm clear entire demo workspace. Items/locations/categories/equipment/stock/history/stocktakes/replacements are empty, but the schema and login remain usable.
5. **Restore sample demo** → type `DEMO` → Confirm restore sample demo. Original fictional names/quantities return without changing your account. Old completed clear requests cannot erase the restored scenario.

Explain: these demo controls operate only on the strictly marked local inventory_demo connection. A separate Account menu → Local maintenance path can deliberately purge fictional data in a verified local inventory_management after terminal enablement; see README. The small confirmation-result ledger is retained deliberately for replay protection; it is not operational stock/equipment history. Do not run independent CLI writers or SQL editors alongside demo cleanup.

## Five-minute fallback

1. Dashboard: open one actual shortage and show the never-counted/maintenance/spare queues.
2. Start stocktake for Store: paper `8.25`, toner `4`, cable blank → Review → Confirm. Show one session, one discrepancy, unchanged cable and a printable report.
3. LT-003 → Replace equipment with LT-002, explicit Repair Room/Branch destinations → Review → Confirm. Open both linked tags.
4. Equipment select two tags → Print selected labels. Show optional serial-free identification.
5. Show a direct unused Delete and the Demo data controls Clear/Restore buttons. If time permits, perform typed Clear and Restore; the login survives.

## What changed

Direct row Delete and bulk cleanup are now usable from four listings. The isolated demo has complete/selective destructive controls. Batch stocktakes, linked equipment replacement and printable label sheets are new workflows, not renamed single-record forms. The dashboard is a real work queue. Existing exact stock arithmetic, history, permissions and lifecycle rules remain.

## Questions to expect

**Why can't I delete this working item?** Balances/history/dependencies preserve its meaning. Correct mistakes with documented movements or later physical observations, then Archive when eligible.

**What about old PCs recorded as stock?** Verify actual physical units, create the correct asset Item and register unique tags. Record a reasoned signed correction removing the erroneous stock representation, then archive the zero-stock legacy Item. Do not change a used type/unit or falsely count zero physical PCs.

**Does blank mean zero?** No. A blank stocktake input is uncounted and untouched. An entered zero is a real observation.

**Can somebody claim the spare while I review?** Yes; review is not a reservation. Confirmation locks/rechecks both units and rejects stale intent atomically. Different-administrator MariaDB tests observe the conflict waiting on real locks.

**Does retrying duplicate it?** Matching completed submission keys return the earlier result. Changed details are rejected. A new form/key represents new intent. Demo Clear/Restore retains replay protection.

**Are historical status panels current?** Replacement details describe the handover. Open a unit for its current state and later activity.

**Is printing guaranteed for our label printer?** No hardware integration is claimed. Use normal A4 browser printing and test the scale on your own printer/paper.

**Is history tamper-proof?** Model/service guards and restrictive foreign keys protect normal operations. Privileged SQL/bulk updates can bypass them. Demo-only deletion is deliberately separate from working audit handling.

## Honest limits

No saved stocktake drafts/offline capture (up to 200 submitted positions per session), recipient account directory, purchasing/approval flow, vendor ticket integration, scanner/barcode system or legal disposal approval. Normal cleanup supports one record type and up to 100 selected IDs; select-all covers the displayed page. Replacement needs a current assignment and a same-item available spare. Timestamps have second precision, without a claimed subsecond timeline. Print HTML/CSS and label selection were inspected; no physical printer output or attachment was verified.

## Local cleanup verification

Use a disposable server for destructive review, never real company data. The local maintenance workflow is described in README: enable the private eight-hour grant, open a row/bulk Delete review and choose Delete permanently with related data. Check the actual database and expanded scope, download affected data if needed, type PURGE plus that database name and acknowledge history removal. Cancel must leave the record intact. Reload after deletion to confirm it is gone. For a complete clean slate, use Account menu → Local maintenance → Review deletion scope, type the exact database name and accept all-history removal. The login stays usable and all catalogue/operational listings become empty. Demo Clear/Restore remains separate.
