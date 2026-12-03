# Inventory Management study guide

This guide describes the implemented application, including physical counts, linked stock transfers and equipment lifecycle actions. Read it with PhpStorm open. The quick route is sections 1, 6, 12 and 16. For a fuller study session, work through the code checkpoints as well as the text; allow roughly 45–75 minutes. Practise explaining a concrete example and follow the code when a detail is unclear.

## 1. One-page project overview

The system answers two different questions. For office supplies, it records how much stock should remain at each location and lets staff reconcile that figure with a physical count. For equipment, it follows the identity, physical location, availability and custody of each individual unit.

An **Item** is a catalogue definition, such as A4 paper or a particular laptop model. A stock item can have quantities at several locations. An asset item can have many individually registered **Equipment** records. Ten laptops of the same model are ten equipment records, each with its own internal tag, rather than a stock quantity of ten.

Administrators maintain categories, locations and items; receive, issue, count and transfer stock; and register, assign, return, move, repair, retire and record disposal of equipment. Viewers inspect listings and history but cannot submit changes. The application has session-based login, no public registration, and a simple administrator gate instead of a permissions package.

A stock balance is the current recorded position for one item/location pair. Stock movements explain quantity changes. A physical count adds an observation with recorded quantity, counted quantity, difference, reason, administrator and confirmation time. If the quantities differ, the existing adjustment logic records a correction. An exact match still produces a count record, but not a fictitious zero-quantity movement.

A stock transfer is one linked operation with two movements: stock leaves the source and enters the destination. Both sides commit together. History identifies the shared transfer and both locations; it does not present the destination side as an unrelated purchase.

Equipment location and custody are separate. Moving a unit changes where it physically is; an assignment records who has it. A physical transfer can preserve an assignment. An assigned unit must be returned before it is sent for repair or retired. Repair completion can make it available in storage again. Retirement removes it from normal use; recording disposal is a later, distinct action. Neither deletes the equipment or its history.

The implementation uses Laravel controllers and Form Requests at the HTTP boundary, services for transactions, Eloquent relationships for data access, and Blade/Tailwind for the interface. Decimal arithmetic uses scaled integers; history uses foreign keys and model guards; repeated actions use persistent submission tokens. Transactions and row locks keep competing operations consistent.

For the demonstration, show one stock example and one equipment example. Explain what the recorded balance means, show a discrepancy being corrected, move a spare to a branch, then show how a broken unit can be repaired without losing its identity. The prototype does not automatically measure consumption, manage repair vendors or integrate with Helpdesk.

## 2. Stock and equipment solve different business problems

### Consumables are quantities

A company may receive five boxes of paper and issue two boxes to a department. Those recorded transactions are useful, but staff may consume paper without entering each small use. A positive balance therefore means a recorded quantity, not a guarantee that the cupboard contains exactly that amount now.

A periodic count handles that reality. An administrator selects the item and location, sees the recorded quantity, enters the physical count, reviews the exact difference and confirms with a reason. The observation becomes part of the audit record. A later issue, receipt or transfer can change the balance again. The count remains a historical observation rather than being overwritten.

For example, the system records 10.5 boxes and the administrator finds 8.25. The discrepancy is -2.25 boxes. Confirmation records the observation and an adjustment taking the balance to 8.25. The application does not invent individual consumption entries to explain those missing boxes. The reason describes the correction at the level actually known.

Unit of measure matters. If staff count boxes, they must use boxes consistently; they cannot enter sheets into a balance measured in boxes. Fractional units are supported, but automatic unit conversions and package sizes are not. The catalogue workflow prevents type/unit changes after a stock balance or movement exists.

### Equipment is a physical identity

An asset Item describes a kind of equipment. Equipment describes one actual unit. The asset tag is the internal identifier used to find it, including when the manufacturer supplied no serial number. The optional serial is useful evidence but does not replace the unique tag and is not globally unique in this prototype.

Suppose two laptops share the same item, brand and model. One can be assigned at a branch while the other remains available at headquarters. Their locations, assignments and repair histories are independent. A replacement must use the spare's own record; editing the broken laptop's tag to represent the spare would destroy the meaning of its history.

Equipment has a current location because one physical unit has one current position. Items do not have that field: one catalogue type can describe units in different places. Likewise, stock quantity belongs to an item/location balance, not the Item catalogue row.

### Location, custody and availability

- **Where is it?** Equipment.location_id points to a Location.
- **Who has it?** The open EquipmentAssignment identifies a recipient and optional department.
- **Can it be allocated?** Equipment.status and current eligibility determine allowed actions.
- **What happened?** Assignments and equipment events explain custody and lifecycle changes.

An assignment does not secretly move the equipment. A return does not secretly transfer it to headquarters. Staff record a physical movement separately, or choose a destination on a repair action when that action includes a move. Transfer explicitly changes location while leaving custody unchanged.

**Checkpoint:** Find Item::equipment(), Equipment::item() and Equipment::location(). Explain why moving one registered laptop must not update the Item record.

## 3. Actual technology stack

Installed versions were checked from Composer and npm rather than inferred from a starter template.

| Component | Inspected version / role |
| --- | --- |
| PHP | 8.4.24, 64-bit CLI; composer.json declares ^8.3 |
| Laravel | 13.42.0; routing, auth, validation, database layer and Blade |
| MariaDB | 10.4.32 locally; application tables use InnoDB |
| SQLite | In-memory database for normal automated tests |
| Blade | Server-rendered HTML and reusable components |
| Tailwind CSS / Vite plugin | 4.3.5; utilities and CSS build integration |
| Vite | 8.3.8; frontend production build |
| Laravel Vite plugin | 3.2.1 |
| Pest / Laravel plugin | 5.3.7 / 5.0.1 |
| Laravel Pint | 1.32.3; PHP formatting |
| Faker | 1.24.1; fictional test fixtures |
| Mockery | 1.6.15; testing tool available in the project |
| Boost / Pail / Pao / Tinker | Development tools, not inventory features |
| concurrently | 10.0.7; development process convenience |

The inspected Node installation was v26.5.0. Another developer should follow README requirements and locked package compatibility rather than assume that exact local version is mandatory. Composer/npm lockfiles determine repeatable resolution; use install/ci rather than updating versions during setup.

There is no React or Vue application and no Livewire package in the current architecture. Small JavaScript behaviours handle navigation, stock displays and submit-button interaction. No new charting, role-management, barcode or external integration package was added. Optional tooling in a manifest is not evidence that the UI uses a separate frontend framework.

Tailwind supplies shared input/button/table styling. Custom CSS defines the compact shell, sidebar modes, responsive tables and a few layout rules. At small widths, tables become labelled rows/cards instead of forcing the whole page to scroll horizontally. The pages are still ordinary Blade templates.

The browser is a presentation layer, not the authority for quantities or permissions. A disabled button can improve interaction but cannot prevent a crafted POST. A JavaScript quantity display is a page-load snapshot. Services recheck current database state when saving.

## 4. Repository map and PhpStorm navigation

```text
app/Models/                         Catalogue, stock and equipment records
app/Http/Controllers/               Route entry points
app/Http/Requests/                  Validation and request authorisation
app/Console/Commands/               Private administrator provisioning
app/Providers/AppServiceProvider.php manage-inventory gate
app/StockManager.php                Stock arithmetic and transactions
app/EquipmentAssignmentManager.php  Custody changes and replay checks
app/EquipmentLifecycleManager.php   Transfer, repair and retirement events
app/QuantityFormatter.php           Decimal-string display
bootstrap/app.php                   Application/middleware bootstrap
config/                            Framework and connection configuration
routes/web.php                     Authenticated read/write routes
resources/views/                   Blade pages and shared components
resources/css/app.css               Tailwind and compact layout rules
resources/js/app.js                 Sidebar, drawer and form behaviours
database/migrations/                Ordered schema changes
database/factories/                 Fictional automated-test data
tests/Feature/                      Isolated application and HTTP tests
tests/*MariaDb* and *Worker.php      Opt-in engine/concurrency checks
docs/                              Study guide and code map
README.md                          Setup and operational notes
```

Start with a named route in routes/web.php. Jump to its controller, Form Request and service method. Follow the models touched by that operation. This is easier than reading every migration before understanding a use case.

In PhpStorm, use Search Everywhere to find a class or filename, navigate to declarations from method calls, and use Find Usages on count(), transfer(), record(), assign() or returnEquipment(). Search for a route name such as counts.store to connect Blade to the HTTP route. Search a table name in database/migrations to find its original schema and later alterations.

Use INVENTORY_CODE_MAP.md for exact responsibilities. Do not implement business changes in vendor, node_modules, public/build or storage/framework/views. Those are dependencies/generated output. A compiled Blade problem must be fixed in its source template.

## 5. Tables, keys and Eloquent relationships

### Catalogue

**item_categories** has an id primary key, unique code, name, optional description, active flag, timestamps and soft deletion. ItemCategory::items() is one-to-many. A category groups catalogue definitions; it does not own a stock quantity.

**items** has id, unique code, required item_category_id, tracking_type (stock/asset), unit_of_measure, name, optional description, active flag, timestamps and soft deletion. Item::category() retains archived categories with withTrashed(). stockBalances(), stockMovements() and equipment() are its existing inverse relationships. Counts and transfers point to their Item through their own belongsTo methods.

**locations** has id, unique code, name, nullable parent_id pointing to another Location, optional description, active flag, timestamps and soft deletion. A null parent means top-level. A location cannot parent itself or become a descendant of itself. Its saving guard walks ancestors, including archived ones, to reject cycles.

**equipment** is the singular table name used for individual units. It has id, item_id, unique asset_tag, optional serial_number, brand, model, location_id, status, timestamps and soft deletion. Foreign keys restrict hard parent deletion. Equipment::item() and location() include archived parents so old references stay meaningful.

Registration supports Available, Maintenance and Retired as initial intake statuses. Assigned and Disposed are not registration choices. An initial maintenance/retired unit represents existing equipment entering the system in that condition; the application does not fabricate its pre-registration history. New registrations append a Registered event in the same transaction, recording the actor, initial state and location. Existing records are not backfilled; their creation timestamp remains visible. Registered is a history label, not a permitted lifecycle action. Subsequent changes use controlled actions.

### Stock state and history

**stock_balances** has a unique item_id/location_id pair. quantity is DECIMAL(18,4); minimum_quantity is nullable DECIMAL(18,4). It is current recorded state. A null minimum means no threshold was configured, not proof of adequate stock. The minimum belongs to this position, not every branch globally.

**stock_movements** records item_id, location_id, optional user_id, type, signed quantity_change, quantity_before, quantity_after, occurred_at, reason, reference and optional unique submission_key. Receipt, issue and adjustment remain the underlying movement types. A transfer links an issue to a receipt instead of rewriting the original enum.

**stock_counts** stores item_id, location_id, user_id, nullable movement_id, recorded_quantity, counted_quantity, signed difference, optional minimum snapshot, reason, occurred_at and unique submission_key. movement_id can be null when no correction was needed. The observation still says who checked the position and what they found at confirmation time.

**stock_transfers** stores item_id, from_location_id, to_location_id, user_id, quantity, reason, optional reference, occurred_at and unique submission_key. issue_movement_id and receipt_movement_id reference the paired movement rows and are individually unique. issueMovement()/receiptMovement() expose those links. StockMovement::outgoingTransfer()/incomingTransfer() let history recognise either side.

Count and transfer models reject normal Eloquent updates/deletes. Corrections are new operations, not edits erasing an earlier event. Restrictive foreign keys retain references to users, locations and movements.

### Equipment custody and lifecycle

**equipment_assignments** permanently stores equipment_id, recipient_name, optional recipient_department, assigned_at and assigned_by. Return adds returned_at and returned_by. Nullable unique active_equipment_id reserves a unit while assigned. Return clears that marker but retains the permanent link and custody facts.

The two equipment references serve different purposes. A unique equipment_id on the whole history table would prevent a second assignment forever. With no unique active marker, a mistake could create multiple open reservations. A nullable unique marker permits many completed records but only one reservation at a time.

**equipment_events** records equipment_id, user_id, action, from_location_id, to_location_id, status_before, status_after, reason and occurred_at. Actions are transfer, repair, complete-repair, retire and dispose. A repair may also include a physical destination. Its action label explains the lifecycle change; its locations explain the movement. With no move, both location references are the same.

**equipment_submissions** has a globally unique equipment key, action, user_id and exactly one result: assignment_id or event_id. It does not replace history. It remembers which successful action a request produced. The model creation guard requires one result; database foreign keys require that result to exist. New actions share the old namespace, so one token cannot mean both an assignment and a repair.

**users** supplies authenticated accounts and recording-user references. is_admin controls the single write gate. Assignment recipients are simple person/demo details, not User accounts, and gain no login access. Other Laravel tables support sessions, cache and queues rather than inventory business facts.

### Relationships versus constraints

Equipment::assignments() returns a HasMany query definition, not an array embedded in the row. currentAssignment() adds returned_at is null. EquipmentEvent::fromLocation() explicitly names a non-default foreign key. These definitions navigate related records without copying every display name into equipment.

A foreign key is enforced by the database; an Eloquent relationship is a PHP query rule. Neither automatically creates the other. withTrashed() changes which related rows can be read. It does not restore an archived item or make it eligible for new stock operations. Historical visibility and current eligibility are separate decisions.

**Checkpoint:** Trace one StockTransfer to both movements and locations, then one EquipmentAssignment to its equipment and recording users. Identify which facts remain after return.

## 6. Request flow: from a button to reliable records

### The shared pattern

1. Blade generates a named route, CSRF token and, for repeat-sensitive writes, UUID submission key.
2. Web middleware handles sessions and request-forgery protection.
3. auth requires sign-in; can:manage-inventory protects administrator writes.
4. A Form Request authorises and validates supported input.
5. The controller passes validated values and the authenticated user to a service.
6. The service locks current rows, checks eligibility, calculates exactly and writes state/history in one transaction.
7. The controller redirects to a read page with a concise result message.
8. Blade escapes text and displays related records and formatted quantities.

A controller must not accept assigned_by or user_id from the form as the recording actor. Those facts come from the session. Hidden inputs are still user input; being invisible does not make their values trustworthy.

### Physical count: preview then confirm

GET /stock-counts/create calls StockCountController::create(). options() supplies eligible items, locations, recorded availability, saved minimums and a new token. Query parameters can preselect a Current Stock position. The browser shows its page-load quantity, which will be checked again on confirmation.

POST /stock-counts/preview uses StockCountRequest and StockManager::previewCount(). That method validates eligibility and exact non-negative quantities, reads the recorded balance and calculates the difference with the existing integer parser. The response displays Recorded, Counted and Correction before writing operational records.

The confirmation carries the count and the recorded quantity reviewed. POST /stock-counts calls StockManager::count(). It locks Item and Location, checks for a previous submission, and reads the balance under that serialisation. If the current recorded quantity differs from the reviewed quantity, the administrator must review again rather than overwrite intervening work.

For a non-zero discrepancy, count() calls adjust() instead of copying stock mutation logic. The adjustment records before/after values and reason; StockCount links to it. The balance minimum becomes the confirmed value. A zero discrepancy records an observation without calling adjust() with zero.

### Linked stock transfer

GET /stock-transfers/create shows the form. POST /stock-transfers validates through StockTransferRequest and calls StockManager::transfer(). It locks the item and relevant locations, checks replay, and calls issue() for the source and receive() for the destination inside an outer transaction.

Both movements use one operation time, actor and reason/reference. StockTransfer links them. If the destination overflows after the source issue, the outer rollback removes the source change too. Two unrelated HTTP calls would not provide that all-or-nothing guarantee.

### Register, assign and return

EquipmentController::store() accepts StoreEquipmentRequest. It locks the Item/Location, rechecks active asset eligibility and creates one unit. Duplicate tags are checked in validation and by a unique database index. A late uniqueness conflict becomes a field validation message.

EquipmentAssignmentController::store() calls EquipmentAssignmentManager::assign(). Its record() wrapper locks equipment and checks the ledger before a new action. Assignment requires availability and eligible parents, creates custody history and sets status to assigned.

EquipmentAssignmentController::update() calls returnEquipment() using the assignment in the route. It does not guess which assignment an old form intended. The service checks that specific assignment is active, adds return facts, clears active_equipment_id and sets equipment available. Matching recorded retries perform none of those writes again.

### Lifecycle actions

/equipment/{equipment}/actions/{action} uses EquipmentActionController. The route restricts action to five supported values. create() checks availableActions() before showing a form. EquipmentActionRequest validates reason/outcome, destination where appropriate and token.

EquipmentLifecycleManager::record() locks equipment, item and relevant locations, checks replay, then validates the current transition. It creates an EquipmentEvent with before/after state, calls Equipment::applyEvent(), and saves the submission result reference atomically.

applyEvent() verifies the event is new, belongs to this unit, matches current state and is its latest event. A private applyingEvent flag permits that controlled save. Ordinary Eloquent updates cannot silently replace location or change lifecycle status. Assignment/return retain their existing history-consistency guard.

## 7. User-facing features and practical examples

### Login, accounts and navigation

Login validates email/password and uses Laravel's session guard. Email is trimmed/lower-cased. Failures are limited by an email/IP key, with an additional route throttle. Success regenerates the session identifier. Logout invalidates the session and regenerates CSRF state.

No public sign-up exists. app:create-admin privately provisions an account; app:promote-admin promotes an existing account after confirmation. Both verify the intended database. Passwords do not belong in committed commands, seeders or documents. A viewer stays read-only until a deliberate authorised account change.

The desktop sidebar collapses to icons with accessible labels/tooltips and remembers preference in localStorage. Mobile uses a drawer. Account controls and keyboard focus styles remain. A hidden link is only presentation: the server still forbids a viewer's crafted POST.

### Dashboard and catalogue

The Dashboard is an operational work queue: low recorded stock, never-counted positions, maintenance and eligible spares, plus recent stocktakes/replacements and movements. Each queue links to matching filtered records. It does not forecast consumption or combine different units.

Categories, Items and Locations have searchable, paginated listings and administrator create/edit forms. Codes are unique and normalised to capitals. Item category is required. Parent location is optional and cycle-protected. Existing archived references can remain meaningful without becoming eligible for unrelated new actions.

Choose Stock for quantities such as paper boxes, cable metres or cartridges. Choose Asset for individual laptops, monitors or furniture. Receiving an asset Item as consumable stock is rejected server-side; a misleading browser selection cannot override that rule.

### Current Stock, receipt and issue

Current Stock lists recorded quantities per item/location, with in-stock, out-of-stock and below-minimum filters. A null minimum is not included in the below-minimum comparison. Zero balances remain visible instead of being deleted and losing references.

Receive increases a quantity; Issue decreases it. Four-place decimal inputs are supported. Issuing more than available is rejected. A receipt at headquarters does not make its quantity available at the branch. Reference/reason provide delivery or request context without a purchasing subsystem.

An issue can represent a sensible bulk release to a department. Staff are not expected to record each sheet or small use. Periodic counts complement known transactions when consumption is not continuously recorded.

### Physical counts and minimums

Open Count stock in the Current Stock action area, or from an Item/Location overview with context preselected. See the selected recorded quantity before counting. Saved minimums are reused, so staff do not retype the existing threshold. Deliberate clearing is visible in the preview; the guidance says blank removes the minimum.

Enter a count in the existing unit and a reason such as Weekly cupboard count. Review the correction and confirm. A positive discrepancy increases stock; a negative one reduces it. Zero is a valid observation. Zero difference is also valid, so counts remain readable separately from movements.

The recorded date is confirmation time, stored in UTC and displayed in Malaysian time. There is no offline/backdated count-import workflow. Do not say the system knows exactly when consumption occurred between two observations.

### Transfers and Stock History

Transfer between headquarters and a branch in one operation. It rejects same source/destination, asset Items, non-positive quantities, invalid references and ineligible locations. One side cannot survive a failure on the other.

Stock History labels the linked sides Transfer out and Transfer in, displays a common Transfer # and both locations, and retains normal movement details. The Transferred filter shows both sides. Received/Issued filters exclude transfer sides so internal movement is not mistaken for an external receipt/issue.

Dates display in Malaysian time. Date filters convert Malaysian calendar boundaries to UTC. Quantity display trims zeros without changing stored precision: 8.2500 becomes 8.25 while 2.1234 remains 2.1234.

### Equipment registration and finding old units

Register one unit with unique internal tag, optional serial, brand, model, asset Item, Location and initial intake status. The company can attach a physical tag to an old unlabelled device. Print asset label produces a browser-printable identity label; selected Equipment rows produce a label sheet. It does not scan codes or physically attach labels.

Search by tag, serial, brand, model or item code/name. Filter by item, location or status. Open the tag for state, custody controls and a single paginated Activity feed combining assignments, returns and lifecycle events. Archived equipment remains inspectable through the Records filter. Long valid text is bounded without covering account controls or forcing horizontal page scroll.

### Assignment, return and lifecycle

Available eligible equipment can be assigned with required recipient name and optional department. These are simple details, not a client database or login account. Use fictional recipients in demonstrations/tests.

Returning closes a specific assignment once. Its original recipient, assignment date and assigning user remain; returning user/date are added. Later assignments therefore do not overwrite previous recipients, and old return forms cannot close newer assignments.

Transfer changes physical location with old/new location, reason, time and actor. Assigned equipment keeps its recipient. Maintenance equipment can move physically while staying under maintenance. Retired/disposed units cannot be transferred as normal operational stock.

Send for repair requires Available, so return assigned equipment first. Enter the problem and optionally destination. Status becomes Maintenance. Complete repair requires Maintenance, an outcome and optional destination; status becomes Available. No vendor, warranty or external repair ticket is invented.

Retire accepts Available or Maintenance, with a reason such as obsolete or beyond economical repair. Retired equipment cannot be assigned or completed as normal repair. Record disposal is a distinct later action changing Retired to Disposed. Neither deletes identity/history. A disposed unit's location is its last recorded location, not evidence of a usable spare there.

## 8. Rules worth explaining

| Rule | Why it exists |
| --- | --- |
| Stock and assets have different workflows | Quantities and physical identities answer different questions |
| One balance per item/location | Two answers for one position would be ambiguous |
| No negative balances | Recorded stock must support the issue at that location |
| Fixed decimal precision | Fractional units must not drift through floating-point calculations |
| Counts retain recorded and observed values | Staff can explain the discrepancy instead of seeing a replaced total |
| Count confirms the reviewed quantity | Another administrator may have changed stock after preview |
| Matching count has no zero movement | Observation and quantity change are different facts |
| Transfer commits both sides | Internal distribution must not lose/create company-wide stock |
| Unique asset tag | Similar-looking units still need individual identities |
| Optional serial | Older devices or furniture may not have one |
| One active assignment | A unit cannot be allocated twice simultaneously |
| Location differs from custody | Physical movement does not decide who is responsible |
| Return before repair/retirement | A unit cannot be assigned for use and unavailable for use simultaneously |
| Controlled status/location actions | A bare edit would hide why and when state changed |
| History is normally immutable | Corrections should add evidence instead of erase decisions |
| Same key means same request | Retries must not repeat a completed operation |
| New key means new intent | Legitimate later actions must remain possible |
| Archived references remain visible | Old transactions must not become meaningless |

A rule may belong at several boundaries. A form requires a reason; a service checks current state under locks; a unique index stops a racing duplicate. None makes the others redundant. Equally, do not claim every rule is a database constraint: eligibility and most transitions are application rules protected by services/models.

## 9. Transactions, locks, precision and idempotency

### All-or-nothing operations

A transaction groups writes into one commit or rollback. Receipt changes a balance and inserts a movement. A count can add an adjustment, change a minimum and insert an observation. Transfer changes two balances and creates linked history. Equipment actions add an event, update state and record the submission. Partial success would misrepresent each operation.

Calling issue(), receive() or adjust() inside an outer transaction does not make those changes independent. If the later metadata insert fails, the outer rollback removes earlier changes too. Tests inject failures to prove this rather than merely assert that DB::transaction appears in the source.

### Lock decisions made from current state

A transaction alone does not prevent two administrators reading the same availability. lockForUpdate() makes conflicting work wait. Stock uses the Item row as a serialisation point, even when no balance row exists yet. Relevant Location/balance rows are also locked as needed.

Equipment uses its Equipment row. A repair and assignment cannot independently decide that the same unit is available. In real MariaDB verification, an assignment waiting behind repair saw Maintenance and was rejected. A repair waiting behind physical transfer recorded the newly committed source location.

Item locking serialises operations across its locations. This is conservative and understandable but can limit throughput. Related-row locks can also create contention. Consistent ordering reduces deadlock risk; bounded retries handle recoverable deadlocks. This is not evidence that every high-volume load pattern has been tested.

### Exact decimal arithmetic

DECIMAL(18,4) permits fourteen whole digits and four fractional digits. parseQuantity() turns accepted integer/decimal strings into integer ten-thousandths: 2.2501 becomes 22501. Arithmetic uses integers; formatQuantity() returns a four-place string. PHP floats, scientific notation and excess precision are rejected rather than silently rounded.

Signed non-zero adjustments are supported. Receipt/issue and transfer inputs must be positive. Counts/minimums may be zero but not negative. The resulting balance cannot exceed the supported maximum. The implementation requires the documented 64-bit PHP environment.

QuantityFormatter::format() is display-only. It trims fractional zeros on strings, without dividing through a float. It does not decide sufficiency or calculate corrections. Keep those decisions in StockManager.

### Remember a completed request

A submission UUID identifies one intended action. It is not a CSRF token: CSRF protects session/request context; submission keys protect against repeated business effects.

A matching completed request returns its earlier result without changing state, dates or history. Identity checks include meaningful fields: item/location/quantity/actor/reason, or equipment/action/recipient/assignment. A reused key with different details is rejected. A fresh key is a new action even if its values happen to resemble a previous action.

Equipment shares equipment_submissions. Assignment/return results reference EquipmentAssignment; lifecycle results reference EquipmentEvent. A single key namespace prevents the same token meaning an assignment on one unit and a repair on another. Ledger and business writes commit together.

Unique-key races are handled after rollback. If different equipment rows let both operations progress to the token insert, the losing transaction rolls back, reads the winning submission and compares details. Matching means replay; different means validation error. A disabled submit button alone cannot achieve this.

Count and stock-transfer ledgers have their own unique keys and identity checks. Failed operations do not consume completed-result tokens. Existing internal receive/issue/assignment APIs retain optional-token compatibility; callers omitting keys are non-idempotent. New workflow entry points require keys.

### Actual verification boundary

Normal tests use SQLite memory with foreign keys enabled. They cover permissions, input, state transitions, replay after complete cycles, exact arithmetic, history protection and injected rollback failures.

InventoryWorkflowMariaDbTest creates a strictly prefixed disposable database, runs migrations and fictional HTTP workflows, then starts separate PHP workers on separate MariaDB connections. It observes InnoDB LOCK WAIT before releasing the parent. It does not call two sequential operations and label them concurrent.

Verified cases include competing counts, competing stock transfers, assignment versus repair and physical transfer versus repair. Existing stock/equipment engine tests cover further first-receipt and token cases. This is focused verification, not sustained load, failover, backup restoration or every server version.

Final verification for this implementation: 357 normal tests with 3,262 assertions; three separate opted-in disposable MariaDB tests with 201 assertions in total; Pint, production build and whitespace checks passed. Browser inspection covered 16 fictional rendered page variants at 1440, 1280, 768, 390 and 320 pixels, without raw Blade fragments or page-level horizontal overflow. Minimum reuse and mobile navigation were also checked interactively. These browser pages were exported from isolated tests: backend writes were verified separately through HTTP tests, not by modifying working records through a browser.

## 10. Earlier defects and improvements

- Listing templates once exposed raw Blade fragments beside action text. Template corrections and final-HTML tests addressed the problem. Valid-looking source is not proof that compiled output is clean.
- MariaDB could automatically modify a movement timestamp. Event times now use explicit UTC DATETIME and connection UTC. Conversion was a forward migration, not a database reset.
- Registration originally had no movement/lifecycle actions. Controlled events now explain why location/status changed. Ordinary Eloquent location/lifecycle edits are rejected.
- Preventing simultaneous assignment did not protect old completed requests. The ledger now makes matching requests harmless even after return/reassignment cycles.
- Long valid tags/metadata could overlap account controls and overflow the page. Titles are bounded with accessible full text; detail and recipient values wrap.
- Fixed four-place quantity displays were noisy. String formatting removes zeros without reducing stored precision.
- Counts now separate an observation from its correction. An exact match does not invent a zero movement.
- Linked transfers replace two unrelated stock calls for branch distribution.
- Count forms reuse saved minimums, avoiding unnecessary re-entry and accidental loss of thresholds.

Describe a fix through its broken behaviour and regression test. Do not say the system is bug-free. Say which cases passed and what remains unverified.

## 11. Guided code-reading in PhpStorm

### A. Trace a count without modifying data

Find counts.preview and counts.store in routes/web.php. Follow StockCountRequest::rules(), then StockCountController::preview(). Find previewCount() and its reuse of the existing parser. Explain why Preview does not create StockCount.

Follow store() into count(). Identify the token lookup, locks, reviewed-quantity comparison, adjust() call and count insert. What happens if the count insert fails after adjust()? Find the rollback test and check that both the balance and movement count remain unchanged.

Then inspect minimum reuse. options() supplies string values keyed by item/location; app.js selects the matching minimum and preserves flashed validation input. The user can deliberately clear the field and review that decision. Neither this JavaScript nor the displayed quantity replaces the server's final checks.

### B. Trace a stock transfer

Open StockManager::transfer() and mark the outer transaction. Follow issue()/receive() into record(). Note that stock mutation remains in one existing implementation. Explain why destination overflow must restore the source, not merely show an error after reducing it.

Inspect StockTransfer and StockMovement. Find issueMovement(), receiptMovement(), outgoingTransfer() and incomingTransfer(). Open movement-table.blade.php and InventoryController::movements(). Explain how the page recognises a linked transfer without changing the original movement enum.

Now consider a legitimate retry after other stock operations have happened. The transfer token lookup must recognise the previous completed result before trying to issue again. A fresh token is different: it must satisfy today's balance and eligibility checks.

### C. Trace an equipment action

Find EquipmentActionController::Labels, create() and store(). Compare Equipment::availableActions() with the service transition decisions. One presents understandable choices; the service makes the final decision using locked state. A form opened earlier cannot grant permission to bypass a now-invalid state.

In EquipmentLifecycleManager::record(), locate row locks, parent/destination checks, before/after values, applyEvent() and the ledger insert. Follow Equipment::applyEvent() and its saving guard. Why does ordinary update(['location_id' => ...]) fail while the event path succeeds?

Ask what would happen if saving the equipment failed after inserting the event. Find the injected-failure test. It checks the absence of both event and token, as well as original status. History must not claim a movement that never committed.

### D. Trace replay protection

In EquipmentSubmissionTest, find a request replayed after a return and a later assignment. Identify the mutable-state checks deliberately avoided for an already completed matching token. The service returns evidence of the old action; it is not attempting the old action against the new state.

Compare a changed-recipient retry. The same key with changed details is rejected, not treated as permission to create another record. Find cross-equipment token collision in the MariaDB test and explain why the losing equipment update must roll back before the winning token is read.

### E. Trace permission independently of appearance

Find manage-inventory in AppServiceProvider and routes/web.php. Locate a viewer POST assertion. Disappearing controls help people understand their account, but the forbidden response proves server-side protection.

Inspect LoginRequest and SessionController. Distinguish authentication, administrator authorisation, input validation, CSRF and idempotency. Be able to explain what each protects and why one cannot replace all the others.

## 12. Realistic supervisor demonstration

Create demo records manually through the UI on the agreed demonstration database. Do not seed the working database. Use fictional recipients and clearly named demo items/locations so they cannot be mistaken for company operational records.

### Prepare

Use a category for Demo office supplies and another for Demo equipment. Add Demo headquarters, Demo branch and Demo repair room. They may be top-level Locations or children under another Location. Create a stock Item measured in boxes and an asset Item measured in piece. Register two available laptops with different tags; serial is optional.

Confirm administrator access and a running MariaDB service. The production frontend build must exist. Only show a viewer account if one has already been safely provisioned; do not expose passwords or environment files to explain permissions.

### Stock: recorded quantity versus observation

1. Receive 10.5 boxes at Demo headquarters.
2. Open Current Stock and identify the item/location position.
3. Open the item, select Count stock and point out Recorded.
4. Enter 8.25 physically counted, minimum 9, and a periodic-count reason.
5. Review Recorded 10.5, Counted 8.25 and Correction -2.25.
6. Confirm; inspect the Item overview, then Count history and the linked adjustment in Stock History.
7. Use Below minimum to find the position needing attention.
8. Transfer 2.25 boxes to Demo branch and show their common transfer ID and both locations.
9. Explain why company-wide recorded stock did not increase in that internal move.
10. Attempt an excessive issue; show the validation error and unchanged balance.

The business explanation is that receipts/issues record known activity while counts reconcile unrecorded consumption or discrepancies. A database total is only as current as its operations and observations. Do not try to explain every missing fractional amount as a known consumption event.

### Equipment: identity survives movement, custody and repair

1. Open the first laptop tag at headquarters and transfer it to the branch.
2. Show the old/new locations in Equipment activity.
3. Assign it to a fictional branch employee; status becomes Assigned.
4. Explain that Transfer can move it physically without changing that recipient.
5. When it breaks, return the assignment first. Recipient/date/history remain.
6. Send it for repair with the problem and repair-room destination.
7. Open the second, available laptop. Transfer the spare to the branch and assign it to the same fictional employee.
8. Return to the broken unit: it still has its own tag and repair history, separate from the spare.
9. Complete repair on the original unit, record an outcome and select headquarters. It becomes an available spare again.
10. On a suitable unit, demonstrate Retire and, if appropriate, Record disposal. Neither deletes its identity/history.

The contextual Replace equipment workflow now orchestrates the same existing actions atomically and stores a real EquipmentReplacement association. The manual sequence remains available for separate operations. Use the newer walkthrough for the linked handover demonstration.

### Finish with evidence

Show the old assignment and return facts, movement/repair events and current state. For duplicate clicks, explain the persistent token and the test replaying a request after a full cycle. For concurrent administrators, describe the actual MariaDB lock-wait cases rather than claiming unlimited throughput.

If an operation is rejected during the presentation, read the validation message instead of trying to bypass it. An invalid transition is often a business decision: a device still assigned must first be returned; an archived destination is not an operational choice. That is useful behaviour to demonstrate, not an excuse to edit database fields manually.

## 13. Likely questions from Mr. Tong

**Why not record every sheet of paper?** Staff would not maintain that level of detail reliably. We support sensible bulk receipts/issues and periodic counts. The distinction between the recorded figure and a person's observation remains visible.

**Is Current Stock always physically accurate?** It is the recorded position after known operations and reconciliations. It can differ from the cupboard when use is not entered continuously. A count is a dated check, not an automatic sensor.

**Why both Item and Equipment?** Item describes a catalogue type; Equipment identifies one unit. Identical models can therefore have different tags, locations, recipients and repair histories without duplicating the catalogue definition.

**What if there is no serial?** Give the physical unit an internal asset tag and attach a label. Serial is optional. The tag becomes the searchable company identifier. The prototype generates individual and multi-select labels for browser printing. It does not scan labels or verify a physical print.

**Does return move equipment to headquarters?** No. It closes custody. Physical movement is separate, or a repair action may include a destination. We avoid silently claiming that every return arrived at headquarters.

**Can assigned equipment move?** Yes; Transfer changes location while preserving the recipient. The event records the physical movement and the assignment remains open. Location and custody answer different questions.

**Can an assigned laptop go straight for repair?** It must be returned first. This prevents a unit being assigned for normal use while also recorded unavailable under maintenance. The old assignment remains in history.

**Can repaired equipment become spare stock?** Complete repair with an outcome and optional storage destination. It becomes available equipment again. Its previous repair and custody records stay attached to the same tag.

**Retirement versus disposal?** Retirement removes equipment from use. Disposal records a later physical outcome. Neither deletes the row or hides its previous history. Disposal is not a legal approval process in this prototype.

**Why not overwrite the total after counting?** That loses what we believed before the count and why it changed. A count retains both figures and links any correction to normal movement history.

**Does a matching count matter?** Yes. It shows that someone checked that position and found the recorded amount. It gets an observation even though there is no quantity correction.

**Can we use fractions?** Yes, to four decimal places. Values use DECIMAL storage and integer ten-thousandths for arithmetic. Excess precision and floats are rejected instead of silently rounded.

**Can two administrators assign one laptop?** The service locks it and the database uniquely reserves its active assignment. Separate-process MariaDB tests confirmed that the waiting operation sees committed state and is rejected where appropriate.

**What about double-clicks?** The form carries a submission key. A matching completed request returns the earlier result without repeating the business action. Changed details with the same key are rejected.

**What if the response is lost?** Retry the original request with its original key. Business state and ledger committed together. A new key means new intent, so automatic retries must not silently generate new keys.

**Are viewers safe if they know a write URL?** Yes. Administrator routes and request authorisation reject their writes. Hiding a button is presentation, not our only permission control.

**Is history tamper-proof?** It rejects normal application edits/deletes and retains foreign-key references. Direct SQL, bulk updates or a privileged database administrator can bypass model guards. We have not implemented an independently secured compliance log.

**Did testing change company records?** Normal tests use fictional SQLite memory data. Engine verification uses a guarded disposable MariaDB database. Working migrations were additive; no demo records were seeded into the working database.

**Why not integrate Helpdesk?** It is a separate application/database. Integration introduces identity, permissions and synchronisation questions not needed for these inventory workflows. It has not been accessed or modified here.

**What is a useful next improvement?** Batch stocktakes, last-count indicators, linked replacements and operational queues are implemented. Observe their use before adding saved drafts, a recipient directory or approval requirements.

## 14. Technical terms in plain language

**Primary key:** A stable internal identifier, normally id. Asset tag is the human business identifier; primary keys connect rows even when display fields are similar or long.

**Foreign key:** A database rule linking a value to an existing parent. equipment.location_id must identify a Location. Restrictive deletion prevents history pointing to missing parents.

**One-to-many:** One Item can describe many Equipment rows or movements. Children store the parent's key; hasMany/belongsTo methods let PHP navigate those connections.

**Nullable:** A field can contain null, meaning no value. Null minimum differs from zero minimum. Null returned_at means the assignment has not been closed.

**Unique constraint:** A database rule rejecting duplicates. The balance pair, asset tag, submission key and active assignment marker use uniqueness for different business purposes.

**Index:** A structure helping the database find/order rows. It also backs unique constraints. Indexes have a write/storage cost; adding one to every field is not automatically better design.

**Eloquent model:** PHP representation of rows and relationships, with casts and hooks. It does not replace a foreign key or a transaction around several writes.

**Mass assignment:** Filling attributes from an array. Fillable restricts that mechanism, but is not authorisation. A field allowed at registration may still be forbidden to change in another state.

**Cast:** Conversion between database and PHP representations. decimal:4 returns the expected string; immutable_datetime supports date calculations without unexpectedly modifying the original object.

**Soft deletion:** Marking deleted_at instead of removing a row physically. Relationships can retain archived parents. Direct Actions and bulk selection expose Archive and recoverable Delete; removed_at distinguishes Deleted Items while SoftDeletes retains historical relationships.

**Transaction:** A group of writes committed or rolled back together. It protects complete business operations such as both sides of a transfer.

**Atomicity:** All-or-nothing behaviour. A successful source issue followed by a failed destination receipt must not leave stock missing.

**Row lock:** A reservation making conflicting work wait. A locked reread supports a current-state decision; route model binding by itself can leave you holding a stale model.

**Deadlock:** Transactions wait on each other's locks. Ordering reduces risk and bounded retries handle recoverable cases. Deadlock differs from insufficient stock or an invalid status.

**Concurrency:** Overlapping attempts, not simply two sequential method calls. Separate processes and observed database waits provide stronger evidence about actual locking.

**Optimistic check:** Comparing the state reviewed with current state before committing. Count confirmation checks recorded quantity to avoid overwriting an intervening quantity change.

**Idempotency:** Repeating an intended request causes no additional business effect. A persistent key and saved result support this across later changes; a disabled button alone does not.

**UUID:** A standard-format identifier used for a submission. It identifies intent; it neither authorises a user nor proves that changed payloads mean the same action.

**Replay:** A repeated request. Matching successful requests return the prior result; conflicting details with the same key are errors. Failed transactions do not create completed tokens.

**Snapshot:** A value observed at a time, such as page-load recorded stock. It may become stale, so the service rereads relevant state before writing.

**Audit history:** Evidence of what happened, when and who recorded it. Here it means protected movements/counts/transfers/assignments/events, not an independently secured forensic service.

**State transition:** An allowed status change. Available to Maintenance means repair; Maintenance to Available means completion. Retired to Assigned is not permitted.

**Custody:** Who has the unit, represented by an assignment. It is not inferred from the location name; one branch may hold units assigned to different people.

**Reconciliation:** Compare recorded stock with a physical observation and record the correction. It does not invent exact consumption events nobody observed.

**Threshold:** An optional minimum for one item/location. It is compared with recorded stock, not a purchase order, forecast or proof of recent counting.

**Middleware:** Shared route handling for sessions, authentication, CSRF and authorisation. Controllers need not invent separate security infrastructure for every page.

**Form Request:** Authorises and validates request input. References and data shape can be checked there; mutable state is still checked in the locked transaction.

**Route model binding:** Resolves an identifier into a model or not-found response. It does not keep the model current forever; services lock and reread before mutation.

**Blade component:** Reusable server-rendered UI such as the layout, error summary or table panel. Shared components keep styling and accessibility consistent.

**Escaping:** Displaying untrusted input as text rather than executable markup. Blade double-curly output escapes recipient names, reasons and item details.

**Pagination:** Fetching manageable result pages. Equipment activity and assignments use separate page parameters so navigating one history does not silently change the other.

**Eager loading:** Fetching relationships before rendering. It avoids a separate database request for every row; transfer history preloads both locations.

**Migration:** Versioned schema change. Applied migrations stay historical; new features add later migrations. Normal migrate is different from destructive reset/fresh operations.

**Factory:** Creates fictional test fixtures. It lets a test arrange data without inserting company demonstration data into the working database.

**Production build:** Compiled frontend assets from Vite. Build is not deployment or a database operation. public/build is generated output excluded from source review exports.

## 15. Genuine limits and future improvements

This is not an ERP. There is no purchasing, accounting, depreciation, warranty, vendor or external repair-ticket subsystem. There are no email/SMS alerts, scanners or automatic consumption sensors. Disposal records an outcome without pretending to implement legal approval or certified destruction.

Recipients are names/departments, not a person master database. EquipmentReplacement now links the faulty/spare identities, returned/new assignments and repair/optional transfer events. Return does not move equipment automatically; transfer does not assign a recipient automatically.

Equipment activity and assignment history are separate, independently paginated sections on one page. They retain both kinds of evidence, but do not offer a single interleaved timeline or a downloadable compliance report.

Count time is confirmation time. Offline/backdated imports, scheduling and count-age warnings are not implemented. Minimums are per item/location and operate on recorded quantities. There is no replenishment order or lead-time forecast. Missing balance rows do not enumerate every possible item/location combination.

Model guards protect normal operations; direct SQL and bulk updates bypass them. Some catalogue name changes alter how a related historical row is labelled because every old display name is not snapshotted. A user reference identifies a recording account, not a legal digital signature.

Locking is conservative. Item-wide serialisation and related-row locks can limit throughput. Focused MariaDB tests passed, but high load, crash recovery, replication, backup restoration and other server versions were not established by those checks.

Idempotency depends on retaining the original key. A fresh key means a new request. Internal optional-key APIs remain non-idempotent without keys. Session expiry can require login/reloading; a token does not replace a valid authenticated session and CSRF state.

Initial registration may intake maintenance/retired units without inventing their pre-registration lifecycle. There is no retirement reversal. Edit details changes brand/model/serial only. Direct and bulk cleanup support eligible catalogue records; administrator Delete retains history; Delete permanently from Deleted Items can remove safely scoped history after a separate confirmation; full local resets are CLI-only.

Stocktake batches, last-count indicators and explicit cross-unit replacement associations are implemented. Possible later work includes saved stocktake drafts, a modest recipient directory or a justified approval flow. Those later ideas remain unimplemented.

## 16. One-page quick revision sheet

**Purpose:** Recorded quantities for consumables; individual identities for equipment. Physical counts reconcile observation with records. Consumption is not continuously measured.

**Stock:** Item → item/location StockBalance → immutable StockMovements. StockCount retains recorded/count/difference and may link an adjustment. StockTransfer joins one issue and one receipt, conserving total across locations.

**Equipment:** Asset Item → Equipment tag → assignments and events. Location means physical position; assignment means custody. The same tag survives movement and repair.

**States:** Available can be assigned, moved, repaired or retired. Assigned can be returned or transferred physically. Maintenance can move, complete repair or retire. Retired can have disposal recorded. Disposed is not usable spare stock.

**Replacement:** Return broken assigned unit → send for repair → transfer available spare → assign spare → complete original's repair → original becomes available in storage. Each keeps its own history.

**Safety:** Authentication and administrator gate; Form Requests; transactions; row locks; unique constraints; foreign keys; model history guards. These solve different problems.

**Replay:** Same key and completed details means no extra change. Same key with changed details is rejected. New key means new intent. Disabled buttons alone are insufficient.

**Numbers/dates:** DECIMAL(18,4); integer arithmetic; reject floats/excess precision. Display trims zeros exactly. UTC DATETIME event storage, Malaysian display.

**Code:** routes/web.php; StockManager; EquipmentAssignmentManager; EquipmentLifecycleManager; Models; Form Requests; Blade; Feature tests; opt-in MariaDB workers.

**Demo:** Receive → count/reconcile → below minimum → linked branch transfer → excessive issue rejection → equipment transfer/assignment/return → repair/replacement → history → retirement/disposal.

**Do not claim:** Real-time consumption tracking, legal disposal approvals, vendor/ticket management, direct-SQL tamper protection, unlimited concurrency, unreviewed automatic physical movements or verified printer output.

**Before presenting:** Check database/migrations, build assets, use fictional recipients, confirm administrator/viewer boundaries, and never expose credentials or reset a working database.


## 17. Demo-ready operational screens and safe cleanup

Current Stock separates operations (Receive, Issue, Transfer, Count stock) from evidence (Stock History, Count history). Count history is searchable by item/code/reason and scoped by location/item. Empty history offers one useful action. The sidebar groups Catalogue, Equipment and Stock without adding another application framework.

StockBalance::withCountStatus() supplies an exact database comparison with the minimum and a correlated latest-count timestamp. No PHP float comparison determines shortage. stock-positions.blade.php is shared by Current Stock and Item/Location overviews, so quantities, minimums, archived labels and last physical checks agree. A null minimum means not configured; a missing position means no recorded balance, not a generated zero everywhere.

OperationalDetailController collects an Item's positions/recent operations/equipment or a Location's hierarchy/positions/filterable equipment. Pagination names are separate where several lists share a page. Contextual actions preselect known identifiers but validation and locked service checks remain authoritative.

EquipmentAssignmentController builds the Activity feed with UNION ALL over actual assignments, their returns and equipment_events. It paginates the combined query instead of loading all history into PHP. Stored timestamps have second precision; same-second facts have stable display ordering, not a claimed subsecond chronology. No duplicate event history is written to support the screen.

RecordManager centralises dependency checks and transactional cleanup. Deletion locks the target and checks all meaningful reference tables, including archived children and history. Foreign keys provide final protection against a concurrent new reference; integrity conflicts become a useful validation message. Archive is visibility, not retirement/disposal. Assigned units cannot be archived; recoverable Delete retains their custody; Items/Locations with positive stock or live dependent equipment cannot be archived. Restore preserves status/active flags and requires archived parents to be restored first. Categories may be archived while retaining referenced items. Listings expose direct Actions and bulk selection; the separate management page is no longer required to discover Delete. All actions require the admin gate and CSRF; Delete uses a sealed confirmation without a typed word, Archive/Restore use ordinary reversible confirmations without a typed word. Cancel uses validated record/list context; permanent deletion always requires explicit irreversible-removal acknowledgement. These safeguards apply through the service, not arbitrary SQL.

Equipment metadata edits lock the unit and accept only brand/model/serial. Asset tag, item, location, custody and state cannot be forged through that form. Return for repair opens the form without changing custody. Only final submission closes the reviewed assignment and records Maintenance atomically; cancelling leaves the unit Assigned. Repair destination is explicit. Find an available spare scopes the register to the same asset Item. Transfer/assignment remain separate deliberate decisions, with each unit keeping its own history. A dedicated Replace equipment workflow and persistent cross-unit link are now implemented; the separate manual actions remain useful independently.

### Correcting a bad stock classification

Do not turn a historically used stock Item into an asset or rewrite units/history. Verify what physically exists first. If PCs were incorrectly represented as quantity stock, create a correctly classified asset Item and register each real unit with its own tag. Remove the erroneous stock representation with Record correction on the old Item, using a signed change and a clear classification-correction reason/reference linking the new registrations. This is not a physical count of zero PCs. Reconcile each affected position, then archive the zero-stock legacy Item. Keep original movements and the correcting movement visible. If the true situation is uncertain, leave records unchanged until clarified. A mistaken physical observation is superseded by a new honest count, never erased.

### Isolated demonstration environment

PrepareDemo (app:demo) provisions only inventory_demo in local environment with a marker table. It refuses an existing unmarked database and cannot accept an arbitrary database name/connection URL. Reset is interactive, explicit and limited to that marked database. The seeder independently checks local environment, selected database and marker; all fictional operations use the existing services in one transaction. Re-running setup preserves the existing scenario; deliberate confirmed reset recreates it. The random initial password is unknown; --account privately sets your own login. The default DatabaseSeeder still does not seed company or demo data.

See DEMO_WALKTHROUGH.md for startup, exact fictional examples, expected quantities and limitations. The working connection and .env are not rewritten. Demo/session/cache connections must be selected together in a separate terminal to keep runtime writes isolated. Test fixtures remain SQLite memory or guarded disposable MariaDB, never company records.


## 18. Direct CRUD, clean demo workspaces and new operational workflows

### Direct actions and bulk confirmation

Categories, Items, Locations and Equipment have Actions columns. View opens the relevant detail (a category opens its items). Edit appears only for unarchived records. Delete opens a compact recoverable-removal confirmation. Separate permanent removal in Deleted Items confirms dependency scope or displays one outside-scope blocking reason. Reasons stay off the table row. Archive/Restore remain separate actions. Native forms, checkboxes and details disclosures support keyboard use. JavaScript supplies select-all-displayed and the live selected count, not server permissions.

RecordBatchController::preview validates one record kind, a unique selection of at most 100 IDs and the operation. RecordBatchManager::preview captures identities and metadata fingerprints with eligibility reasons. A selection blocked by an unsafe dependency has no destructive confirmation button and changes nothing; it does not skip blocked records. The sealed preview binds the authenticated user, database/server connection target, reviewed rows, operation, expiry and UUID. On explicit confirmation, the manager serialises the actor's operation, checks the durable result ledger, locks targets in ID order and rechecks metadata/dependencies before changing anything. A later failure rolls back earlier changes and the result insert.

record_operations stores the completed UUID, actor, payload hash, result count and timestamps. It stores no password or raw form payload. A matching old archive cannot reapply after a later restore; a changed payload under the same key is rejected. Locking dependency reads avoids relying on an outdated MariaDB repeatable-read snapshot after waiting for a target. Restrictive foreign keys remain the final deletion defence. Bounded transaction retries handle deadlock victims; a transaction alone is not a concurrency strategy.

### Developer-only history cleanup

DemoWorkspace still guards the fixed marked local demo connection and preserves schema/accounts/replay protection during deliberate cleanup. Reset UI routes, controllers, views and links have been removed. PrepareDemo and guarded app:purge-inventory CLI provide developer operations; company administrators delete through the record confirmation. See README for terminal enablement, typed database/operation checks and private snapshots. No ordinary full-reset UI exists.

### Batch stocktakes

stocktakes records location, recording administrator, common reason, completed_at and a unique submission key. stocktake_entries links each session to an immutable StockCount and its Item, with one entry per item/session and one session link per observation. Existing count/movement tables were not rewritten. The header and entry models reject ordinary update/delete operations.

StocktakeController loads a location's eligible existing positions into one worksheet. Physical counts accept exact decimal strings; blank means uncounted and zero means an observed zero. StocktakeManager::preview reuses StockManager::previewCount, preserving each position's minimum and calculating exact differences. Review shows all counted positions and discrepancies together.

Confirmation locks items in ID order, then the location/positions. Each reviewed quantity and minimum must still match. It calls StockManager::count for each entered observation, so matching counts do not create zero movements and nonmatching counts use the existing adjustment rules. The session, observation links, adjustments, balances and replay result commit together. If a later row is stale, even an earlier row's adjustment rolls back. The completed report shows actor/time, item units, before/count/correction and minimum; browser Print report uses print-specific CSS.

There are no saved drafts or offline counts. The worksheet now pages 50 visible positions and accepts up to 10,000 validated submitted entries; the browser packs entered values into JSON so blank fields and PHP input-field limits do not truncate a normal count. The timestamp is confirmation time, not an invented time of physical consumption. A missing position is not automatically materialised for every item/location combination.

### Contextual equipment replacement

EquipmentReplacementManager accepts an assigned faulty unit and an available spare of the same asset Item. Preview shows both tags, current recipient, source locations, explicit destinations, problem and replacement reason. Blank destination means keep current physical location. The administrator confirms custody handover and the reviewed locations; no editable recipient field silently changes the person.

Confirmation locks both units in ID order, their parent Item and relevant Locations. Metadata/status snapshots and the current assignment ID must still match; a return/reassign cycle cannot masquerade as the same reviewed custody. Under one outer transaction, existing managers return the faulty assignment, record its repair, transfer the spare only when its reviewed destination differs, and assign the original recipient to the spare. Any failure rolls all nested actions back.

equipment_replacements retains both equipment IDs, returned/new assignment IDs, repair event, optional spare transfer event, problem/reason, actor, completion time and key. Those foreign keys preserve the handover association after either device changes again. Detail pages describe state at handover and link to current equipment records. Current unit workbenches link related replacements. A matching old confirmation returns its existing result rather than replaying physical/custody actions after a later cycle.

This is a handover workflow, not purchasing, a vendor repair ticket or an approval system. Already returned unassigned faulty units can still use the separate repair/transfer/assignment operations; the linked replacement workflow starts with a current custodian.

### Labels and operational queues

AssetLabelController renders an individual tag or up to 100 selected units, including archived identities when explicitly selected. Blade escapes tag/name/brand/model/serial. A4 print CSS lays out two text-label columns with page margins and no navigation/account controls. It assumes no barcode package, special hardware or pre-cut label stock. Browser printing and physical printer scale are separate from generating valid HTML.

InventoryController::dashboard now uses actual low-stock and never-counted positions, maintenance units, eligible available spares and recent completed sessions/replacements. StockBalance::operational/uncounted and Equipment::operational are shared with drill-down filtering. Inactive/archived parents do not inflate operational stock/spare queues; maintenance still shows current units needing attention. Counts represent positions/units, not incompatible quantities summed across units of measure. Each queue/list links to records or a matching filtered list. There are no forecasts, decorative charts or fake totals.

### Verification and upgrade

Three additive migrations create record_operations, stocktakes/stocktake_entries and equipment_replacements. No previous migration changed. Normal tests remain forced to SQLite memory. RecordCleanupMariaDbTest additionally requires a separate temporary MariaDB instance on port 3311 with a strictly named test datadir and marked inventory_demo; it refuses ordinary databases. Different-administrator worker processes demonstrate a waiting clear replay, a stale stocktake and a spare claimed concurrently. Existing stock/equipment engine suites remain separate and should run sequentially on one instance to avoid diagnostic-observation interference.

Earlier feature work left migrations pending. A later read-only check confirms the recoverable-deletion migration is applied on working Inventory. This navigation update adds/applies no migrations. Verify the intended server/database and apply normal migrations before using the new screens. The disposable test instance is not the application's new permanent database. See the README and DEMO_WALKTHROUGH for the real local/demo startup steps.

## 19. Recoverable deletion, Archive and permanent removal

The four catalogue models retain SoftDeletes for Archive. An additive migration introduces nullable removed_at and archived_before_removal. Ordinary Delete sets removed_at and the SoftDeletes hiding timestamp, remembering whether the record was already archived. This keeps existing queries/service eligibility and historical withTrashed relationships useful without reclassifying old archives. No operational history is rewritten.

DeletedRecordManager::trashPlan builds owned entities: Category → Items → Equipment; Item → Equipment; Location → descendants and equipment currently there. Delete locks the reviewed entity rows, checks the workspace fingerprint and changes state in one transaction. Already removed dependants retain their own original archive classification. Equipment assignments, events, exact balances, counts and movements remain intact.

The administrator-only sidebar → Deleted Items page unions the four record types for search, filtering and pagination. Mixed-type selections support Restore and Delete permanently. Restore affects only selected rows, locks parent chains and requires available parents or parents restored active in the same selection. Previously archived rows return to Archive rather than becoming active. Restore is not a return/transfer or correction. Records purged before this feature have no recoverable data.

Permanent removal reuses InventoryPurger's dependency analysis and FK ordering. Exact dependency counts and a related-history acknowledgement make the irreversible scope explicit. Unsafe Location dependencies block the whole transaction. Replacement counterparts retain their own assignments; shared stocktakes retain surviving lines and empty headers are removed. Mixed Location/Item selections may conservatively require removing affected Items first. No foreign-key disabling or database triggers are introduced.

RecordBatchManager seals actor/target/selection/expiry and runs the existing durable record_operations replay ledger. A replay of an old Delete after Restore cannot delete the record again. Fingerprints reject stale state; ordered parent/header locks and bounded retries handle service races. The fingerprint covers the workspace, so unrelated activity can require a new review. Direct SQL and bulk writes remain outside model safeguards. The new migration refuses rollback while recoverable rows exist; upgrades use normal forward migrations.

## 20. Navigation and record content

The sidebar owns the primary destinations. Deleted Items is an administrator-only footer entry above Collapse sidebar, including a keyboard tooltip in compact mode and a drawer entry on mobile. It is a record-management function, not an Account setting. The account menu now contains identity and Sign out only.

Stocktakes has one primary Count stock action. Choose a location and enter one or several physical counts in the same worksheet. Blank entries remain uncounted; zero is a real observation. Review displays recorded → counted and exact corrections; Confirm count saves a session and opens its report. Count history shows every observation, from sessions and the existing individual form, with one compact Stocktakes parent link. It no longer repeats starting buttons or uses different names across pages.

For example, recorded cable is 10.5 metres and the physical count is 8.25. Enter 8.25, leave other items blank and confirm the reviewed -2.25 correction. There is one session entry, one immutable StockCount, and an adjustment movement for the discrepancy. A matching count still creates an observation but no zero-quantity movement. Entering more items creates the same session with multiple observations and one atomic confirmation.

The existing individual form remains a secondary worksheet shortcut for an unlisted item/location or a deliberate minimum change. It can establish an opening position; its optional minimum replaces/removes that position's threshold. Session counts require existing positions and preserve minimums. These are real backend differences, not separate primary navigation modules. Existing routes remain compatible. StocktakeController only adds optional context filtering and fixes archived-item choices; engine arithmetic, locks and replay protection are unchanged.

Item/Location/Equipment details, stocktake reports, replacement details and labels have deterministic parent links through app-layout backUrl/backLabel. Removed record details return administrators to Deleted Items. Normal Item/Location edit Cancel returns to the record. The replacement review includes Cancel to the faulty unit. Stock forms no longer repeat Current Stock beside availability and again as Cancel. Stocktake report headings no longer repeat the session number on screen; printing retains the identity.

Small row actions share comfortable targets, subtle hover backgrounds, destructive red feedback and visible keyboard outlines. History labels distinguish Deleted from Archived without changing underlying states or records. No new navigation library, business service or database migration is introduced.

## Reviewed-count corrections

StocktakeController::preview accepts the existing counts array or counts_payload JSON. Both reach the same string/length validation and StocktakeManager eligibility/calculation rules. Zero is retained; blank values never create observations. Browser search/paging keeps each input in the DOM, and submission sends all entered values across pages, not merely visible rows. It currently loads the location's full position list, so very large warehouses may eventually need server-side draft pagination. JavaScript provides paging and compact transport; without it, ordinary form inputs remain usable within PHP's configured input limit.

POST stocktakes.edit reopens the reviewed rows and reason using the existing encrypted confirmation, bound to administrator, database target and expiry. It never writes stock. Re-review recalculates current recorded quantities and minimums and seals a new confirmation. counts.edit offers the same editing for the specialised form, including its minimum and a new submission key. GET recovery handlers make failed review/confirmation redirects render an editable form instead of a POST-only route error. A stale later position still rolls back earlier corrections and the session.

The filter component owns each listing error announcement; extra page-level copies were removed. Table actions have one wrapping rule and enough desktop column width for complete compact action groups, retaining mobile cards and focus/hover feedback. Normal success destinations remain deliberate: stock operations show balances/history, a session opens its report, and an individual count opens its Item.


### Return for repair transaction boundary

The Return for repair link opens the existing action form through GET and never ends custody. EquipmentActionController seals the exact equipment/assignment snapshot. On final POST, EquipmentAssignmentManager::returnForRepair uses RecordBatchManager::execute to coordinate the existing returnEquipment and EquipmentLifecycleManager::record repair methods inside one transaction. Locks and snapshot checks protect the original recipient, while the operation ledger prevents replays from affecting a later assignment. Any nested failure rolls back custody, status, location, history and submission records together. The repair event records an actual destination change through its existing from/to locations; no duplicate transfer is invented. The old ordinary-return `next=repair` path is prohibited. No migration or historical repair is performed automatically.
