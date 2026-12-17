# Stock Management — MaintenanceApp

> Status: implemented on a forward-only, additive basis. No existing migration was edited, no
> existing business flow, document total, document number or historical record was changed.
> This module belongs to the app the way the rest does: Blade + Tailwind v4 (`x-admin.*` kit),
> Alpine, controller-based flows, Spatie permissions, Pest tests, `uuid` route keys.

## 1. Business purpose

A repair shop consumes **physical spare parts** (screens, batteries, connectors, consumables)
while repairing customer devices. Before this module the app had **no inventory at all**: the
`articles` table is a per-document *line item*, never a catalogue entry.

Stock Management adds the catalogue (`stock_items`), the movement ledger (`stock_movements`),
and the bridge to the two places where parts actually matter:

- **Repair tickets** — a technician requests, reserves, consumes and returns parts.
- **Purchasing** — a purchase order (bon de commande) is received into stock.

The goal is a traceable lifecycle:

```
Purchase (BCommand) -> Receive -> Store -> Reserve (ticket) -> Consume (repair) -> Return / Adjust -> Audit
```

## 2. Supported workflows

### 2.1 Item catalogue
- Create / edit / delete (soft delete) a stock item: reference (auto `ART-00001` if empty),
  barcode, name, description, category, usual supplier, unit, purchase price, active flag.
  (There is **no selling price** and **no minimum threshold**: the module tracks internal
  consumption only, not resale, and offers out-of-stock only — see §4 and §8.)
- Optional **opening balance** when creating an item, recorded as an `initial` movement.
- Optional **photos** on create/edit: up to 5 images per upload (JPG, PNG or WebP, 5 Mo max),
  stored in the Media Library (`stock-item-photos`) with a generated `thumb` conversion; the
  list shows the first thumbnail, the item and edit pages open a **gallery lightbox**
  (previous/next, keyboard arrows, thumbnail strip, touch swipe, original link) and the edit
  page removes photos.
- The counters `quantity` and `reserved_quantity` are **never** editable from a form. They change
  only through movements.

### 2.2 Manual adjustments
- From the item page: an **increase** or **decrease** with a **mandatory reason**.
- Decreases are refused if they would make physical stock negative, or drop it below the amount
  currently reserved.
- Each adjustment is one immutable `stock_movements` row (`manual_in` / `manual_out`).

### 2.3 Repair tickets (see §5)
Request -> reserve -> consume -> return, plus release and forget.

### 2.4 Purchasing (see §6)
Receive a purchase order (partial or repeated) -> stock increase.

### 2.5 Movement history & dashboard
Read-only ledger with filters (item, type, date range, free text) and a dashboard with headline
figures, out-of-stock and recent movements.

## 3. Data model

New tables (all additive, new forward migrations under `database/migrations/2026_12_13_*`):

```
stock_categories        id, uuid, name, slug, description, active, timestamps, softDeletes
stock_items             id, uuid, reference(unique), barcode, name, description,
                        stock_category_id -> stock_categories(null), provider_id -> providers(null),
                        unit, purchase_price,
                        quantity, reserved_quantity, active, timestamps, softDeletes
                        index(active, quantity)
stock_movements         id, uuid, stock_item_id -> stock_items(restrict),
                        type, direction(in|out), quantity, is_reservation,
                        source_type, source_id (nullable morphs),
                        note, user_id -> users(null), occurred_at, timestamps
                        index(stock_item_id), index(type), index(occurred_at), index(source)
stock_item_ticket       id, ticket_id -> tickets(cascade), stock_item_id -> stock_items(restrict),
                        requested_quantity, reserved_quantity, consumed_quantity, returned_quantity,
                        note, added_by -> users(null), timestamps,
                        unique(ticket_id, stock_item_id)
stock_receipt_lines     id, uuid, b_command_id -> b_commands(cascade),
                        article_id -> articles(null), stock_item_id -> stock_items(restrict),
                        quantity, user_id -> users(null), received_at, timestamps
```

Stock item photos live in the existing Spatie Media Library `media` table (collection
`stock-item-photos`, `thumb` conversion). Because the original media migration was removed from
the repository while existing databases kept the table, `2026_12_17_145338_ensure_media_table_exists`
creates it only when missing (never drops it on rollback).

One existing table is **extended, never altered in behaviour**:

```
articles (+ stock_item_id nullable, indexed — NO foreign key)
```

- Nullable on purpose: every existing line keeps `stock_item_id = NULL` and is untouched.
- It only records provenance ("this line was a stock part"); it does **not** change the line's
  designation, quantity, price, discount or the document totals.
- Because stock items are soft-deleted, a historical line can still point at a soft-deleted item
  (`Article::stockItem()` reads with `withTrashed()`).

### 3.2 ENGINE SAFETY — mixed storage engines (production reality)

The legacy database is **mixed-engine**: `providers`, `companies`, `users`, `tickets`, `articles`,
`invoices`, `b_commands`, `permissions` are **MyISAM**; newer tables (`b_livraisons`, …) are InnoDB.
MySQL/MariaDB **cannot create a foreign key that references a non-InnoDB (MyISAM) table** —
attempting it fails with `SQLSTATE[HY000] 1824 Failed to open the referenced table`.

Therefore the stock migrations follow this rule, and future migrations must too:

> **A new table may carry a real foreign key only to another new InnoDB table. Any column that
> references a legacy table (`providers`, `users`, `tickets`, `articles`, `b_commands`, ...) is a
> plain `unsignedBigInteger` column with an index — no `constrained()`.**

Applied in the module:

| Column | References | Constraint |
|---|---|---|
| `stock_items.stock_category_id` | `stock_categories` (new, InnoDB) | FK, `nullOnDelete` |
| `stock_items.provider_id` | `providers` (legacy MyISAM) | **indexed only** |
| `stock_movements.stock_item_id` | `stock_items` (new) | FK, `restrictOnDelete` |
| `stock_movements.user_id` | `users` (legacy) | **indexed only** |
| `stock_movements.source_*` | polymorphic | morph (no FK) |
| `stock_item_ticket.ticket_id` | `tickets` (legacy) | **indexed only** |
| `stock_item_ticket.added_by` | `users` (legacy) | **indexed only** |
| `stock_receipt_lines.b_command_id` / `article_id` / `user_id` | legacy | **indexed only** |
| `articles.stock_item_id` | `stock_items` (new) but on a legacy MyISAM table | **indexed only** |

Consequences handled in code: MyISAM cannot cascade deletes, so nothing relies on a database
cascade across these edges (ticket parts are removed by the application; receipt history is never
deleted; a deleted stock item is soft-deleted, so the optional `articles.stock_item_id` pointer
stays valid). Referential integrity across a legacy edge is enforced by the services, not the DB.

The `stock_items` migration is **idempotent** (`Schema::hasTable` guard + missing-index check) so a
previously interrupted run — which leaves the table created but the failing statement unapplied —
can be completed by re-running `php artisan migrate`.

Models live in `app/Models/Stock`: `StockCategory`, `StockItem`, `StockMovement`,
`StockItemTicket` (pivot), `StockReceiptLine`. The movement type is the enum
`app/Constants/StockMovementType` (implements `HasStatusBadge`, so it renders with
`x-admin.status-badge`).

### 3.1 Why a separate `StockItem` and not `Article`
`Finance\Article` is one line of one document (`articleable` morph). It has no identity across
documents, no stock, no catalogue price, no category. Extending it into a catalogue would break
its role. A separate `StockItem` is justified; the only link is the optional `articles.stock_item_id`.

## 4. Movement types and quantity semantics

`stock_movements.direction` is `in` or `out`; `quantity` is always a positive magnitude; the type
explains the *reason*.

| Type (`StockMovementType`) | direction | reservation | Physical effect | Reserved effect |
|---|---|---|---|---|
| `initial` (Stock initial) | in | no | +q | — |
| `receipt` (Réception fournisseur) | in | no | +q | — |
| `manual_in` (Entrée manuelle) | in | no | +q | — |
| `manual_out` (Sortie manuelle) | out | no | −q | — |
| `consumption` (Consommation réparation) | out | no | −q | — |
| `return` (Retour de pièce) | in | no | +q | — |
| `reservation` (Réservation) | in | **yes** | — | +q |
| `reservation_release` (Libération) | out | **yes** | — | −q |
| `correction` (Correction) | in/out | no | ±q | — |

**Definitions (precise):**
- **Physical quantity** = `stock_items.quantity` = Σ physical deltas of the ledger.
- **Reserved quantity** = `stock_items.reserved_quantity` = Σ reservation deltas.
- **Available quantity** = physical − reserved (what a new consumption/reservation may use).
- **Out of stock** = `quantity ≤ 0`. (There is no low-stock level: the minimum threshold was
  removed with this field reduction.)

Invariants enforced by `StockService` (inside the row lock): `quantity ≥ 0` (unless the caller
explicitly allows negative), `reserved_quantity ≥ 0`, and `reserved_quantity ≤ quantity` at all
times. The ledger is the source of truth; `quantity`/`reserved_quantity` are a read model that
`StockService::recalculate()` can rebuild from the ledger without deleting anything.

## 5. Repair-ticket integration

Model: `stock_item_ticket` (one row per ticket × item), written only by
`App\Services\Stock\TicketPartService`. It keeps four roll-ups: requested, reserved, consumed,
returned, and the matching movements.

| Action | What the user does | Pivot effect | Ledger |
|---|---|---|---|
| **Request** | asks for a part on the ticket | `requested += q` | **none** |
| **Reserve** | holds it | `reserved += up to available` | `reservation` (+held) |
| **Release** | frees a hold | `reserved -= q` | `reservation_release` (−held) |
| **Consume** | actually uses it in the repair | `consumed += q`, and `reserved -= min(q, reserved)` | `consumption` (−physical), plus a release if it was held |
| **Return** | puts a used part back | `consumed -= q`, `returned += q` | `return` (+physical) |
| **Forget** | drops a never-reserved/consumed line | row deleted | none (refused if consumed) |

**Key rules (as required):**
- Adding a part to a ticket (request) does **not** move stock.
- **Consumption is the deduction point**: physical stock drops only when the technician
  *consumes* the part. Removing/adding a part to an **estimate or invoice never moves stock** —
  `articles.stock_item_id` is informational only.
- A consumed part cannot be "forgotten"; it must be **returned** (audited).

UI: the ticket overview (`theme/pages/Ticket/__single_v2`) shows a **"Pièces de rechange"** panel
(`resources/views/components/tickets/stock-parts.blade.php`) with the roll-up table and one
action form. Access: `stock.browse` to see it, `stock.parts.manage` to act.

## 6. Purchasing integration

```
Supplier (providers) -> Purchase order (b_commands + articles) -> Receipt -> Stock increase
```

- A purchase-order **line** may carry `articles.stock_item_id` (set when the buyer knows the
  part). Only such lines are receivable.
- The BC overview shows a **"Réceptionner en stock"** button (`stock.receive`), linking to
  `admin:stock:receipts.show`.
- `App\Services\Stock\PurchaseReceiptService::receive()` increases stock **only at this confirmed
  receipt**, per line, clamped to the remaining ordered quantity; partial receipts are allowed
  and `stock_receipt_lines` records what was received each time.
- Creating a purchase order never touches stock.

### 6.1 Receipt concurrency — locking strategy (audit H-1)

Two operators receiving the same purchase order concurrently must not both pass the over-receipt
check. The purchase order lives in the legacy `b_commands` table, which is **MyISAM on production**,
so `SELECT ... FOR UPDATE` on it is a silent no-op. The receipt flow therefore serializes per PO on
a dedicated **transactional** lock row (verified at runtime by `stock:check`, see §7.2):

- `stock_locks` (one row per scope, `scope = "bcommand:{id}"`). Created with the server's default
  engine; `SchemaGuard`/`stock:check` verify it is on a transactional engine (see §7.2).
- `StockLock::acquire($scope)` does `INSERT IGNORE` then `SELECT ... FOR UPDATE` on that row,
  **as the first statement of the receipt transaction**, before `receivedByArticle()` is read.
- Result: receipts of the same PO run one after another (the second sees the first's committed
  receipt lines); receipts of different POs lock different rows and never block each other.
- Deadlock / lock-wait (MySQL 1205/1213) is retried up to 3 times with jitter; each attempt is
  all-or-nothing, so a failure never leaves a partial receipt or movement.

### 6.2 Receipt quantity basis — ordered quantity snapshot (audit M-3)

`remaining = ordered_quantity − Σ received`. To keep the ceiling independent of the mutable legacy
`articles.quantity` (editable by the generic BC/invoice forms), the **ordered quantity is frozen on
the first receipt** in `stock_receipt_lines.ordered_quantity` (nullable). Later edits to
`articles.quantity` cannot move the over-receipt limit. Historical receipt rows without a snapshot
fall back to the current article quantity, so old receipts stay valid and are never rewritten.

Not turned on by default: the BC create/edit forms do not yet expose a stock-item picker on lines
(see §11). Linking a line today is a data step (see Operational procedures §10).

## 7. Permissions

Created by `2026_12_13_100500_add_stock_permissions`, guard `admin`, **ungranted** (nobody gains
access automatically). Assign per user on the existing permissions page, or rely on SuperAdmin
(`Gate::before`).

| Permission | Grants |
|---|---|
| `stock.browse` | dashboard, item list & detail, category list |
| `stock.items.manage` | create / edit / delete items |
| `stock.categories.manage` | category CRUD |
| `stock.movements.browse` | movement history |
| `stock.adjust` | manual increase / decrease |
| `stock.receive` | receive a purchase order into stock |
| `stock.parts.manage` | request / reserve / consume / return ticket parts |
| `stock.reports.browse` | stock reports (reserved for the reporting phase; no screen yet) |

Every route also requires `auth` and carries its `->can('...')` middleware; controllers re-check
with `abort_unless`. **Assignment strategy:** grant to the stock keeper (`stock.browse`,
`stock.items.manage`, `stock.categories.manage`, `stock.adjust`, `stock.receive`,
`stock.movements.browse`); grant `stock.parts.manage` to technicians (alongside their existing
`ticket.work`); grant `stock.movements.browse` to managers. Do not bulk-grant.

### 7.1 Ticket-part authorization (audit M-1)

`stock.parts.manage` alone does **not** grant access to every ticket. The ticket-parts endpoint
(`admin:stock:tickets.parts.store`) requires the route permission **and** the `Ticket` policy
ability `manageStockParts`, enforced server-side in `TicketPartController::store` via
`$this->authorize('manageStockParts', $ticket)` (and mirrored in the ticket view). The ability is:

```
stock.parts.manage AND ( repairs($ticket)                 // assigned technician (reparations.edit, own ticket)
                         OR reparations.manage_assigned   // manages every technician's repairs
                         OR diagnostic.manage_assigned )   // manages every technician's diagnostics
```

This reuses the existing `User::repairs()` / `worksOnAssigned()` rules (the same check as
`TicketPolicy::canRepear`) — no new role system. A SuperAdmin passes every ability through the
app-wide `Gate::before`, which is the existing SuperAdmin behaviour (same as `canRepear`); it is
not a new exception introduced by stock.

### 7.2 Storage-engine requirement (audit M-2)

Stock integrity relies on **transactions + row-level locking**, which only work on engines that
support them. The stock-critical tables (`stock_categories`, `stock_items`, `stock_movements`,
`stock_item_ticket`, `stock_receipt_lines`, `stock_locks`) must run on a transactional engine
(InnoDB on MySQL/MariaDB).

**Migrations do NOT pin a storage engine.** Each stock table is created with the server's configured
default engine. Pinning a specific engine in a migration is a deployment concern, not a schema
constant, so it is intentionally left to the database configuration.

**Runtime validates the actual engine.** Because the migrations no longer force a specific engine,
the application verifies the real engine at runtime using metadata — *not* by assuming the
configured default:

```
php artisan stock:check      # exits non-zero if any stock table is missing or on a non-transactional engine
```

- `App\Support\Stock\SchemaGuard::engines()` reads the **actual** engine of each table from
  `information_schema.TABLES`.
- `SchemaGuard::supportsTransactions($engine)` asks `information_schema.ENGINES.TRANSACTIONS`, so the
  requirement is "the engine supports transactions", not a hardcoded name. A future transactional
  engine passes; `MyISAM`, `MEMORY`, `CSV`, … fail.
- `SchemaGuard::unsupportedTables()` / `assertTransactional()` list exactly which table has which
  unsupported engine, and the check **fails safe** — it never claims concurrency protection when the
  engine cannot provide it, and it never converts a table or alters the server default.

Legacy tables' engines are **never** converted by this module, and the server default engine is
never changed.

**Requirement summary.** Stock Management requires stock tables on a transactional engine with
effective row-level locking. Whether that is achieved by the server default being InnoDB, or by an
explicit (approved) engine on those tables, is a deployment decision; `stock:check` is the gate.

### 7.3 Lock acquisition order

To avoid deadlocks, locks are always taken in this order: **stock item row first, then the ticket
pivot row**, and the **purchase-order lock row (`stock_locks`) before** any item row in the receipt
flow. Receipt deadlocks/lock-waits are retried (see §6.1).

## 8. Inventory valuation

**Initial release: none.** The module tracks **quantities** precisely (fixed-point
`decimal(12,2)`), never floating point. It stores only `purchase_price` on the item (there is no
selling price — the stock is for internal consumption, not resale) and shows an indicative "valeur
du stock (achat)" on the dashboard (Σ `quantity × purchase_price`).

Trade-offs considered and deferred:
- **Weighted average cost / FIFO** need per-receipt cost layers and per-consumption cost
  attribution — more tables and a clear accounting decision. Not needed to track quantities.
- **Last purchase cost** is a single column and loses history.

**Known limitation (documented):** the dashboard valuation is an *indicative* figure using the
current `purchase_price`, not a true accounting valuation. Stock valuation does **not** and must
not affect invoice totals or reports; it is a separate, future concern.

## 9. Important invariants

1. `stock_movements` is **append-only**. The model exposes no update/delete path; a wrong movement
   is fixed by an opposite `correction`.
2. `quantity`/`reserved_quantity` are written only by `StockService`, inside a
   `SELECT ... FOR UPDATE` row lock, in a DB transaction together with the movement.
3. `0 ≤ reserved_quantity ≤ quantity`; physical stock never goes negative on a guarded operation.
4. **The browser quantity is never trusted.** "Available" is recomputed server-side inside the lock;
   reservations clamp to availability (`reserveUpTo`), consumption re-checks physical stock.
5. Financial document lines are never recalculated by stock code. `articles.stock_item_id` is
   informational; totals are untouched.
6. Historical document lines stay valid: `stock_item_id` is nullable and set to `NULL` on item
   deletion.

## 10. Operational procedures

- **First stock**: create the item and set an *opening balance* (initial quantity) or use a manual
  increase with the reason "inventaire initial".
- **Physical count / correction**: manual increase for a surplus, manual decrease for a shortage,
  always with a reason (e.g. "inventaire 2026-12"). Never edit the ledger.
- **Link a purchase-order line to a stock item** (to make it receivable): set `articles.stock_item_id`
  on that line (a future BC form will offer a picker; today this is a data link).
- **Repair consumes a part**: on the ticket, add the part (request), reserve if you want to hold it,
  then **consume** when it is actually used. If unused, **return** it.
- **Rebuild counters** after any suspected drift (read-only maintenance):
  `app(StockService::class)->recalculate($item)` — never deletes movements.

## 11. Known limitations / next phases

- No stock-item **picker on BC/invoice/estimate line forms** yet (the link exists; the picker is a
  follow-up so the create/edit forms stay untouched in this phase).
- No **multi-warehouse / locations** (single implicit location). Reservation is *quantity-only*,
  not location-aware. Add locations only when the business confirms the need.
- No **automatic reservation** when a part is requested — reservation is an explicit action.
- No numeric **accounting valuation** (see §8).
- `stock.reports.browse` exists but the dedicated reports screen is not built (dashboard covers the
  essentials: current/out of stock and recent movements). It is **kept reserved** for the
  planned reports feature (see docs/STOCK_MANAGEMENT_REMEDIATION.md); it is not granted by default.
- Concurrency is verified by a **deterministic two-connection lock test** (the receipt lock blocks a
  second acquisition of the same scope), not by a forked multi-process run: in the local
  environment forked children complete too fast to reliably overlap, so a fork-based test would pass
  even with the lock removed. See docs/STOCK_MANAGEMENT_REMEDIATION.md.

## 12. Files

- Migrations: `database/migrations/2026_12_13_*` (stock schema), `2026_12_14_*`
  (`stock_locks` registry; `stock_receipt_lines.ordered_quantity` snapshot;
  `100200_*` drops `stock_items.selling_price` and `stock_items.minimum_stock`), and
  `2026_12_17_145338_ensure_media_table_exists` (idempotent `media` table for item photos)
- Models: `app/Models/Stock/*` (incl. `StockLock`), enum `app/Constants/StockMovementType.php`
- Services: `app/Services/Stock/{StockService, TicketPartService, PurchaseReceiptService, InsufficientStockException}.php`
- Support: `app/Support/Stock/{Quantity, SchemaGuard}.php`; command `app/Console/Commands/StockCheckCommand.php`
- Policy: `app/Policies/TicketPolicy.php` (ability `manageStockParts`)
- Controllers: `app/Http/Controllers/Stock/*`; requests `app/Http/Requests/Stock/*`
- Routes: `routes/app-routes/stock-routes.php` (registered in `bootstrap/app.php` as `admin:stock:`)
- Views: `resources/views/theme/pages/Stock/*`, component `resources/views/components/tickets/stock-parts.blade.php`
- Factories: `database/factories/Stock/*`
- Tests: `tests/Feature/Stock/*`
- Deploy check: `php artisan stock:check` (read-only InnoDB verification)
