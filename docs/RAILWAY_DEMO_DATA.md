# Fictional demonstration data on Railway

This is an explicit, one-time addition to the deployed Inventory prototype. It is not part of application startup or the default DatabaseSeeder. Never use `app:demo`, `--reset`, database clears or fresh migrations on Railway. The existing `app:demo` procedure remains local-only.

## Dataset

The Railway seeder reuses the local sample and existing stock, assignment, lifecycle, stocktake and replacement managers. It omits the accidental-record cleanup examples. All recipients and inventory records are fictional, identified by `DEMO-` codes/tags. Dates represent the actual time the sample is installed, not fabricated earlier transactions.

- Two categories, six Items (three stock Items, two asset Items and an archived legacy Item), five Locations and six physical equipment units.
- Headquarters contains Store and Repair Room. Branch and an unused room are separate Locations.
- Receipts, an ordinary issue, two linked stock transfers, physical counts, one completed stocktake and one two-item batch issue.
- Two available laptops, one assigned laptop, one under maintenance, a retired monitor and a disposed monitor.
- One linked laptop replacement followed by actual return and repair completion, plus separate assignment/return activity.

| Stock Item | Store recorded quantity | Branch recorded quantity | Store minimum |
| --- | ---: | ---: | ---: |
| DEMO-PAPER | 9 ream | 4 ream | 15 |
| DEMO-TONER | 3 cartridges | No recorded position | 5 |
| DEMO-CABLE | 38.25 metres | 12.25 metres | Not configured |

The opening stocktake records toner 4 and cable 38.25. The later batch issue takes one paper ream and one toner cartridge from Store, explaining the current toner quantity of 3. Its reference is `DEMO-DEPARTMENT-001`. Store paper and toner should appear below minimum.

DEMO-LT-001 and DEMO-LT-002 are available in Store after their earlier linked replacement, return and repair. DEMO-LT-003 is assigned to Fictional Daniel at Branch. DEMO-LT-004 is under maintenance in Repair Room after Fictional Mei returned it.

## Exact Railway procedure

1. Review and deploy the code containing `RailwayDemoSeeder` and the updated `DemoInventorySeeder` first. Do not add seeding to a build, release or start command. These changes are not automatically deployed by preparing this document.
2. Choose the Inventory application's correct Railway project and environment. Open its **MySQL database service**, then **Backups**, create a manual backup and wait for successful completion. Record its timestamp before proceeding. If backup creation is unavailable or fails, stop rather than seeding without a backup. See [Railway backups](https://docs.railway.com/volumes/backups). Avoid recording operations during this short installation.
3. In the Railway dashboard, right-click the **application service**, select **Copy SSH Command**, then execute that exact command with the Railway CLI. This opens the deployed container. Do not substitute `railway run`: that executes locally with injected Railway variables. See [Railway SSH](https://docs.railway.com/cli/ssh) and [Railway run](https://docs.railway.com/cli/run).
4. Inside that container, in the directory containing `artisan`, inspect only the non-secret effective connection values:

   ```sh
   php artisan tinker --execute='dump(["environment" => app()->environment(), "driver" => DB::connection()->getDriverName(), "host" => DB::connection()->getConfig("host"), "database" => DB::connection()->selectOne("SELECT DATABASE() AS name")->name]);'
   php artisan migrate:status --no-interaction
   ```

   Confirm `production`, driver `mysql`, the intended Inventory database and a private host ending in `.railway.internal`. The deployed database was previously configured as `inventory_management`; treat that as the expected name, not a newly verified value. Check these values against the intended database service in Railway. Stop if anything differs or migrations are pending. Do not print connection passwords/URLs, change `.env`, or change local configuration.
5. Identify the existing administrator, without reading password hashes:

   ```sh
   php artisan tinker --execute='dump(App\Models\User::where("is_admin", true)->get(["id", "email"])->toArray());'
   ```

   Replace the example host/email below with the **verified host** and **existing administrator email**. Confirm the database really is `inventory_management` before using this example. Run this single command inside the same Railway container:

   ```sh
   INVENTORY_DEMO_HOST='mysql.railway.internal' INVENTORY_DEMO_DATABASE='inventory_management' INVENTORY_DEMO_ADMIN_EMAIL='your-existing-admin@example.com' php artisan db:seed --class='Database\Seeders\RailwayDemoSeeder' --force --no-interaction
   ```

   These three variables apply only to this command. They are not database credentials. No password is supplied or generated. The seeder requires Railway environment/service IDs supplied by Railway itself, the production environment, MySQL, the explicitly matched private host and actual database, and an existing administrator. Helpdesk, Attendance and the local demo database are refused by name.
6. Sign in using your existing account. Check the table above in Current Stock. Search Stock History for `DEMO-DEPARTMENT-001`, inspect its two issue rows, and check the two transfer pairs. Open Stocktakes for the opening storeroom check. Open Equipment and the named laptop records to inspect status, location, recipients and Activity. Replacements should contain the linked LT-001 to LT-002 handover. Existing non-demo records and accounts should remain present.

## Safety and retries

The seeder inserts the sample in one database transaction. It never resets tables, changes accounts or updates existing inventory. An existing `DEMO-` code/tag, including archived/deleted records, causes refusal before sample insertion. Re-running after success therefore refuses rather than adding duplicate transactions. Missing administrators also cause refusal. A service/validation failure rolls back the new sample.

If the command fails, retain its error and inspect the cause. Do not remove existing records to bypass a conflict, loosen guards, or rerun with reset commands. A timeout/disconnected terminal does not prove failure: inspect the named records before retrying. Normal database auto-increment gaps after a rollback are harmless.

Automated checks use SQLite in memory. They verify balance/history continuity, exact fractional quantities, equipment states, replacement/stocktake/batch history, rollback, repeat refusal and preservation of existing accounts/records. The live Railway target and its backup have not been inspected or populated as part of preparation.
