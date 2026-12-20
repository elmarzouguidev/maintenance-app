# Stock Management — Integrity & Authorization Remediation

> Controlled remediation of the findings in `docs/STOCK_MANAGEMENT_PRODUCTION_AUDIT.md`.
> Production data was never touched. All database work ran only against the dedicated
> `maintenanceapp_testing` database; the suite's `Tests\TestCase` guard refuses any database whose
> name does not end in `_testing`. No production migration was executed. No commit/push/deploy.

## Summary of outcomes

| Audit finding | Severity | Status |
|---|---|---|
| **H-1** Purchase-receipt lost-update race | HIGH | **Fixed** — per-PO InnoDB lock row serializes receipts |
| **M-1** Ticket-part authorization | MEDIUM | **Fixed** — `TicketPolicy::manageStockParts` enforced server-side |
| **M-2** Storage-engine locking assumption | MEDIUM | **Fixed** — explicit InnoDB + `stock:check` fail-safe |
| **M-3** Mutable legacy purchase quantity | MEDIUM | **Fixed** — ordered-quantity snapshot on first receipt |
| **L-1** Pivot first-insert race | LOW | **Fixed** — unique-violation retry, unrelated errors not swallowed |
| **L-2** Float arithmetic | LOW | **Fixed** — bcmath `Quantity` helper, exact decimals |
| **L-4** Lock ordering / deadlock | LOW | **Mitigated** — documented order (item → pivot); receipt lock+retry |
| **M-4** Ticket deletion orphan | LOW | **Not changed** — out of scope; documented (see Remaining limitations) |
| **INFO** Orphan `stock.reports.browse` | INFO | **Kept reserved** — documented; not granted |

Test results: **60 stock tests pass** (167 assertions); **full suite 329 passed / 10 failed**, the 10
being the pre-existing `media`-table failures (unchanged baseline). No new failures.

---

## H-1 — Purchase receipt concurrency race

**Finding.** `PurchaseReceiptService::receive` read the quantity already received from
`stock_receipt_lines` **without a lock**, computed the remaining, then locked only the stock-item
row. Two concurrent receipts of the same PO could both pass the over-receipt check and increase
stock twice.

**Root cause.** The over-receipt *decision inputs* (receipt lines) were read outside any lock, and
the only lock taken (item row) is a different resource from the purchase-order receipt limit. The
natural anchor, `b_commands`, is **MyISAM** on production, where `SELECT … FOR UPDATE` is a no-op —
so even locking the PO row directly would not have worked.

**Correction.**
- New `stock_locks` table (guaranteed InnoDB) used purely as a lock registry.
- `App\Models\Stock\StockLock::acquire($scope)` = `INSERT IGNORE` + `SELECT … FOR UPDATE` on the
  row `scope = "bcommand:{id}"`.
- `PurchaseReceiptService::receive` now runs inside `withReceiptLock()`, which opens the transaction
  and **acquires the PO lock as the first statement**, then reads already-received/snapshot and
  writes receipt lines + stock movements — one atomic unit. Deadlock/lock-wait (1205/1213) retried
  up to 3× with jitter; each attempt all-or-nothing.
- Different POs → different lock rows → no unnecessary serialization.

**Files.** `database/migrations/2026_12_14_100000_create_stock_locks_table.php`,
`app/Models/Stock/StockLock.php`, `app/Services/Stock/PurchaseReceiptService.php`.

**Tests.** `tests/Feature/Stock/StockReceiptConcurrencyTest.php`:
- *Genuine two-connection lock test*: while connection A holds the PO scope lock, a second
  connection's `FOR UPDATE` on the **same** scope blocks (fails with a lock error under a 1 s
  timeout); a **different** scope does not block. **Proven sensitive**: removing the holder's
  `lockForUpdate` makes this test fail.
- Deterministic over-receipt prevention, idempotent ceiling across repeated calls, PO independence,
  atomic rollback on a failing line.

**Verification limitation (honest).** A forked multi-process "race" was attempted and **rejected**:
in this environment the children's transactions complete too fast to reliably overlap, so a fork
test passed even with the lock removed (false positive). The two-connection lock test instead
verifies the exact primitive the service depends on, deterministically.

---

## M-1 — Ticket authorization

**Finding.** `stock.parts.manage` alone let any holder create stock movements on any ticket.

**Root cause.** The ticket-parts controller checked only the stock permission
(`abort_unless(... can('stock.parts.manage'))`) — no ticket relation check.

**Correction.**
- New `TicketPolicy::manageStockParts(User, Ticket)` = `stock.parts.manage` **AND**
  (`User::repairs($ticket)` OR `reparations.manage_assigned` OR `diagnostic.manage_assigned`).
  Reuses existing `User::worksOnAssigned()` rules — the same as `TicketPolicy::canRepear`. No new
  role system.
- Enforced server-side: `TicketPartController::store` calls `$this->authorize('manageStockParts',
  $ticket)`; the ticket view only renders the actionable panel with `@can('manageStockParts', …)`.
- The route keeps its coarse `->can('stock.parts.manage')` gate (defence in depth).
- SuperAdmin still passes via the app-wide `Gate::before` — identical to existing `canRepear`
  behaviour, documented, not a new exception.

**Files.** `app/Policies/TicketPolicy.php`, `app/Http/Controllers/Stock/TicketPartController.php`,
`resources/views/theme/pages/Ticket/__single_v2/index.blade.php`,
`resources/views/components/tickets/stock-parts.blade.php`.

**Tests.** `tests/Feature/Stock/TicketPartAuthorizationTest.php`: assigned technician allowed;
`stock.parts.manage` without relation forbidden; assigned technician without stock permission
forbidden; work-manager allowed; unassigned + `ticket.work` forbidden; direct HTTP without
permission forbidden; SuperAdmin allowed (documented bypass).

---

## M-2 — Storage-engine locking assumption

> **Amendment (see §"Amendment — engine declarations removed" at the end).** The migration-level
> `$table->engine = 'InnoDB'` / `ALTER ... ENGINE=InnoDB` pinning described below was **removed** in a
> follow-up task. Migrations now rely on the server default; the runtime check (`SchemaGuard` +
> `stock:check`) is now **metadata-driven** (information_schema.ENGINES) and remains the gate. The
> text below is kept as the historical record of the original remediation phase.

**Finding.** Concurrency guarantees silently depend on the stock tables being InnoDB; nothing
detected drift.

**Correction.**
- The six stock-critical tables are created **explicitly** `$table->engine = 'InnoDB'` (in the
  create migrations and the new `stock_locks` migration), independent of the DB default.
- `App\Support\Stock\SchemaGuard` reads `information_schema` (`engines()`,
  `nonTransactionalTables()`, `assertTransactional()`), and
  `php artisan stock:check` prints a table and **exits non-zero** if any stock table is missing or
  not InnoDB — fail safe, never a silent claim.
- Legacy tables' engines are never converted.

**Files.** the `2026_12_13_*` create migrations, `2026_12_14_100000_*`,
`app/Support/Stock/SchemaGuard.php`, `app/Console/Commands/StockCheckCommand.php`.

**Tests.** `tests/Feature/Stock/SchemaGuardTest.php`: all stock tables InnoDB; `stock:check`
succeeds. (The "detect drift" branch is not exercised by ALTERing a table — that would be
schema-mutating on a shared table; it is documented instead.)

---

## M-3 — Mutable legacy purchase quantity

**Finding.** "Remaining to receive" depended on `articles.quantity` (MyISAM, editable by the generic
BC/invoice forms).

**Correction.**
- New nullable `stock_receipt_lines.ordered_quantity` (decimal 12,2), written on every receipt.
- `remaining = ordered_quantity (snapshot) − Σ received`; the ceiling for a line is the first
  snapshot recorded. Editing `articles.quantity` afterwards cannot move the limit.
- Legacy receipt rows without a snapshot fall back to the current article quantity → historical
  receipts stay valid and are never rewritten. **No historical value is invented or overwritten.**

**Files.** `database/migrations/2026_12_14_100100_add_ordered_quantity_to_stock_receipt_lines_table.php`,
`app/Models/Stock/StockReceiptLine.php`, `app/Services/Stock/PurchaseReceiptService.php`.

**Tests.** `StockReceiptConcurrencyTest`: "freezes the ordered quantity so editing articles.quantity
cannot bypass the limit".

**Historical data assumption.** The snapshot is captured from the current `articles.quantity` at the
first *new* receipt after deploy. This does not assert what the original order quantity "should"
have been historically; it only prevents future drift. Existing receipts are untouched.

---

## Phase 5 — remaining findings

- **L-1 pivot insert race.** `TicketPartService::row()` now catches
  `UniqueConstraintViolationException` (the unique `(ticket_id, stock_item_id)`), re-selects the
  winner's row under lock, and proceeds. Unrelated DB errors are **not** swallowed (only that
  specific exception is caught).
- **L-2 float arithmetic.** New `App\Support\Stock\Quantity` (bcmath, scale 2) is used by
  `StockService`, `TicketPartService`, `PurchaseReceiptService`, and `StockItem::availableQuantity()`.
  Storage stays `DECIMAL(12,2)`; only the PHP math changed. Tests: `QuantityArithmeticTest`.
- **L-4 lock ordering.** Documented and applied: stock **item row first, then ticket pivot**; the
  receipt **PO lock row first**, then item rows. Receipt deadlock/lock-wait retried.
- **INFO orphan permission `stock.reports.browse`.** Confirmed unused (only created by the
  permission migration; `PermissionGroups` groups by prefix). **Kept reserved** for the planned
  reports feature; it is not granted by default and no reporting module was built. Removing it would
  need a separate approved change.

---

## Files modified

- `app/Services/Stock/StockService.php` (decimal arithmetic; unchanged semantics)
- `app/Services/Stock/TicketPartService.php` (decimal; race-safe pivot; lock order)
- `app/Services/Stock/PurchaseReceiptService.php` (lock + snapshot + retry)
- `app/Models/Stock/StockLock.php` (new), `app/Models/Stock/StockItem.php` (availableQuantity → exact string),
  `app/Models/Stock/StockReceiptLine.php` (ordered_quantity)
- `app/Support/Stock/SchemaGuard.php` (new), `app/Support/Stock/Quantity.php` (new)
- `app/Console/Commands/StockCheckCommand.php` (new)
- `app/Policies/TicketPolicy.php` (new ability `manageStockParts`)
- `app/Http/Controllers/Stock/TicketPartController.php` (policy + string-safe reserve/release)
- `resources/views/theme/pages/Ticket/__single_v2/index.blade.php`,
  `resources/views/components/tickets/stock-parts.blade.php` (manage flag via policy)
- `database/migrations/2026_12_13_*` (explicit `engine = InnoDB` on the five create migrations)
- Tests: new `StockReceiptConcurrencyTest`, `TicketPartAuthorizationTest`, `TicketPartIdempotencyTest`,
  `SchemaGuardTest`, `QuantityArithmeticTest`; existing `TicketPartLifecycleTest` / `StockConcurrencyTest`
  assertions adapted to the exact-decimal string returns (values unchanged).

## Migrations added

- `2026_12_14_100000_create_stock_locks_table` — InnoDB lock registry.
- `2026_12_14_100100_add_ordered_quantity_to_stock_receipt_lines_table` — nullable ordered snapshot.

Both are forward-only and additive; `down()` drops only what they add. They were applied to the
**testing** database only and validated by a full `migrate:fresh` of that disposable database.

## Tests added and results

- 60 stock tests pass (167 assertions). Full suite: **329 passed / 10 failed** (the 10 unchanged
  pre-existing `media`-table failures, unrelated).
- Concurrency: deterministic two-connection proof of the PO lock (sensitive to `FOR UPDATE`),
  plus over-receipt, idempotent ceiling, independence, atomic rollback.
- Authorization: seven cases incl. the M-1 gap and direct HTTP.
- Engine: all stock tables InnoDB; `stock:check` passes.
- Quantities: exact decimal arithmetic.
- Idempotency: repeated request/reserve/consume/return/release/forget behaviour.

## Remaining limitations

- **M-4** ticket deletion with reserved/consumed parts is not handled by this task (MyISAM cannot
  cascade; deleting a ticket could orphan `stock_item_ticket` rows). Out of scope; recorded for a
  follow-up. Recommend blocking ticket deletion when parts are reserved, or releasing them.
- Concurrency is verified by a two-connection lock test, not a real forked race (environment
  limitation explained in H-1).
- No stock-item picker on BC/invoice/estimate forms yet; no reports screen; single location.
- `stock.reports.browse` remains unused-but-reserved.

## Deployment considerations

1. **Back up** the database before deploy.
2. Run `php artisan migrate` — this applies two new forward-only migrations (in addition to the
   stock schema already deployed in the earlier phase). No legacy table engine is changed.
3. Run **`php artisan stock:check`** and require exit code 0 (all stock tables InnoDB).
4. Assign the stock permissions (still ungranted); nobody has access until granted.
5. `route:clear` / `config:clear` / `optimize:clear`; refresh the spatie permission cache.
6. Post-deploy: create a test item, adjust ±, partial-receive a throwaway PO, request/reserve/
   consume/return on a throwaway ticket assigned to the operator; confirm `stock_movements`,
   locked ceilings and authorization.
7. **Rollback caution:** once movements exist, do **not** roll back the schema; roll back code only.
   The two new migrations are additive and safe to leave in place.

## Decisions still requiring your approval

- **M-4** (ticket deletion vs reserved parts): block deletion or auto-release? Needs a business rule.
- Whether to eventually **remove** the reserved `stock.reports.browse` (or build the reports screen).
- Confirm the ticket-part authorization policy (assigned technician / work manager / SuperAdmin) is
  the intended business rule — it mirrors `canRepear`; adjust if the shop wants a different scope.

---

## Amendment — engine declarations removed (follow-up)

**Objective.** Do not hardcode a database storage engine in stock migrations, while keeping every
integrity guarantee.

**What changed.**
- No stock migration pins a storage engine. (The five create migrations never contained
  `$table->engine = 'InnoDB'` at HEAD — verified with `git log -S`; the profile issue was instead the
  `stock_locks` migration's migration-time `ALTER ... ENGINE=InnoDB` via `SchemaGuard::ensureInnoDb()`.)
  That call was **removed**; `stock_locks` is now created with the server's default engine.
- `SchemaGuard::ensureInnoDb()` was **deleted** (it altered the engine at migration time).
- The **runtime** requirement is preserved and made metadata-driven: `SchemaGuard` now reads the
  **actual** engine from `information_schema.TABLES` and asks `information_schema.ENGINES.TRANSACTIONS`
  whether that engine supports transactions (`supportsTransactions()`), instead of comparing to the
  literal string "InnoDB". `stock:check` prints each table's real engine and exits non-zero on any
  non-transactional/missing table, naming the exact table and engine. It never converts a table and
  never changes the server default.

**What did NOT change.** `StockService`, transactions, `SELECT ... FOR UPDATE`, `StockLock`,
`PurchaseReceiptService` locking, permissions/authorization, decimal arithmetic, and all business
rules are untouched. Only the migration-level engine pinning and the engine-name matching changed.

**Environment observation.** The local/testing MySQL server default is **InnoDB**
(`default_storage_engine = InnoDB`). After `migrate:fresh` on the disposable testing DB with no engine
pinning, all six stock tables were created as **InnoDB** and `stock:check` passed. If an environment's
default engine were non-transactional, `stock:check` would fail (actionable), and operators must fix
the environment or apply an explicitly approved engine — the application does not do it silently.

**Tests.** `tests/Feature/Stock/SchemaGuardTest.php` now asserts: no migration pins an engine; the
six tables are watched; the classifier reads server metadata (InnoDB → true, MyISAM → false); a
throwaway MyISAM probe table is detected as unsupported (and dropped); `stock:check` succeeds when
tables are transactional. The two-connection receipt-lock test still passes and remains **sensitive**
(fails if `FOR UPDATE` is removed).

---

## Amendment — selling price & minimum threshold removed (follow-up)

**Business decision.** The shop uses stock only to track its **own consumption** of spare parts, not
to resell them. Two item fields therefore had no meaning and were removed:
`stock_items.selling_price` (no resale) and `stock_items.minimum_stock` (the "low stock" level it
powered).

**Change.** A forward-only migration (`2026_12_14_100200_*`) drops both columns. The fields, casts,
validation rules, form inputs, detail rows and factory values were removed. The **"Stock faible"
(low-stock)** dashboard card, its list, the item-list "Seuil"/"Faible" column/badge and the `state=low`
filter were removed with it; **"Rupture de stock" (out of stock)** remains (it needs only `quantity`).
`StockItem::isLowStock()` and `scopeLowStock()` are gone.

**Untouched.** The stock ledger (`stock_movements`), `StockService`, reservations/consumption,
purchase receipts, `StockLock`, transactions/`FOR UPDATE`, permissions and authorization, and
`purchase_price` (used for the indicative stock value) are unchanged. No historical record used
these two configuration columns.

**Tests.** Existing stock tests updated (removed the two fields from form submissions/setup; the
low-stock classification test now asserts out-of-stock and that `isLowStock` no longer exists). Stock
suite: 64 passing; full suite unchanged at 333 passed / 10 pre-existing `media`-table failures.
