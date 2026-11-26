# Inventory demonstration

Use fictional data in **inventory_demo**, never the working Inventory database. This guide describes the current Blade interface. It requires a local MariaDB/MySQL server, installed Composer/npm dependencies, a private application key and a production build (`npm run build`). No shared demo password exists.

## Prepare and open the isolated demo

In the ordinary project terminal, with your own configured local database credentials:

```powershell
php artisan app:demo --account
```

The command creates only `inventory_demo`, runs normal migrations there and prepares the fictional scenario. Enter your own email and a private password at the hidden prompts (12+ characters, mixed case, number and symbol; maximum 72 UTF-8 bytes). These credentials belong only to the demo account. No `.env` changes are made. Existing unmarked databases are refused. Your server user needs database-creation permission.

Then open a **separate PowerShell terminal** in the project and run:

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

Use the address printed by Artisan and sign in with the credentials just chosen. The fixed `demo` connection ignores `DB_DATABASE` and connection URL overrides. The session/cache/queue settings keep runtime database writes separate too. The unique, nonexistent config-cache path avoids accidentally loading cached working settings. Close this terminal after the demo; do not copy these overrides into the working `.env`.

Re-running setup preserves existing demo activity. To deliberately recreate **only the marked demo database**, stop its server, return to the original terminal and run `php artisan app:demo --reset --account`. Read the named database/server and explicitly confirm. This deletes the demo scenario, including its chosen account, and recreates it. Reset is refused outside local environment, for any other configured name, for an unmarked existing database or in noninteractive mode. Never substitute a working database or use a fresh/reset migration command.

## Starting state

| Record | Expected state before making further changes |
| --- | --- |
| A4 paper / DEMO-PAPER | Demo Store: 10 ream, minimum 15; Demo Branch: 4 ream |
| Printer toner / DEMO-TONER | Demo Store: 4 cartridges, minimum 5; matching physical count |
| Network cable / DEMO-CABLE | Store: 38.25 metres; Branch: 12.25 metres |
| DEMO-LT-001 | Available in Store, with earlier transfer/custody/repair history |
| DEMO-LT-002 | Available spare in Store |
| DEMO-LT-003 | Assigned at Branch to Fictional Daniel, Demo Operations |
| DEMO-LT-004 | Maintenance in Repair Room; prior Fictional Mei custody |
| DEMO-MON-001 / DEMO-MON-002 | Retired / Disposed; history retained |
| DEMO-TEMP | Unused available registration, safe cleanup example |

Quantities are recorded state, not live sensor readings. Repeated manual demonstrations change these starting values; use the confirmed demo-only reset when you need a reproducible restart.

## 1. Catalogue and safe cleanup

1. Categories → Add category. Code `DEMO-PRESENTATION`, name `Presentation supplies` → Save category. It appears in the list.
2. Select its Edit link, change the name to `Presentation stationery` → Save category. The updated name appears.
3. Manage record → Archive record. It disappears from the default list. Status → Archived → Apply; Manage record → Restore record. It is visible again under Not archived.
4. Items → Add item: code `DEMO-NOTEBOOK`, name `Notebook`, category Presentation stationery, type Stock, unit `piece` → Save item. Open its name for the empty stock overview. Edit item can correct unused catalogue details. Manage record can archive/restore this unused item too.
5. Categories → find `DEMO-UNUSED` → Manage record. Type `DELETE` → Permanently delete. The accidental category disappears; other categories stay.
6. Open Manage record for DEMO-PAPER. The page explains that recorded stock positions prevent deletion and that remaining stock prevents archiving. Do not bypass this. After stock has genuinely been reconciled/transferred to zero, an eligible legacy item may be archived without deleting its history.

Why: staff can correct accidental entries while transaction evidence and real holdings remain protected. Archive hides a record; retirement/disposal describe actual equipment lifecycle outcomes.

## 2. Count, replenish and distribute stock

1. Current Stock → search `DEMO-PAPER` → Apply. Store shows **10**, minimum **15**, Replenish and the last physical count; Branch shows **4**.
2. Open A4 paper. Its overview groups both locations, recent operations and contextual actions. New stock count preselects the item.
3. Select Demo Store; enter Physically counted `8.25`, Minimum stock `15`, Count reason `Presentation cupboard count` → Review count.
4. Preview shows Recorded **10**, Counted **8.25**, Correction **-1.75**. Confirm count returns to the Item overview showing **8.25** at Store.
5. Count history shows the observed quantities, reason and correction. Stock History contains the adjustment. A matching count would retain the observation without a zero movement.
6. From the Item overview select Receive, choose Demo Store, quantity `10`, reference `DEMO-DELIVERY-01` → Receive stock. Store is **18.25**.
7. Open A4 paper again → Transfer. From Demo Store, To Demo Branch, quantity `3.25`, reason `Presentation branch replenishment`, reference `DEMO-BRANCH-01` → Transfer stock.
8. Stock History shows the shared transfer ID with **-3.25** at Store and **+3.25** at Branch. Current Stock shows Store **15**, Branch **7.25**: company total remains **22.25** through the transfer.
9. Issue `1.25` from Branch → Branch becomes **6**. Attempt to issue `100` from Branch; the insufficient-stock error appears and the balance/history stay unchanged.
10. Locations → open Demo Branch. Inspect its stock and equipment with recipient/status information; filter equipment by Assigned.

Why: receipts/issues record known activity, physical counts reconcile differences, and linked transfers distinguish distribution from consumption. Four decimal places are accepted; display removes unnecessary zeros without floating-point conversion.

## 3. Faulty equipment and a spare

1. Equipment → search `DEMO-LT-003` → open its tag. State is Assigned, physical location Branch, recipient Fictional Daniel.
2. Return for repair closes that specific custody record and opens the existing repair form. It has **not** moved or repaired the unit yet. Choose Demo Repair Room; problem `Presentation keyboard fault` → Send for repair.
3. Workbench shows Maintenance, Repair Room, no current recipient, and the combined Activity feed. Select Find an available spare.
4. Open `DEMO-LT-002`. Transfer → Demo Branch, reason `Spare for DEMO-LT-003` → Transfer. Transfer changes physical location only.
5. Assign equipment: recipient `Fictional Daniel`, department `Demo Operations` → Assign. The spare is now Assigned at Branch; the faulty unit remains Maintenance with its independent history.
6. Return to DEMO-LT-003 → Complete repair. Choose Demo Store, outcome `Keyboard replaced and tested` → Complete repair. It becomes Available at Store; it is not automatically reassigned.
7. Inspect Activity for both units. It combines real custody and lifecycle facts, with actor, date, reason and location changes. Older facts are paginated. Edit details permits brand/model/serial corrections only.
8. Optional registration: Equipment → Register equipment, asset item Office laptop, location Demo Store, tag `DEMO-PRESENT-LT`, brand `Demo`, model `Pro 14`, status Available. The new tag is searchable. A duplicate tag is rejected. Manage record can delete it only while unused.

Why: a laptop's physical identity, custody and location are separate facts. No dedicated replacement wizard or old/new replacement relationship is claimed; reasons link the two units for this demonstration.

## 4. Retirement and disposal

Open DEMO-MON-001: Retired. Select Record disposal, reason/reference `Presentation disposal approval DEMO-01` → Record disposal. State becomes Disposed and retirement/disposal history remains. DEMO-MON-002 already demonstrates the completed state if time is short.

Available or Maintenance units can first be retired with a reason. Assigned units must be returned before retirement. Archive is a separate visibility action and cannot hide assigned equipment. Disposal records an outcome, not legal approval or certified destruction.

## What changed since the previous presentation

- One stock action area and clear Current Stock / Stock History / Count history tabs.
- Readable positions with minimums, shortages and last-count status; real Item/Location drill-downs.
- Safe unused-record deletion and dependency-aware Archive/Restore instead of accumulating accidental catalogue records.
- Equipment state/location/recipient workbench, safe metadata editing and one combined paginated Activity feed.
- Return-for-repair and same-item spare links connect existing safe operations.
- Reasoned stock correction, separate fictional demo setup and private account configuration.

## Five-minute fallback

1. Current Stock: show paper/toner shortages and exact fractional cable quantities.
2. Open A4 paper → New stock count → Review → Confirm; point out count evidence and correcting movement.
3. Transfer a small valid amount Store → Branch; show paired history and unchanged total.
4. Open DEMO-LT-003 → Return for repair → choose repair destination → Find an available spare. Show DEMO-LT-001's existing full lifecycle if time is short.
5. Show DEMO-MON-002 Disposed and an unused record's guarded cleanup page. Finish with administrator-only writes and preserved history.

## Reasonable supervisor questions

**Can staff accidentally issue too much?** Server checks reject negative stock inside the locked transaction. UI availability is informational and rechecked on save.

**What stops double clicks?** Persistent submission keys replay matching completed operations and reject changed details. A new form/key represents a new intent; this is not duplicate-document matching.

**Can two people assign the same laptop?** Equipment locking plus the unique active reservation prevents two open custodians. Separate-process MariaDB tests verify the competing operations.

**Can old PCs be converted into assets?** Used stock types/units cannot be rewritten. First verify physical units, register them under a correctly classified asset Item, then record a reasoned signed correction removing the erroneous stock representation and archive the zero-stock legacy Item. Do not falsely claim a physical count of zero PCs or erase old movements.

**Why not delete old transactions?** They explain the current state and who recorded it. Corrections add evidence. Model guards are not a tamper-proof database security system; privileged SQL can bypass them.

**Does it track daily consumption automatically?** No. Known receipts/issues and periodic counts update recorded balances. Minimums are per position, not forecasts or purchase orders.

**Does Return move equipment?** No. Transfer or an explicitly chosen repair destination records physical movement. Cancelling after Return for repair leaves an Available unit at the previous location until another deliberate action.

## Limits to state clearly

No purchasing/accounting, depreciation, repair-vendor integration, legal disposal approval, recipient account directory, automatic replacement wizard or bulk cleanup. Activity dates are precise to seconds; same-second ordering is stable for display but not evidence of subsecond sequence. Catalogue metadata uses ordinary last-write-wins edits, and hierarchy checks do not claim concurrent reparenting guarantees. Direct SQL/bulk writes bypass model protections. The demo reset path has guards and confirmation but is destructive to the explicitly named demo database; it is never a working-data maintenance tool.
