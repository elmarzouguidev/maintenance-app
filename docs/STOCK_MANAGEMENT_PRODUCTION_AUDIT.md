# Stock Management — Production Readiness Audit

> **Read-only audit.** No application code, migration, configuration, documentation, test or
> database record was modified. Migrations/seeders were not run. No production database was
> touched. Tests were executed against the dedicated `maintenanceapp_testing` database (the suite
> refuses any other). The only file created is this report.
>
> **How to read the findings.** Every finding carries a severity (CRITICAL / HIGH / MEDIUM / LOW /
> INFO), a confidence (CONFIRMED = directly established by code or a safe read-only DB query;
> LIKELY = strongly implied but not executed; UNKNOWN = cannot be established without changing
> the system), file:line evidence, business impact and a recommended correction.
>
> **Environment facts verified read-only during this audit (CONFIRMED):** PHP 8.4.28; Laravel
> v13.44.1; MySQL default isolation `REPEATABLE-READ`; the stock tables
> (`stock_categories`, `stock_items`, `stock_movements`, `stock_item_ticket`,
> `stock_receipt_lines`) are **InnoDB**; the legacy tables they reference (`users`, `tickets`,
> `providers`, `companies`, `articles`, `invoices`, `estimates`, `b_commands`) are **MyISAM**.

---

## 1. Executive summary

The Stock Management module is a coherent, well-structured extension of MaintenanceApp built on the
app's real architecture (Blade + Tailwind v4 + Alpine, `x-admin.*` kit, controller-driven flows,
Spatie permissions on the `admin` guard). It follows a good **single-writer** discipline: all
physical/reserved quantity changes go through `App\Services\Stock\StockService`, inside a DB
transaction with a `SELECT … FOR UPDATE` row lock, and every change appends one immutable
`stock_movements` row. Financial documents are never recalculated; historical `articles` lines are
untouched (`stock_item_id` stays NULL).

**However, the module is NOT production-ready as-is.** The audit found:

- **1 HIGH** — **Lost-update race in purchase receipts** (`PurchaseReceiptService::receive`). The
  "already received" figure is read without a lock on a lock-free table, and the per-line stock
  `receive()` lock is a *different* lock than the over-receipt guard. Two concurrent submissions of
  the same purchase order can **double-receive stock**. (CONFIRMED by inspection; tests are
  sequential so they do not catch it.)
- **1 MEDIUM** — **Authorization model deficits**: any user holding `stock.parts.manage` can act on
  **any** ticket (no ticket-ownership/`ticket.work` coupling), and stock routes bind items/tickets
  by id without tenant (company) scoping. This matches the app's existing coarse-grained
  permissions, but is weaker than the repair mission implies. (CONFIRMED.)
- **1 MEDIUM** — **Engine/locking durability**: locking relies entirely on the stock tables staying
  InnoDB. Legacy tables are MyISAM (no FK, no cascade, table-level locks). Nothing detects an
  accidental MyISAM drift of the stock tables, which would silently disable `FOR UPDATE`
  serialization. (CONFIRMED.)
- **LOW/MEDIUM** — Purchasing reads the ordered quantity from the shared, form-editable
  `articles.quantity` (legacy MyISAM, and the generic invoice/BC edit forms can change it), so the
  "remaining to receive" figure can be changed outside the stock module.
- **LOW** — Small idempotency/edge gaps: ticket-part pivot row can collide under a first-time
  concurrent insert; receipt/lock ordering can deadlock under load; floating-point (`float` +
  `round()`) is used for stock arithmetic instead of `bcmath`; a cross-module soft-delete orphan
  exists between tickets and `stock_item_ticket`; one orphan permission
  (`stock.reports.browse`) with no endpoint.
- **INFO** — Test suite: **33 stock tests pass (101 assertions); full suite 302 passed / 10 failed**,
  and the 10 failures are **pre-existing and unrelated** (missing `media` table in the testing DB).
  Concurrency is asserted but not *truly* exercised with two real connections.

**Final readiness: NOT READY.** The purchase-receipt race (HIGH) must be fixed and re-verified, and
the authorization and engine-invariant items should be addressed or explicitly accepted, before a
staging validation. Nothing here indicates data corruption in the current (empty) stock tables —
the risk is realized under concurrent or expanded usage.

---

## 2. Verified implementation overview

| Layer | Files | Notes |
|---|---|---|
| Constants | `app/Constants/StockMovementType.php` | String enum, implements `HasStatusBadge`; 9 types. |
| Models | `app/Models/Stock/{StockCategory,StockItem,StockMovement,StockItemTicket,StockReceiptLine}.php` | UUID traits, soft deletes on category/item, decimal casts. |
| Services | `app/Services/Stock/{StockService,TicketPartService,PurchaseReceiptService,InsufficientStockException}.php` | All stock writes centralized here. |
| Controllers | `app/Http/Controllers/Stock/*` (7) | Permission checks via `abort_unless(...)` **and** route `->can(...)`. |
| Requests | `app/Http/Requests/Stock/*` (5) | `authorize() => true`; rules only. |
| Routes | `routes/app-routes/stock-routes.php`, registered in `bootstrap/app.php:25` under `admin:stock:` `/app/stock` | Every route behind `auth` + a `can` permission. |
| Migrations | `database/migrations/2026_12_13_100{000..600}_*` (7) | Forward-only, additive; stock tables InnoDB; no FK to MyISAM tables. |
| Views | `resources/views/theme/pages/Stock/*`, `components/tickets/stock-parts.blade.php` | Escaped output only; no raw `{!! !!}` in stock views. |
| Nav / perms | `app/Support/AdminNavigation.php:85-88`, `app/Support/PermissionGroups.php:34` | Stock group; 8 permissions. |
| Tests | `tests/Feature/Stock/*` (5 files, 33 tests) | Domain, ticket lifecycle, pages/auth, receipts, views, “concurrency”. |

Architecture matches the app: **no Bootstrap, no Livewire**; Blade + `x-admin.*` + Alpine. This is
correct and consistent.

---

## 3. Critical findings (ranked)

### H-1 — Lost-update / double-receive race in purchase receipts — **HIGH / CONFIRMED**
- **Evidence:** `app/Services/Stock/PurchaseReceiptService.php:84-127`. Inside a `DB::transaction`,
  `receivedByArticle()` (lines 47-57) performs a plain `SUM(quantity)` **without** a lock on
  `stock_receipt_lines` (a lock-free read). The per-line over-receipt guard is computed from that
  unlocked read (lines 96-98) and then the stock is increased via `StockService::receive()`
  (line 107), whose `SELECT … FOR UPDATE` is on **`stock_items`, not on the receipt lines**. Two
  concurrent requests each read "already received = 0", each pass the guard, and each insert a
  receipt line and a receipt movement → **the ordered quantity is received twice** (over-receipt,
  inflated stock). The lock serializes the counter math but cannot prevent the duplicate *decision*
  because the decision inputs (`stock_receipt_lines`) are not locked and are read before the
  counter lock is taken.
- **Business impact:** Overstated physical stock (the most damaging stock defect), duplicate
  receipt audit rows, and a mismatch between "remaining to receive" and reality. Realized on
  double-click, retry, or two operators receiving the same PO.
- **Recommended correction:** Serialize receipt processing per purchase order — e.g. acquire
  `BCommand::whereKey($id)->lockForUpdate()->first()` (or a dedicated "receipt lock" row) **before**
  reading `receivedByArticle`, and/or make the guard atomic with a conditional insert that cannot
  exceed remaining (compare-and-set on the receipt total inside the same lock). Optionally add a
  uniqueness guard (PO line + receipt batch idempotency key). Re-verify with a real two-connection
  test.

### M-1 — Ticket-part authorization not tied to ticket ownership — **MEDIUM / CONFIRMED**
- **Evidence:** `routes/app-routes/stock-routes.php:67` (`->can('stock.parts.manage')`) and
  `app/Http/Controllers/Stock/TicketPartController.php:25-47` grant/check only `stock.parts.manage`.
  There is **no** `abort` on the ticket being assigned to the user or requiring `ticket.work`/
  `ticket.read`. Any holder of `stock.parts.manage` can request/reserve/consume/return parts on **any**
  ticket uuid.
- **Business impact:** A user with the stock-parts permission but no relation to a ticket can
  create real stock movements (consume physical stock) against another technician's ticket —
  inventory and audit integrity, not just visibility.
- **Recommended correction:** Decide the rule with the owner (e.g. require `ticket.work` **and**
  assignment, mirroring `TicketPolicy::canRepear`, or `reparations.manage_assigned`); enforce it
  server-side in `TicketPartController::store` (a policy ability on the ticket), not only by
  hiding the panel.

### M-2 — Locking durability depends on stock tables staying InnoDB; no guard — **MEDIUM / CONFIRMED**
- **Evidence:** The locking strategy (`lockForUpdate`, transactions) is only meaningful for InnoDB.
  All five stock tables are InnoDB today (verified), but nothing detects drift. On hosts where the
  database is mixed-engine (as here: legacy tables are MyISAM), a future `ALTER TABLE … ENGINE=MyISAM`,
  a restore, or a partial conversion would silently turn `FOR UPDATE` into a no-op and remove
  transactional atomicity for those tables.
- **Business impact:** If the stock tables ever become MyISAM, all concurrency guarantees
  evaporate silently and partial-write rollback stops working — high-severity latent risk.
- **Recommended correction:** Add a deployment/pre-flight verification that the stock tables are
  InnoDB (a read-only `information_schema` check in the release checklist and/or a boot/health
  assertion). Document "stock tables must be InnoDB" as an invariant. Do **not** auto-convert
  legacy tables.

### M-3 — Purchasing "remaining" derived from mutable shared `articles.quantity` — **MEDIUM / LIKELY**
- **Evidence:** `PurchaseReceiptService::remainingByArticle` (lines 64-73) and `receive` (line 96)
  use `$line->quantity` from `articles`. `articles` is a legacy **MyISAM** table shared by invoices,
  estimates, credit notes and BC/BL, and the generic commercial edit forms can modify a line's
  `quantity`. The receipt limit therefore depends on a value outside the stock module's control.
- **Business impact:** If a BC line quantity is edited after receipts began, the "remaining"
  calculation and the over-receipt guard change accordingly (could allow extra receipt or block a
  legitimate one); not a stock-corruption vector by itself but undermines purchase integrity.
- **Recommended correction:** Persist the ordered quantity on `stock_receipt_lines`
  (it records only received qty today) or snapshot the ordered qty at first receipt, and compute
  remaining against that frozen value. Alternatively document and lock editing of BC lines once
  receipts exist.

---

## 4. Stock ledger integrity

**Verdict: sound, with the receipt exception above.**

- **Single writer (CONFIRMED):** Every assignment to `stock_items.quantity` /
  `reserved_quantity` is in `StockService` (`app/Services/Stock/StockService.php:64,77,184,221-222`).
  Grep of `app/` found **no** other assignment, **no** `->increment/->decrement` on stock, and **no**
  `DB::table('stock_items')` writes. `StockItemController::update` explicitly strips
  `quantity`/`reserved_quantity` from mass assignment (`:118`) and the Form Request does not accept
  them (`StockItemFormRequest`). Good.
- **One movement per change (CONFIRMED):** `apply()` writes exactly one `stock_movements` row per
  successful change (`:84-94`); `reserveUpTo()` writes exactly one (`:187-197`). `StockService::consume`
  etc. delegate to `apply()`. No path writes a counter without a movement.
- **Physical reconciliation (CONFIRMED by construction):** counters are updated by the same signed
  delta that is written to the ledger, in one transaction; `recalculate()` (`:207-225`) rebuilds
  counters by summing `physicalDelta()`/`reservedDelta()` and never deletes movements. A unit test
  asserts recalculation ignores a tampered counter (`StockDomainTest` “rebuilds … from the ledger”).
- **Append-only (CONFIRMED):** `StockMovement` has no `SoftDeletes`, no update code path; the
  service only inserts. Corrections are separate `correction` movements (`StockService::correction`),
  never rewrites. Good.
- **History after soft delete (CONFIRMED):** `StockMovement::item()` and `Article::stockItem()` use
  `withTrashed()` (`StockMovement.php:58`, `Article.php:58`), and `stock_movements.stock_item_id` is
  `restrictOnDelete`, so a soft-deleted item keeps a readable ledger. The item `destroy()` is a
  soft delete (`StockItemController:124-132`).
- **Decimal precision (CONFIRMED, minor):** columns are `decimal(12,2)`; casts are `decimal:2`.
  Arithmetic is PHP `float` with `round(...,2)` (see L-3). No stored float columns.
- **Invalid/zero/negative (CONFIRMED):** `apply()` rejects `quantity <= 0` (`:41-43`);
  `reserveUpTo()` returns 0 for `<= 0` (`:170-172`); Form Requests enforce `gt:0`. Guards prevent
  negative physical stock and `reserved > physical` (`:53-78`).

**Residual ledger risk:** H-1 (duplicate receipt) is the only way the ledger and the intended
business state can disagree; it duplicates *both* the movement and the counter, so ledger-vs-counter
still reconcile with each other while both overstate reality.

---

## 5. Quantity and reservation correctness

- Available = `quantity − reserved` (`StockItem::availableQuantity()`, `StockItem.php:83-86`). Correct
  and consistently used (reserve clamp, dashboard).
- **Invariants enforced under lock** (`StockService`): `reserved ≥ 0` (`:56-58`),
  `reserved ≤ quantity` (`:60-62` and `:73-75`). Correct for the physical counter.
- **Reserved vs active reservations:** `stock_items.reserved_quantity` is driven only by
  `is_reservation` movements; the per-ticket roll-up (`stock_item_ticket.reserved_quantity`) is
  driven by `TicketPartService`. These are two parallel ledgers of "reserved" and are updated
  together in `TicketPartService` (e.g. reserve at `:70-79`, consume releases first at `:128-133`).
  They should stay equal; however see **L-1** (the pivot row can be created twice under a first-time
  race) and **M-4** (cross-module ticket deletion). No routine path was found that diverges them.
- **Edge semantics:** consume releases `min(q, reserved)` then consumes `q`; if `q > reserved` the
  remainder is consumed from free stock (valid). Return is clamped to consumed (`:159`). Release is
  clamped to reserved (`:98`). Correct.

---

## 6. Concurrency and transaction safety

**Mechanism (CONFIRMED):** `apply()` and `reserveUpTo()` open `DB::transaction`, re-fetch the item
with `lockForUpdate()` (`:47`, `:176`), mutate, save, append the movement. `TicketPartService` and
`PurchaseReceiptService` wrap their whole operation in an outer `DB::transaction`, and nested
`DB::transaction` calls use **savepoints** (verified in
`Illuminate/Database/Concerns/ManagesTransactions.php` — `transactions === 1` commits, otherwise
savepoint), so inner "commits" are savepoints rolled back with the outer failure. Exception paths
leave no partial state. Good baseline.

| Operation | Locked? | Verdict |
|---|---|---|
| Manual adjustment (`StockService::increase/decrease`) | item row | **Safe** |
| Item creation opening balance (`initial`) | item row (post-create) | **Safe** (new row) |
| Reservation (`reserveUpTo`) | item row, availability computed inside | **Safe** |
| Consumption (`consume`) | item row | **Safe** |
| Return (`returnToStock`) | item row | **Safe** |
| Release (`release`) | item row | **Safe** |
| Ticket-part pivot update | pivot row | **Mostly safe** — first-time create race (L-1) |
| **Purchase receipt** | item row (but decision inputs unlocked) | **UNSAFE — H-1** |

**Additional concurrency weaknesses (CONFIRMED/LIKELY):**
- **L-1 (LOW):** `TicketPartService::row()` (`:198-216`) does `lockForUpdate()->first()` then
  `create()` when null. Two first-time concurrent requests can both see null and both `insert`; the
  `unique(ticket_id, stock_item_id)` constraint (`migration 100300:45`) makes the loser throw a
  `QueryException` (500) rather than corrupt data — but the item's stock movement was already applied
  on that request before the pivot insert fails, and the outer transaction will roll it back, so the
  net effect is a failed request, not corruption. Recommend catch-and-retry or `insertOrIgnore` +
  re-select.
- **L-4 (LOW, deadlock potential):** lock ordering is inconsistent — `TicketPartService` takes the
  **pivot** lock first (`row()`) then the **item** lock (`reserveUpTo`), while other ticket
  operations could take them in another order; under multi-row receipts or concurrent ticket work,
  InnoDB can detect a deadlock and abort one transaction (safe outcome, but a 500 to the user).
  Recommend a documented lock order or a small retry.
- **Testing caveat (see §12):** the "concurrency" test is **sequential** and explicitly states it
  cannot open a second blocking connection under `RefreshDatabase`. So H-1 is *not* covered by any
  test.

---

## 7. Repair workflow

Trace verified against `TicketPartService` + `TicketPartController` + `stock-parts.blade.php`.

- **Request** (`:33-51`): adds to `requested_quantity`, **no movement** (verified by test). Correct.
- **Reserve** (`:57-83`): reserves up to available via `reserveUpTo` (in-lock), increments pivot.
- **Consume** (`:117-144`): releases `min(q,reserved)` first, then consumes `q` physically, updates
  pivot. Correct and consistent.
- **Return** (`:149-173`): clamped to `consumed`, physical `+q`, pivot updated.
- **Release** (`:88-111`): clamped to `reserved`.
- **Forget** (`:178-193`): releases any hold, refuses if consumed, deletes pivot row.
- **Traceability:** every movement carries `source_type/source_id = ticket` (test asserts) and
  `user_id = auth()->id()`.
- **Limits:** consumption is bounded by available physical stock in `apply()`; return bounded by
  pivot consumed; release bounded by pivot reserved. No double-deduct or double-restore path was
  found **within a single operation** (each is transactional and locked).
- **Gaps:** authorization/ownership (M-1); ticket deletion orphan (M-4); first-insert race (L-1).
  Estimates/invoices never call this service — confirmed, consumption is ticket-only.

---

## 8. Purchasing workflow

- **Stock only on receipt (CONFIRMED):** creating a `BCommand` never calls `StockService`;
  only `StockPurchaseReceiptController::store` → `PurchaseReceiptService::receive` → `StockService::receive`
  increases stock.
- **Only stock-linked lines (CONFIRMED):** `receivableLines()` filters `whereNotNull('stock_item_id')`
  (`:33-40`); a test asserts a null-linked line produces **zero** receipt movements.
- **Clamping (CONFIRMED):** requested quantity is clamped to `max(ordered − received, 0)` (`:96-98`);
  test asserts a 100 request on a 10-unit line receives only the remaining 6.
- **Partial receipts (CONFIRMED):** `receivedByArticle` sums prior receipts; `remainingByArticle`
  drives the UI; a test does partial-then-rest.
- **Defects:** H-1 (missing lock → double-receive under concurrency), M-3 (remaining derived from
  mutable `articles.quantity`), and the receipt audit table's `b_command_id`/`article_id` have **no
  FK** (MyISAM-safe by design) so nothing at the DB protects against a malformed row — acceptable
  given the service is the only writer, but note it.
- **Duplicate submission:** no idempotency key; a browser double-submit is two transactions → H-1.
  After H-1 is fixed at the data layer, this is largely mitigated; consider a UI disable + optional
  idempotency token.

---

## 9. Database and migration safety

- **Forward-only, additive (CONFIRMED):** seven new `2026_12_13_*` migrations; no historical
  migration edited; `articles` only gains a nullable indexed column (`100400:25-27`). Down paths
  drop only what was added.
- **FK compatibility (CONFIRMED):** FKs exist **only** between new InnoDB tables
  (`stock_category→stock_categories`, `stock_item_id→stock_items` in movements/pivot/receipts).
  Columns referencing legacy MyISAM tables (`provider_id`, `user_id`, `ticket_id`, `added_by`,
  `b_command_id`, `article_id`, and `articles.stock_item_id`) are plain indexed
  `unsignedBigInteger` — this is the correct, engine-safe choice (verified the failure mode:
  MySQL/MariaDB error 1824 against MyISAM). Migration ordering is correct (categories before items,
  items before dependents, articles last of the schema changes).
- **Nullable / historical data (CONFIRMED):** `articles.stock_item_id` is nullable; the audit's
  read-only check on the dev DB found **all 3,604** existing `articles` rows have `stock_item_id =
  NULL` — no historical line was transformed and **no financial value recalculated** (the column is
  not read by any total/price code; greps confirm the module never touches `montant_ht`/prices).
- **Indexes/unique (CONFIRMED):** `stock_items` unique on `uuid`, `reference`; index on
  `(active,quantity)`, `barcode`, `provider_id`, `stock_category_id`. `stock_movements` indexes on
  `stock_item_id`, `type`, `occurred_at`, morph `source`. `stock_item_ticket` unique
  `(ticket_id,stock_item_id)`. Reasonable.
- **`stock_items` idempotent `up()` (INFO):** guards on `Schema::hasTable` and on the provider index
  (lines 31-73) — a good recovery for the earlier partial-run incident. **Risk (INFO):** if a prior
  run left a *populated* `stock_items` table, the guard would skip creation and not backfill missing
  columns; the recovery for that case is a manual review (acceptable, document it).
- **Soft-delete compatibility (CONFIRMED):** `stock_items`/`stock_categories` use `SoftDeletes`;
  ledger and historical lines resolve soft-deleted items via `withTrashed()`.

---

## 10. Authorization and security

- **Route-level `->can(...)` on every stock route** (`stock-routes.php:24-67`) plus a controller
  `abort_unless(...can())` in every action (defense in depth) — **CONFIRMED**. A user without the
  permission is blocked even by direct HTTP request (test `StockPagesTest` “forbids … dashboard”).
- **Read vs write split (CONFIRMED):** `stock.browse`/`stock.movements.browse` gate reads;
  `stock.items.manage`, `stock.categories.manage`, `stock.adjust`, `stock.receive`,
  `stock.parts.manage` gate writes. Reads never grant writes.
- **No automatic grant (CONFIRMED):** migration `100500` inserts permissions **ungranted**; audit
  verified 8 stock permissions exist and **0** are granted. SuperAdmin bypass (`Gate::before`) is
  the app-wide behavior and remains consistent.
- **Validation against forged IDs (CONFIRMED):** `exists:stock_items,id`, `exists:stock_categories,id`,
  `exists:providers,id`; `stock_item_id` is fetched with `findOrFail`. Items are **not** tenant-scoped
  — see M-1/second half: item/ticket binding is by id, so a user can reference any item/ticket id
  they can reach; combined with M-1 this is an integrity, not confidentiality, concern here because
  the app is effectively single-company.
- **Output safety (CONFIRMED):** no `{!! !!}` in stock views; all values escaped. `note` is stored
  and re-rendered escaped. No SQL injection (query builder/parameter binding; search uses bound
  `like`).
- **Gap:** `stock.parts.manage` does not imply/require ticket context (M-1); there is no policy on
  `Ticket` consumed by the parts controller.

---

## 11. Existing business compatibility

- **Totals/estimates/invoices/credit notes/DN (CONFIRMED untouched):** stock code never writes
  document price columns, `montant_ht`, taxes, or numbering. `Article::stock_item_id` is additive and
  null by default. No stock code touches `invoice_date`, `full_number`, payments or `Bill`.
- **Article description integrity (INFO):** `Article::setDesignationAttribute` still applies
  `nl2br()` to designations (pre-existing behavior). The stock module does not create/modify article
  lines, so it neither triggers nor worsens this; noted only because `stock_item_id` sits on the same
  model.
- **Purchase-order calculations (CONFIRMED):** the receipt reads `articles.quantity` but writes
  nothing to the BC or its totals (M-3 is the only coupling and it is read-only).
- **Hidden coupling to watch:** (a) the BC/invoice/estimate edit forms can change
  `articles.quantity`, which feeds purchasing "remaining" (M-3); (b) tickets deleting while a part
  is reserved (M-4). Neither alters financial history.

---

## 12. Test coverage and results

**Executed during audit (read-only; `maintenanceapp_testing` only):**
- Full suite: **302 passed, 10 failed (1197 assertions)**.
- Stock suite alone: **33 passed, 101 assertions, 0 failures.** Files: `StockDomainTest` (6),
  `TicketPartLifecycleTest` (9), `StockPagesTest` (10), `StockViewsRenderTest` (5), `StockConcurrencyTest` (3).

**The 10 failures are pre-existing and unrelated to stock — CONFIRMED.** Every failing trace is
`SQLSTATE[42S02] … Table 'maintenanceapp_testing.media' doesn't exist` (Spatie medialibrary); the
testing database has no `media` table (verified read-only). They live in
`ClientPagesTest`, `DiagnosticPagesTest`, `TicketPagesTest` — all predate the stock module and touch
media rendering, not stock. The stock module deliberately avoids media.

**Coverage quality assessment:**
- **Strong:** negative-stock refusal, ledger/counter reconciliation, reserve/consume/return/release
  invariants, “request moves no stock”, receipt clamping and null-line exclusion, historical-line
  null-preservation, permission denial, and view rendering. These verify business rules, not just
  HTTP 200 (`assertSee`, service assertions on quantities and movement counts).
- **Weak / missing:**
  - **Concurrency is not truly tested.** `StockConcurrencyTest` is sequential and explicitly says
    so (`:13-23`); it cannot catch H-1. No two-connection test exists (and `RefreshDatabase` makes
    one hard). H-1, L-1, L-4 are therefore unverified by tests.
  - No test for **ticket-part authorization** (M-1) — the only auth test is the dashboard 403.
  - No test for **soft-deleted item history** retention, or for `recalculate()` reserved accuracy.
  - No test for **deadlock/retry** or **partial-failure rollback** across a multi-line receipt.

---

## 13. Deployment risks

1. **Migration on a mixed-engine DB (CONFIRMED risk, mitigated):** the corrected migrations avoid
   FKs to MyISAM and this exact failure already occurred once. The corrected set must be the ones
   deployed; verify no environment still holds the pre-correction `100100` (with the provider FK).
2. **`stock_items` idempotent guard (INFO):** if any environment has a half-built/populated
   `stock_items` from the earlier incident, the guard may skip needed work — verify schema parity
   before deploy (read-only `information_schema` compare).
3. **Locking depends on InnoDB (M-2):** deploy must confirm stock tables are InnoDB in each
   environment; on a MyISAM fallback the guarantees silently weaken.
4. **H-1 under production concurrency:** the moment receipts are used by more than one operator or
   with retries, stock can be double-counted.
5. **Permission assignment is manual:** after deploy, stock permissions are ungranted; nobody can
   use the module until an admin assigns them. Plan the assignment (do not bulk-grant).
6. **Cache/route cache:** new routes/permissions require `route:clear`/`config:clear`/`optimize:clear`
   on deploy; permission cache (`spatie`) is refreshed by the migration but a cached
   `permission` map on long-running workers should be cleared/reloaded.
7. **Historical data:** no historical document is modified by the migrations (nullable column only);
   but `articles` is MyISAM — adding a column takes a table lock for the ALTER (brief write outage
   on `articles`). Schedule accordingly.
8. **No functional rollback of recorded stock:** as the brief states, once movements exist, a code
   rollback that drops the stock tables loses real stock history — treat DB rollback as
   non-reversible after go-live.

---

## 14. Recommended corrections (do not implement in this task)

Priority order:

1. **H-1 (must fix):** serialize receipt processing per purchase order — lock the `BCommand` (or a
   receipt-guard row) **before** reading `receivedByArticle`, so the over-receipt decision and the
   stock increase are atomic against concurrent receipts; add a real two-connection regression test.
2. **M-1:** enforce ticket ownership/permission in `TicketPartController` via a `Ticket` policy
   (mirror `TicketPolicy::canRepear`), not just a hidden panel.
3. **M-2:** add a read-only pre-flight (deploy checklist + optional health check) asserting the five
   stock tables are InnoDB; document the invariant.
4. **M-3:** snapshot/record the ordered quantity for receipts (or forbid editing a BC line once
   receipts exist) so "remaining" is stable.
5. **L-1:** make `TicketPartService::row()` race-safe (`insertOrIgnore` + re-select, or catch the
   unique-violation and reload).
6. **L-2:** consider `bcmath` for stock arithmetic (quantities are money-adjacent and reconciled);
   at minimum keep `round(...,2)` discipline (already present).
7. **L-3/L-4:** document lock ordering; add a bounded retry on deadlock for multi-row operations.
8. **L-5 (M-4):** handle ticket deletion with reserved/consumed parts (release or block), because
   the DB cannot cascade from MyISAM `tickets`.
9. **INFO:** remove or implement `stock.reports.browse` (currently unreferenced) to avoid a
   misleading permission.

---

## 15. Production deployment checklist (proposed — not executed)

1. **Backup:** full DB dump **and** filesystem backup before deploy; confirm restore path.
2. **Compatibility scan (read-only):** `information_schema` report that (a) `stock_*` tables are
   InnoDB, (b) legacy tables' engines are unchanged, (c) no partial/old stock migrations exist.
3. **Migrations:** run `php artisan migrate --force` (the seven `2026_12_13_*` in order). Watch for
   lock time on `articles` (MyISAM ALTER). Confirm `migrate:status` shows all seven.
4. **Permissions:** verify the 8 stock permissions exist; assign to the right users **after** deploy
   via the existing permissions page (never bulk-grant; SuperAdmin already bypasses).
5. **Caches:** `php artisan optimize:clear` (config/route/view/cache) and refresh the spatie
   permission cache; restart queue workers/Octane if used.
6. **Queues:** the module is synchronous (no jobs added); if `QUEUE_CONNECTION` is not `sync`,
   confirm no stock operation was dispatched to a worker (it is not).
7. **Post-deploy smoke (read-only/controlled):** open stock dashboard (403 without perm), create a
   test item, adjust ±, do a partial receipt on a throwaway PO, request/reserve/consume/return on a
   throwaway ticket; verify `stock_movements` and `information_schema` engines; confirm no document
   totals changed.
8. **Rollback:** `php artisan migrate:rollback` restores schema **only if no stock movements exist**
   (down drops the stock tables). **After real movements, do NOT roll back the DB** — roll back the
   application code and keep the tables; reconcile via the ledger.
9. **Partial-deploy failure:** if migrations succeed but the app deploy fails, the module is dormant
   (routes exist but need permissions); keep tables, fix the app, or roll back code — do not drop
   tables with data.

---

## 16. Final readiness assessment

**NOT READY.**

The module is architecturally sound, correctly integrated, well-tested for sequential business
rules, and careful about production data (forward-only migrations, no historical mutation, engine-
safe FKs, ungranted permissions). But it carries a **HIGH-severity lost-update race in purchase
receipts (H-1)** that can overstate stock under concurrency and is **not covered by any test**;
additionally a **MEDIUM authorization gap** on ticket parts (M-1) and a **MEDIUM engine-locking
durability** assumption (M-2) remain. User-visible READY status should only follow:

- **H-1 fixed** and verified with a genuine two-connection/concurrent receipt test;
- **M-1, M-2, M-3** addressed or explicitly, in writing, accepted by the owner with compensating
  controls;
- a controlled **staging** run of the deployment checklist above.

Until then: **NOT READY.** After H-1 (and the M-items) are resolved, the appropriate next step is
**READY FOR STAGING**, followed by **READY FOR PRODUCTION REVIEW** pending operational approval.

---

*Audit complete. No code, migration, configuration, documentation, test or data was modified. The
only artifact created is this report. Awaiting your approval before any correction work.*
