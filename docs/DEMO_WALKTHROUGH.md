# Inventory demonstration

Use only fictional records in **inventory_demo**. Working Inventory keeps its audit history. This guide follows the implemented row actions, stocktake session, linked replacement, label and dashboard screens.

## Prepare the application

Install lockfile dependencies and build assets as described in README. Start your own normal local MariaDB server. Verify the active host/port/database before running normal pending migrations. Additive migrations introduce confirmation results, stocktake headers/entries, replacement associations and a separate recoverable-deletion state; never reset working tables to upgrade.

The latest read-only check confirms the recoverable-deletion migration is applied on working Inventory. On a separate clone, inspect migration status and apply normal pending migrations only after verifying your own target. Verification used a separately initialised disposable instance, not a replacement for your normal server. Do not change your working port to the test port to run a real presentation.

In the original project terminal:

```powershell
php artisan app:demo --account
npm run build
```

The command prepares only the fixed, marked `inventory_demo`, applies normal migrations there and privately sets your chosen demo login. Use your own email and a unique password at the hidden prompts (12+ characters, mixed case, number and symbol, at most 72 UTF-8 bytes). No shared default login exists and `.env` is not rewritten. Existing demo activity/accounts are preserved; a populated workspace is not silently reseeded. To recreate the sample, use the guarded demo command described below; there are no reset controls in the company interface.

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

Use the terminal before the presentation to recreate fictional data with `php artisan app:demo --reset --account` on the fixed marked demo connection. Confirm and privately choose the demo login again. The company interface has no reset controls. For an account-preserving local clear, use the guarded CLI tooling in README, then `app:demo` to restore the sample. Use names/tags rather than hardcoded IDs.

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

## 2. Delete, restore and Archive

1. Items → search `DEMO-TRIAL`, select both results → Delete. Cancel changes nothing; **Delete** moves them into Deleted Items, retaining operational history.
2. Sidebar → **Deleted Items**. Search/filter or select multiple records. Restore brings back exactly the selection; restore parents first or together. Previously archived records return to Archive.
3. Delete the fictional examples again. In Deleted Items choose **Delete permanently**. Check the named selection/dependency counts and acknowledge related-history removal where shown. Confirm only disposable fictional examples. This is irreversible.
4. Archive remains a separate listing action with existing eligibility checks; it does not move records into Deleted Items. Deleting equipment preserves custody until restored; it does not return the equipment. Location permanent removal is blocked when it would erase outside history.


## 3. Count several supplies in one stocktake

1. Sidebar Stock → **Stocktakes** → **Count stock**.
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
5. Locations → Demo Branch → Stock or Equipment shows the relevant positions or equipment/recipient information. Equipment filters stay in the Equipment section.

Explain: transfer is distribution, not external receipt/consumption. An asset Item cannot enter these quantity workflows. Exact arithmetic supports fractional units without binary floating-point rounding.

## Export the recorded stock and history

1. Current Stock → choose Demo Store or Below minimum → **Apply** → **Export → Excel (.xlsx)**. Check codes, units, exact quantities, minimums, shortages and the frozen/filterable header. The download includes every matching row, not just the visible page. CSV remains in the same Export control.
2. Stock History → choose a transaction/date range or search a reference → **Apply** → **Export**. Check signed changes and before/after quantities against the listing. Transaction, Operation, Reference, Reason and batch/transfer/session identifiers have separate columns. Movement numbers match the screen. A transfer retains separate outgoing/incoming rows and its linked locations.
3. A viewer can download the same read-only reports but cannot receive, issue or change records. An empty filter result downloads headings only. Exporting does not change stock or history.

Report dates and filenames use MYT. Excel files explicitly store codes/references and exact quantities as text, preserving leading zeros and decimals beyond Excel's numeric precision. Formula-like notes remain literal. For CSV, import identifiers/quantities as Text; formula-like text has a protective tab prefix. Do not treat either report as an import/backup format. Expand a notes row to read more than three displayed lines. See README for spreadsheet and live-data limitations.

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
3. **Print labels** uses browser printing. A4 CSS gives two QR-label columns and hides navigation/account controls. Check printer scale/margins and your paper or label stock before printing. The app does not print, scan or attach a physical label by itself.

## 7. Developer cleanup stays in the terminal

Full database clears are not a company-user workflow. The guarded `app:purge-inventory` command supports explicit local cleanup and an optional private JSON snapshot; see README for enablement and confirmations. Company administrators use Delete on the four record listings without environment settings or terminal steps.

## Five-minute fallback

1. Dashboard: open one actual shortage and show the never-counted/maintenance/spare queues.
2. Stocktakes → Count stock for Store: paper `8.25`, toner `4`, cable blank → Review → Confirm. Show one session, one discrepancy, unchanged cable and a printable report.
3. LT-003 → Replace equipment with LT-002, explicit Repair Room/Branch destinations → Review → Confirm. Open both linked tags.
4. Equipment select two tags → Print selected labels. Show optional serial-free identification.
5. Show one Delete confirmation, cancel it, then demonstrate confirmed deletion of fictional data.

## What changed

Direct row Delete and bulk cleanup are now usable from four listings. Full local resets are developer CLI operations. Batch stocktakes, linked equipment replacement and printable label sheets are new workflows, not renamed single-record forms. The dashboard is a real work queue. Existing exact stock arithmetic, history, permissions and lifecycle rules remain.

## Questions to expect

**What does Delete do?** It moves records and owned dependants to Deleted Items while retaining history. Restore is reversible; Delete permanently separately confirms irreversible removal. Outside-location conflicts block permanent deletion.

**What about old PCs recorded as stock?** Verify actual physical units, create the correct asset Item and register unique tags. Record a reasoned signed correction removing the erroneous stock representation, then archive the zero-stock legacy Item. Do not change a used type/unit or falsely count zero physical PCs.

**Does blank mean zero?** No. A blank stocktake input is uncounted and untouched. An entered zero is a real observation.

**Can somebody claim the spare while I review?** Yes; review is not a reservation. Confirmation locks/rechecks both units and rejects stale intent atomically. Different-administrator MariaDB tests observe the conflict waiting on real locks.

**Does retrying duplicate it?** Matching completed submission keys return the earlier result. Changed details are rejected. A new form/key represents new intent. Demo Clear/Restore retains replay protection.

**Are historical status panels current?** Replacement details describe the handover. Open a unit for its current state and later activity.

**Is printing guaranteed for our label printer?** No hardware integration is claimed. Use normal A4 browser printing and test the scale on your own printer/paper.

**Is history tamper-proof?** Model/service guards and restrictive foreign keys protect normal operations. Privileged SQL/bulk updates can bypass them. Permanent deletion is deliberate and separately confirmed; normal Delete retains recoverable history.

## Separate demonstration deployment and phone access

This is a setup checklist, not a deployment performed by this project update. Obtain approval before binding a server to the network, changing DNS/firewall settings, configuring TLS or using a hosted service. Use a separate checkout/server and fictional records; never publish the working site or copy company data, working credentials or its private environment file.

1. Follow README's fresh-clone requirements. Install from the committed Composer/npm lockfiles, copy `.env.example` to a new private `.env`, generate a new application key and build the frontend. Keep the web root at `public`, not the repository root.
2. Configure that checkout with its own MariaDB host, port and credentials. Limit the database account to the fictional `inventory_demo` workspace on a dedicated demo server. The existing `demo` connection fixes the database name to `inventory_demo` but reads **DB_HOST, DB_PORT, DB_USERNAME and DB_PASSWORD** from this private environment. There are no separate DEMO_DB settings. An empty demo server needs database-creation permission for that named schema and schema-migration permissions; never grant access to the working databases.
3. While provisioning locally, use `APP_ENV=local` and a fresh configuration-cache path as shown above. Verify the resolved host, port and `database.connections.demo` with `php artisan config:show database.connections.demo` in your own terminal, without sharing its credentials. Run `php artisan app:demo --account` interactively. It creates only the fixed demo database, refuses an existing unmarked database, applies normal migrations and privately configures your chosen login. Do not use `--reset` merely to update the code.
4. Serve with **DB_CONNECTION=demo**, **SESSION_CONNECTION=demo**, **DB_CACHE_CONNECTION=demo** and **DB_QUEUE_CONNECTION=demo** in that separate environment. Use a distinct SESSION_COOKIE and disable INVENTORY_LOCAL_MAINTENANCE. These settings isolate sessions/cache/jobs as well as inventory. For an approved hosted demonstration use APP_ENV=production, APP_DEBUG=false and HTTPS with SESSION_SECURE_COOKIE=true. The demo-provisioning command intentionally refuses production. Refresh that deployment's cached configuration after configuring it; do not reuse the working checkout's cache.
5. Choose an approved HTTPS hostname reachable from the phone's Wi-Fi/network, with DNS and a server listener configured by the environment owner. Set **only that demo checkout's APP_URL** to the reachable canonical address before printing QR labels. APP_URL creates links; it does not expose a server. `.test`, `localhost` and `127.0.0.1` on a phone do not automatically refer to this desktop. The loopback server above is intentionally desktop-only. Do not bypass certificate warnings or disable authentication to make a scan work.
6. Open the demo address on the phone, log in with a separate fictional account, use Find, and open an equipment record. Print/preview its label and scan the QR with the phone's ordinary camera. The QR should open that exact existing protected record, or normal login followed by its intended record. It contains a URL only, not credentials or recipient details. Changing status does not change its URL. Moving the demonstration address requires new labels or continued ownership of the old address.

On a physical phone, check login/logout, the navigation drawer, Find, Receive/Issue validation, multi-item selection, stocktake review/cancellation, assignment/replacement and Return for repair cancellation. Use only fictional records. Check that cancelling the latter keeps the assignment intact. Test both roles and narrow-screen tables, plus one scanned available and one archived record under the existing access rules. Check a label on the actual printer before attaching it.

No network listener, DNS, firewall, tunnel, TLS deployment, physical phone scan or physical printing is configured or certified by these instructions. Desktop responsive inspection and HTTP tests do not prove phone reachability, camera decoding or printer output.

## Honest limits

No persistent stocktake drafts/offline capture (50-row browser paging; up to 10,000 submitted count entries), recipient account directory, purchasing/approval flow, vendor ticket integration, dedicated scanner integration or legal disposal approval. Normal cleanup supports one record type and up to 100 selected IDs; select-all covers the displayed page. Replacement needs a current assignment and a same-item available spare. Timestamps have second precision, without a claimed subsecond timeline. Print HTML/CSS and label selection were inspected; no physical printer output or attachment was verified.

## Deletion verification

On disposable data, open single/bulk confirmations, cancel without changes, delete used stock/equipment, reload to confirm removal, check archived-record Delete and verify viewers have no mutation controls. Permanent deletion of a location with outside stock/equipment references must show one concise blocked reason and no destructive button. Check mobile/desktop layouts, token expiry, stale requests, rollback and replay protection. No maintenance/reset links should appear in the account menu or sidebar.

## Navigation review route

1. Open each grouped sidebar destination. Toggle compact mode: separators remain, and keyboard focus on Deleted Items shows its tooltip. At mobile widths, open the drawer. Viewers see neither Deleted Items nor mutation actions.
2. Current Stock → Receive, then Issue; an excessive issue shows Insufficient stock at this location. Transfer returns to the selected Item's Stock History. Cancel returns to Current Stock; there is no extra Current Stock shortcut beside availability.
3. Stocktakes → Count stock → choose Store → Show items. Enter one physical count, leave the others blank → Review count → Confirm count. Open the report, then use the compact Stocktakes back link. Repeat with multiple items to demonstrate the same workflow.
4. Stocktakes → Count history shows both session and independent observations. Search/filter and return using the single Stocktakes back arrow. There are no competing New stock count / Stocktake sessions buttons.
5. For an opening position or a minimum change, use Count an unlisted item or change a minimum inside the worksheet. This is the existing specialised one-item operation, not another main module.
6. Open Item/Location/Equipment details and use their parent links. Cancel an Item or Location edit back to the record. Replacement review now supports Cancel to the faulty unit as well as Start again.
7. Delete a fictional record → sidebar footer Deleted Items → Restore. Test bulk parent/child restoration together. Delete permanently is separately deliberate; inspect exact scope and acknowledge related-history removal. Hover/focus feedback identifies the actions. Deleted identities in history are labelled Deleted, not Archived.

Use the latest README for migration status: this navigation update adds/applies no migrations. Never test these mutations against working Inventory or Helpdesk.

## C-Com supplies workflow check (fictional database only)

Start A4 paper at Demo Store with 100 reams. Receive 20 → 120; issue 15 → 105. Stocktakes → Count stock → Demo Store → Show items. Enter 102 for paper and leave other items blank. Review shows 105 → 102 and -3; confirm and inspect the report, Current Stock, Stock History and Count history. Matching counts create observations without zero-value movements.

For a multi-item check, enter paper 102 and toner 12, leaving cable blank. Review → Edit counts; correct toner to 21 and verify paper/reason were retained. Review again → Confirm count. Search or page the worksheet to find other positions; values remain across pages. Blank cable remains uncounted. The specialised one-item review also supports Edit counts and retains the minimum.

For a stale-state demonstration, review paper 101 and toner 21, then receive one toner in a separate test browser tab. Confirmation must fail without changing paper. The worksheet reopens with the previous entries and one error. Cancel; paper remains 102, toner is 22 from the new receipt, and cable remains 50. Do not perform this test against working Inventory.


## Supervisor demonstration: identification, branches and replenishment

Use the verified disposable fixture or fictional records entered into a separately configured demo database; never seed working Inventory. For automated browser setup, `tests/EquipmentUsabilityMariaDbTest.php` accepts `INVENTORY_EQUIPMENT_BROWSER=tracking` only with its strict temporary-server/port/database guards. It creates a long-name asset Item, a branch with 24 available units and one maintenance unit, and paper physically counted from 12 to 4.25 with minimum 10. The temporary web server has its own APP_URL; the working environment is unchanged.

1. Register USE-01 without a serial, assign Fictional Amina, and open Print asset label. Explain that the tag identifies the physical unit while the QR opens its protected record. Check the configured URL first; ordinary phones cannot necessarily reach the local Herd hostname.
2. Open Return for repair, then Cancel: custody must remain Assigned. Open the same QR after later changes to see the current state rather than a stale printed status.
3. Open the branch → Print inventory. Show recorded paper and Available/Assigned/Maintenance units together, with recipients separated from physical locations.
4. Dashboard → View restock watchlist: paper 4.25, minimum 10, shortage 5.75 reams. Receive 5.75 using the row shortcut. The position becomes 10 and leaves the watchlist. Stock/Count History retains both the observation and receipt.
5. Replace USE-01 with an available same-item spare. Explain the linked handover while each unit retains its own identity/history.

The new functions reuse Blade controllers/routes, Eloquent Item/Location/Equipment/Assignment relationships, existing stock counts/minimums and the existing transaction services. They add no purchasing or forecasting module. Browser layouts were checked at 320/390/768/1280/1440px; print-preview automation was blocked, and no physical printer or phone scan was verified.
