# MaintenanceApp — Project Discovery Report

> Discovery only. No application code, schema, dependency or configuration was changed to produce
> this report. The only file written is this document.
>
> Evidence labels used throughout:
> - **CONFIRMED** — directly established by code or configuration.
> - **INFERENCE** — strongly suggested by the implementation but not explicitly established.
> - **UNKNOWN** — cannot be established from repository inspection (e.g. live production data or
>   the actual production schema).
> - **RECOMMENDATION** — proposed improvement; nothing was applied.

---

## 1. Executive summary

**CONFIRMED** — `casamaintenance` / MaintenanceApp is a Moroccan (French-language, MAD currency)
**repair-shop management back office**. It runs the full lifecycle of a device repair:
client intake → repair ticket → diagnosis → estimate (devis) → client approval → repair →
delivery → invoice → payment, plus warranties, credit notes, suppliers, purchase orders and
delivery notes.

**CONFIRMED** — The stack is Laravel 13 on PHP 8.4, MySQL, mPDF for PDFs, and a local
**Tailwind CSS v4 + Alpine.js** UI kit (`ui-kit/`). The application is server-rendered Blade.
There is **no Livewire**: all former Livewire components were replaced by controllers and Blade
(BACKLOG.md references this explicitly; `app/Livewire` does not exist).

**CONFIRMED** — Architecture is a classic Laravel MVC with pragmatic additions: Form Requests,
Policies + Spatie permissions, a thin repository layer (only tickets/clients/providers),
two Action classes and two calculation services (TVA / remise). Business logic is mostly in
controllers, with state changes driven by **integer status constants** and **pivot history rows**.

**CONFIRMED** — The front end is mid-migration. 59 views extend the new Tailwind `layouts.admin`,
but 46 view files still contain Bootstrap-era markup (`col-md-`, `btn btn-`). A per-view migration
is in progress (see `MIGRATION_AUDIT.md`, `BACKLOG.md`).

**CONFIRMED** — There is **no stock/inventory concept anywhere** in the codebase: no product model,
no stock field, no warehouse table, no quantity-on-hand. The `articles` table is a
**line-item table for financial documents** (polymorphic), not a catalogue. Stock Management must
be designed as a new domain (Section 10).

**CONFIRMED** — The full test suite runs on a dedicated MySQL `maintenanceapp_testing` database and
refuses any other database. Current run: **269 passed, 10 failed**. All 10 failures come from one
missing table (`media`) in the local testing database, not from application logic (Section 15).

---

## 2. Verified technology stack

| Concern | Verified value | Evidence | Label |
|---|---|---|---|
| PHP | 8.4.28 | `php -v`; `composer.json` `"php": "^8.4"` | CONFIRMED |
| Laravel | v13.44.1 | `composer.lock` | CONFIRMED |
| Database (dev) | MySQL, db `maintenanceapp`, host localhost:3306 | `.env` | CONFIRMED |
| Database (tests) | MySQL, db `maintenanceapp_testing` | `phpunit.xml`, `tests/TestCase.php` | CONFIRMED |
| Cache/Queue/Session (dev) | file / sync / file | `.env` | CONFIRMED |
| Mail | SMTP | `.env` (`MAIL_MAILER=smtp`) | CONFIRMED |
| PDF | mPDF v8.3.2 | `composer.lock`; `app/Support/PdfGenerator.php` | CONFIRMED |
| Excel | maatwebsite/excel 4.0.7 | `composer.lock`; `app/Exports/*` | CONFIRMED |
| Permissions | spatie/laravel-permission 8.5.2 | `composer.lock`; `User` uses `HasRoles` | CONFIRMED |
| Media | spatie/laravel-medialibrary 11.23.15 | `composer.lock`; `Client`, `Ticket`, `Company` implement `HasMedia` | CONFIRMED |
| Settings | spatie/laravel-settings 3.10.3 | `app/Settings/*` | CONFIRMED |
| Query filtering | spatie/laravel-query-builder 7.3.9 | controllers use `QueryBuilder::for` | CONFIRMED |
| Search | laravel/scout 11.11.0, driver `collection` | `config/scout.php` | CONFIRMED |
| Backup | spatie/laravel-backup 10.5.1 | `config/backup.php`, `app/Jobs/Backup` | CONFIRMED |
| Phone validation | propaganistas/laravel-phone 6.1.0 | `composer.lock` | CONFIRMED |
| HTML sanitisation | symfony/html-sanitizer 8.2.0 | `app/Support/HtmlSanitizer.php` | CONFIRMED |
| API tokens | laravel/sanctum 4.5.0 | `routes/api.php` | CONFIRMED |
| Tests | Pest 5.3.7 | `composer.json`, `tests/Pest.php` | CONFIRMED |
| Formatter | laravel/pint 1.32.3 | dev dependency | CONFIRMED |
| Tailwind CSS | **v4.3.5** | `package.json` | CONFIRMED |
| Tailwind Vite plugin | `@tailwindcss/vite` ^4.3.5 | `package.json`, `vite.config.mjs` | CONFIRMED |
| Vite | ^8.0.5 | `package.json` | CONFIRMED |
| Alpine.js | ^3.15.11 (+ anchor, collapse, focus, persist) | `package.json` | CONFIRMED |
| laravel-vite-plugin | ^3.2.0 | `package.json` | CONFIRMED |

**CONFIRMED — intended future versions vs installed:** `composer.json` requires `laravel/framework
^13.0` and `maatwebsite/excel ^4.0`; both resolve to the installed majors above. There is no
version drift between the declared constraint and the lock for the core packages.

**NOTE (CONFIRMED)** — `livewire/livewire` still appears once in `composer.lock` as a transitive
entry from the lock history, but (a) it is not in `composer.json` require, (b) `app/Livewire`
does not exist, (c) `config/livewire.php` was removed, and (d) BACKLOG.md BL-28 records "Livewire
and config/livewire.php are removed". **It is not active.** Do not assume Livewire for new work.

---

## 3. Repository structure

**CONFIRMED** — Top-level layout:

```
app/                199 PHP files (25 domain sub-namespaces, see below)
bootstrap/          app.php (routing + middleware + exceptions), providers.php
config/             standard Laravel config + app-config.php, backup.php, backup-provider.php
database/           69 migrations, factories (many stubs), seeders
docs/               created by this discovery (this file only)
helpers/helpers.php global helpers, autoloaded via composer "files"
public/             build/ (Vite output), assets/libs/{apexcharts,tinymce}, vendor/ui-kit, storage symlink
resources/
  css/ui-kit.css    the single CSS entry point
  js/app.js         Alpine + UI kit registration
  lang/{en,fr}      translations (app is French)
  views/            layouts/, components/, theme/pages/..., theme/*_template (PDF), vendor/ (mail, pagination)
routes/             web.php, api.php, console.php, app-routes/, developper/
tests/              Feature (33 files), Unit (3 files), Pest.php, TestCase.php
ui-kit/             the design system source (Tailwind v4 + Blade + Alpine), REFERENCE.md
vendor/, node_modules/
MIGRATION_AUDIT.md  Bootstrap→Tailwind migration audit (large, historical)
BACKLOG.md          open/fixed defect register (BL-xx), authoritative for known bugs
AGENTS.md, CLAUDE.md project instructions for agents
```

**CONFIRMED** — `app/` domain namespaces:

- `Actions/Commercial` (SendDocumentByMail, UpdateDocumentArticle)
- `Casts`, `Collections/Report`, `Constants` (Etat, Status, Response, InvoiceStatus, EstimateStatus)
- `Console/Commands`, `Exports`, `Filters/QueryFilters`, `Helpers`
- `Http/Controllers` split into `Administration/*`, `Commercial/*`, `API/V1`, `Authentification`,
  `Developper`, `Export`, `Rapport`, `Web`
- `Http/Middleware` (RedirectorMiddleware, ForceHttps), `Http/Requests` (Form Requests, by domain)
- `Http/Resources`, `Imports`, `Jobs` (Backup, Importer/CSV), `Mail/Commercial/*`
- `Models` (`Finance/*`, `Utilities/*`, `Scopes/*`, `Filters/*`), `Overridden/Spatie/MediaLibrary`
- `Policies` (9), `Providers` (5), `Repositories` (Client, Provider, Ticket), `Rules`
- `Services/Commercial` (Remise, Taxes), `Settings`, `Support` (boards, PDF, UI kit helpers), `Traits`, `View/Composers`

**CONFIRMED — `admin-panel-theme/` is NOT present.** The task mentions this ThemeForest folder, but
it does not exist in the working tree. BACKLOG.md BL-30 records the Skote HTML demo pack was
**deleted on 2026-12-01**. The theme material that survives is the purpose-built `ui-kit/`
directory (Section 11). This is an important correction to the task's assumptions.

---

## 4. Architecture overview

**CONFIRMED — Application entry points**
- Web: `routes/web.php` (public PDF views + password reset + local-only `_ui-kit-check`).
- Authenticated app: registered in `bootstrap/app.php` `->withRouting(then: ...)` under `/app`,
  `/app/commercial`, `/app/backup`, `/dev`, each from files in `routes/app-routes/` and
  `routes/developper/`.
- API: `routes/api.php` (Sanctum `auth:sanctum` `/user`, plus one `web+auth` client list).
- Console: `routes/console.php` (`inspire`) and `app/Console/Commands`.

**CONFIRMED — Route groups and middleware** (`bootstrap/app.php`):
- Global `web`: `RedirectorMiddleware` (redirects `/app` → `admin:home`) and `ForceHttps`
  (production HTTPS redirect).
- `api`: `throttle:api` (60/min).
- Aliases: `role`, `permission`, `role_or_permission` (Spatie).
- Guests and logged-in users are redirected to `admin:auth:login` / `admin:home`.
- All `/app` business routes require `auth`; financial routes additionally use Spatie
  `->can('x.y')` route middleware or policy `authorize()` in controllers.

**CONFIRMED — Request flow (typical page):**
`Route` → `Controller` (optionally `FormRequest` validation + `$this->authorize`) → Eloquent models
+ `QueryBuilder` filters → `Blade` view extending `layouts.admin`. The layout is fed by
`AdminLayoutComposer` (navigation) and, for the invoice list, `TicketComposer`.

**CONFIRMED — Where business logic lives:**
- Mostly **controllers** (state transitions on tickets, totals computation on documents).
- **Services:** `Services/Commercial/Taxes/TVACalulator` (trait) and
  `Services/Commercial/Remise/RemiseCalculator` (trait). TVA is hardcoded at **20 %**.
- **Actions:** `SendDocumentByMail` (email + mark sent + history) and `UpdateDocumentArticle`
  (update one line + recompute totals + history, in a DB transaction).
- **Base logic:** `app/Helpers/Helper.php` (`ticketApp::ticketSetting()`), `config/app-config.php`
  (numbering prefixes and start numbers, defaults for due dates and conditions).

**CONFIRMED — Numbering strategy:** Document codes are assigned in model `boot()::creating`
(Ticket, Invoice, Estimate, InvoiceAvoir, BCommand, BLivraison, Client, Provider). Sequence numbers
derive from `max(code)+1` (or a configured start), with a company-level prefix. There is no DB
sequence table; this is a concurrency risk (Section 17).

**INFERENCE — Two overlapping "service container" styles coexist:** Laravel's container (bindings
via `RepositoryServiceProvider`, facades `PDF`, `ticketApp`) and legacy repository classes with an
internal cache manager driven by `config/app-config.php`. The repositories are used mainly for
simple selects; the cache path is effectively disabled (`use-cache => false`).

---

## 5. Domain/module map

Each domain below states purpose, models, tables, controllers, business rules, status fields,
permissions and dependencies. Labels reflect code evidence.

### 5.1 Clients
- **Purpose** — Companies/individuals who bring devices in. CONFIRMED.
- **Model / table** — `App\Models\Client` / `clients`.
- **Fields** — entreprise, contact, telephone, email, addresse, rc, ice, category_id, description,
  logo, code (auto), uuid. `telephone` and `ice` are `unique`; email nullable unique.
- **Relations** — `tickets()` hasMany; `invoices()`, `invoicesAvoir()`, `blivraisons()` hasMany;
  `bills()` hasManyThrough Invoice; `category()` belongsTo (withDefault);
  `company()` belongsTo Company (withDefault) — **but `clients` has no `company_id` column**, so this
  relation is effectively orphan (see Section 17); `telephones()`/`emails()` morphMany.
- **Controllers** — `Administration/Client/ClientController` (list, create, edit, phones/emails,
  delete, show profile), `Administration/Client/ImportClientController`, `Export/ClientExportController`.
- **Business rules** — `Client::boot` sets `code = CLT + zero-padded id`. `scopeListing` searches
  code/entreprise/telephone/email/ice, order by code desc. Delete is a **no-op** (returns success,
  does not delete — matches BACKLOG BL-20 pattern for related features; `ClientController::delete`
  shows success but the delete call is commented out). CONFIRMED (commented `// $client->delete();`).
- **Permissions** — `client.browse/read/create/edit/delete`.
- **Dependencies** — Tickets and all financial documents FK to client.

### 5.2 Repair tickets
- **Purpose** — A device brought in for repair; the spine of the workflow. CONFIRMED.
- **Model / table** — `App\Models\Ticket` / `tickets`.
- **Fields** — code, code_retour, is_retour, retour_number, article, article_reference,
  description, photos(string, legacy), etat, status, user_id (technician), client_id,
  can_invoiced, livrable, started_at, finished_at, can_make_report, priority, active, published,
  timestamps, softDeletes (**column exists, trait `SoftDeletes` commented out**).
- **Relations** — `client()`, `technicien()` (belongsTo user_id), `users()` belongsToMany
  (ticket_user), `statuses()` belongsToMany Status via `ticket_status` (pivot: description,
  start_at, end_at, ticket_stop, user_id), `estimates()` belongsToMany via `ticket_estimate`,
  `invoices()` belongsToMany via `ticket_invoice`, `comments()`, `reports()` (diagnose/reparation),
  `delivery()` hasOne, `warranty()` hasOne.
- **Controllers** — `Administration/Ticket/TicketController` (list/new/all, create, store, show,
  edit, update, attachments, media, history, delete, reassign, settings),
  `Administration/Diagnostique/DiagnostiqueController`, `Administration/Reparation/ReparationController`,
  `Administration/Admin/DashboardController` (delivery, invoiceable).
- **Business rules (CONFIRMED)** — See Section 7 for the state machine. Notable:
  - `Ticket::boot` numbers tickets from `ticketApp::ticketSetting()->start_from` or `max(code)+1`;
    a "retour" ticket gets `code_retour = <parent code>-R-<n>`. `getCodeAttribute` returns
    `code_retour` when `is_retour`.
  - `Ticket::store` cloning a return ticket also clones estimates/invoices pivots, technician and
    statuses from the parent.
  - `update` records a status-pivot row when the client changes.
- **Permissions** — `ticket.browse/read/create/edit/delete/work/reassign/photos.manage`,
  `ticket.delivery.*`, `diagnostic.*`, `reparations.*`.
- **Dependencies** — Client (required), User (technician), Status lookup, Estimate/Invoice pivots,
  Report, Delivery, Warranty.

### 5.3 Diagnosis
- **Purpose** — Technician writes a diagnostic report and decides reparable / not reparable.
- **Models/tables** — `Utilities/Report` (`reports`, type = `diagnostique`|`reparation`),
  ticket status pivot `ticket_status`.
- **Controller** — `DiagnostiqueController` (`index` board, `diagnose`, `storeDiagnose`, `sendConfirm`).
- **Rules (CONFIRMED)**
  - First opening by a technician with `ticket.work` **auto-assigns** them and sets
    status `EN_COURS_DE_DIAGNOSTIC`.
  - Saving the report sets `etat`. If the user sends it and `etat == REPARABLE` →
    status `EN_ATTENTE_DE_DEVIS`, diagnostic report `close_report = true`. If
    `etat == NON_REPARABLE` → status `RETOUR_NON_REPARABLE`.
  - `sendConfirm` records the client's estimate answer: accepted → status `A_REPARER` and all the
    ticket's estimates set to `DEVIS_ACCEPTE`; refused → `RETOUR_DEVIS_NON_CONFIRME` and estimates
    `DEVIS_NON_ACCEPTE`.
- **Permissions** — `diagnostic.assigned.browse`, `diagnostic.manage_assigned`, `diagnostic.edit`,
  `diagnostic.send_report`, `diagnostic.browse`, `diagnostic.confirm`.

### 5.4 Repair
- **Purpose** — Technician repairs and finishes.
- **Controller** — `ReparationController` (`single`, `store`).
- **Rules (CONFIRMED)** — Opening the repair page by the assigned technician sets
  `EN_COURS_DE_REPARATION`. Saving with `reparation_done` sets `PRET_A_ETRE_LIVRE`,
  `can_invoiced = true`, `finished_at = now()`, closes the repair report.
- **Permissions** — `reparations.assigned.browse`, `reparations.edit`, `reparations.complete`,
  `reparations.manage_assigned`.

### 5.5 Estimates (devis)
- **Model / table** — `Finance/Estimate` / `estimates`.
- **Fields** — code, full_number, price_ht, price_total, price_tva, ht_price_remise, status,
  estimate_date, due_date, payment_mode, invoice_id, client_id, company_id, is_send, is_invoiced,
  active, condition_general, notes.
- **Controller** — `Commercial/Estimate/EstimateController`.
- **Rules (CONFIRMED)** — Created with articles (line items) and attached tickets; every attached
  ticket moves to `EN_ATTENTE_DE_BON_DE_COMMAND`. `createInvoice` pre-fills the invoice form from
  the estimate. Converting to invoice sets `is_invoiced = true` on the estimate. **Update totals
  are additive** (`price_ht = price_ht + newLinesTotal`), i.e. a new line is added to the existing
  total — the edit page adds lines, it does not re-price the whole document (Section 17).
- **Permissions** — `estimates.browse/read/create/edit/delete`.
- **Status** — `estimates.status` holds the client response (`EstimateStatus` enum: Pending=0,
  Accepted=1, Refused=2) plus `is_send`/`is_invoiced`.

### 5.6 Invoices
- **Model / table** — `Finance/Invoice` / `invoices`.
- **Fields** — code, full_number (unique), bl_code, bc_code, price_ht/total/tva (decimal 12,2),
  status, remise, invoice_date, due_date, payment_date, type (normal|avoir), has_avoir, is_paid,
  is_send, active, admin_notes, client_notes, condition_general, client_id, company_id
  (no `ticket_id` since the 2026-12-01 pivot migration).
- **Controller** — `Commercial/Invoice/InvoiceController` + `Administration/Invoice/PDFBuilderController`.
- **Rules (CONFIRMED)** — Created with articles + attached tickets; initial status `non-paid`.
  `Invoice::boot` numbers per company. `awaitingInvoice` scope = reparable + status LIVRE +
  can_invoiced + no invoice.
- **Permissions** — `invoices.browse/read/create/edit/delete`.
- **Status** — `status` string: `impayee` (migration default) / `non-paid` / `paid`.
  **Inconsistent vocabulary** — see Section 17.

### 5.7 Credit notes (avoirs)
- **Model / table** — `Finance/InvoiceAvoir` / `invoice_avoirs`.
- **Fields** — full_number, code, invoice_number, bl_code, bc_code, prices, status, dates,
  client_id, ticket_id, company_id, invoice_id.
- **Controller** — `Commercial/InvoiceAvoir/InvoiceAvoirController`.
- **Rules (CONFIRMED)** — Created from a chosen invoice; `status = 'paid'`; invoices without an
  avoir feed the create form. `InvoiceAvoir` has no `is_paid` column (unlike Invoice).

### 5.8 Payments (règlements)
- **Model / table** — `Finance/Bill` / `bills`.
- **Fields** — code, full_number (`REGL-xxxxx`), reference, prices, status, bill_mode, bill_date,
  notes, billable_id/type, company_id, added_by.
- **Controller** — `Commercial/Bill/BillController`.
- **Rules (CONFIRMED)** — A bill is polymorphic (`billable`). Creating a bill on an invoice copies
  the invoice totals and sets the invoice `status = paid` (`is_paid = true` in one path only).
  Deleting a bill resets the invoice to `non-paid`. The invoices still to pay = `doesntHave('bill')
  ->doesntHave('avoir')`.
- **Permissions** — `payments.browse/read/create/edit/delete`.

### 5.9 Suppliers (fournisseurs)
- **Model / table** — `Finance/Provider` / `providers`.
- **Controller** — `Commercial/Provider/ProviderController`.
- **Rules (CONFIRMED)** — `code = FRNS + id`. `bCommands()` hasMany. Phones/emails polymorphic.
  Has its own list + xlsx/pdf export.
- **Permissions** — `providers.browse/read/create/edit/delete`.

### 5.10 Purchase orders (bons de commande, BC)
- **Model / table** — `Finance/BCommand` / `b_commands`.
- **Controller** — `Commercial/BCommand/BCommandController`.
- **Rules (CONFIRMED)** — Supplier-facing document with line items, `date_command`, `status`
  (`approved` default). Numbered per company (`BON-…`).

### 5.11 Delivery notes (bons de livraison, BL)
- **Model / table** — `Finance/BLivraison` / `b_livraisons`.
- **Controller** — `Commercial/BL/BLController`.
- **Fields** — prices, status, date_bl, date_approved, date_due, provider_id (nullable),
  client_id (nullable), company_id (nullable), bc_number, condition_general.
- **Rules (CONFIRMED)** — Client-facing delivery note with line items. Table has both
  `provider_id` and `client_id`, but the model exposes only `client()`; `provider_id` is unused
  in the model (Section 17).

### 5.12 Device delivery
- **Models/tables** — `Utilities/Delivery` (`deliveries`), `Utilities/Warranty` (`warranties`).
- **Controller** — `DashboardController` (`ticketLivrable`, `confirmLivrable`,
  `confirmLivrableAdmin`).
- **Rules (CONFIRMED)** — Confirming delivery creates a `Delivery` row, sets ticket `LIVRE`, writes
  a status row, and — if the ticket is reparable — opens a **3-month warranty** (`start_at now`,
  `end_at now+3 months`). `confirmLivrableAdmin` sets `livrable = true` (admin releases a ticket to
  the delivery list).
- **Permissions** — `ticket.delivery.browse`, `ticket.delivery.browse_all`,
  `ticket.delivery.confirm`, `ticket.delivery.admin_confirm`.

### 5.13 Warranties (garanties)
- **Model / table** — `Utilities/Warranty` / `warranties`.
- **Controller** — `Administration/Warranty/WarrantyController` (list + export; `create`/`store`
  are **empty stubs**).
- **Fields** — ticket_id, start_at, end_at, description, active, notify_admin, notify_client.
- **Rules (CONFIRMED)** — Warranties are created **only** by the delivery confirmation above. The
  warranty list is `Warranty::scopeListing` (search by ticket code). Create/store routes exist but
  the methods are empty (BACKLOG BL-40 "which nothing opens yet").

### 5.14 Reports
- **Purpose** — Two distinct things share the word "report":
  1. **Ticket reports** (`Utilities/Report`, `reports` table): diagnostic and repair narrative
     reports per ticket; editable by `report.edit`; exported to PDF.
  2. **Client/business report** (`Administration/Report/ReportController`): analytics page with
     monthly invoice and payment charts and a client ranking.
- **PDF** — `Support/TicketReportPdf` renders a full ticket report (identification, device,
  diagnostic, repair, delivery, history, photos) under the invoicing company letterhead.

### 5.15 Administration
- **Users** — `Administration/Admin/AdminController` (list, create, edit, permissions page,
  delete stub), `Administration/Profil/ProfilController` (own profile, general settings, company
  logo).
- **Companies** — `Commercial/Company/CompanyController` (list, edit, delete stub) — the
  "company" is the issuing business identity + document numbering prefixes.
- **Backup** — `Administration/Backup/BackupController` + spatie/laravel-backup; gated by
  `backup.browse/create/delete/download`.
- **Imports** — `Administration/Import/CSVImportController` (SuperAdmin; dispatches queued
  `CSVImporterJob`s, but the target `sales` table does not exist — broken, BACKLOG BL-59).
- **Developer tools** — `Developper/DevController` (cache/migrate/seed via HTTP, SuperAdmin).

---

## 6. Database model overview

**CONFIRMED from migrations + models. The production schema may differ; not verified against live
DB.** 69 migration files exist. Key tables:

### Core entities
- `users` (nom, prenom, email, telephone, password, active, super_admin, uuid, softDeletes,
  plus legacy `clear_password`, `public_password`).
- `clients`, `providers`, `companies`, `categories`.
- `tickets` (see 5.2).
- `statuses` (lookup: id 1..13 by seeder order) + `ticket_status` pivot (history).
- `reports`, `comments`, `deliveries`, `warranties`.
- `telephones`, `emails` (both polymorphic: `telephoneable`, `emailable`).

### Financial documents
- `invoices`, `estimates`, `invoice_avoirs`, `bills`, `b_commands`, `b_livraisons`.
- `articles` — **single polymorphic line-item table** (`articleable_id`, `articleable_type`);
  every document's lines live here. Fields: designation, description, quantity, prix_unitaire,
  montant_ht, remise, remise_fix, taux_remise. No FK to a product/catalogue.
- `histories` — polymorphic activity log (`historyable`) used by all commercial documents.

### Pivot / link tables
- `ticket_status` (ticket ↔ status + history row: description, start_at, end_at, ticket_stop, user_id).
- `ticket_estimate` (ticket ↔ estimate), `ticket_invoice` (ticket ↔ invoice) — **the only links
  since 2026-12-01**; the old `estimates.ticket_id` / `invoices.ticket_id` columns were migrated
  into these pivots and dropped (migration `2026_12_01_222505_move_document_ticket_links_to_pivots`).
- `ticket_user` (ticket ↔ assigned users) — created but `Ticket::technicien()` uses the single
  `tickets.user_id`; the pivot appears secondary.

### Ownership
- Company owns invoices/estimates/avoirs/bills/bcommands/blivraisons (all carry `company_id`).
- Client owns tickets and documents (FK).
- Provider owns `b_commands` (required FK) and is optional on `b_livraisons`.

### Status representations (three different mechanisms!)
1. **Ticket** — two integer columns: `etat` (0 non diagnostiqué, 1 réparable, 2 non réparable;
   `Constants\Etat`) and `status` (1..13; `Constants\Status`).
2. **Invoice** — free string `status` (`impayee` / `non-paid` / `paid`) plus booleans `is_paid`, `is_send`.
3. **Estimate** — integer `status` = client response (0/1/2), plus booleans `is_send`, `is_invoiced`.
   Enum `Constants\EstimateStatus` and `Constants\InvoiceStatus` exist for badge display.

### Financial-document relationships
- Estimate → Invoice: `estimates.invoice_id` (belongsTo; set when invoiced).
- Invoice → Credit note: `invoice_avoirs.invoice_id` + `invoices` hasOne `avoir`.
- Invoice → Payment: `bills.billable` (morph; `Invoice::bill()` morphOne).
- Ticket ↔ documents: pivots (`ticket_estimate`, `ticket_invoice`).
- Company → documents: FKs.

### Money types (CONFIRMED)
- `articles.prix_unitaire`, `articles.montant_ht`, and all document price columns were migrated
  from integer/float to **`decimal(12,2)`** by `2026_11_21_201933_change_money_columns_to_decimal`.
- **However** `Article` casts `quantity` to `'integer'` while the column is a `float` — a decimal
  quantity is truncated on hydration (Section 17).

### Soft deletes / UUID (CONFIRMED)
- UUID strategy: models use `Traits\UuidGenerator` + `Traits\GetModelByUuid`; `uuid` column is
  unique on most tables and is the route key.
- SoftDeletes column exists on many tables, but the trait is **commented out** on
  `Ticket`, `Invoice`, `Estimate`, `InvoiceAvoir`, `Article` (so `deleted_at` is written but ignored
  on reads). `Client`, `Company`, `Provider`, `User` keep `SoftDeletes`? — `Client` has the column
  and `delete()` is a no-op; `User` migration has `softDeletes` but the model does not use the trait.
  Treat soft-delete behaviour as inconsistent (Section 17).

### Orphan / integrity risks (CONFIRMED unless noted)
- `clients` has no `company_id` yet `Client::company()` and `Invoice`/`Estimate` filtering by
  company assume it exists. Tenant isolation is therefore by `company_id` on documents, not clients.
- `BLivraison` has `provider_id` + `client_id`, but only `client()` is modelled.
- `Ticket::scopeFiltersCompanies` queries `tickets.company_id`, **which does not exist** on the
  `tickets` table (Section 17) — any code path using that scope filter would error.
- `contacts` table exists with no model/usage.
- Backup tables `removed_document_ticket_links`, `removed_roles`, `removed_role_grants`,
  `removed_roles_permissions` are intentional migration backups, safe to drop only after review.

---

## 7. Main business workflows

**CONFIRMED — End-to-end lifecycle and where it is implemented.** The requested chain
`Client → Ticket → Diagnosis → Estimate → Approval → Repair → Delivery → Invoice → Payment`
exists, but the **order differs**: delivery happens **before** invoicing in the happy path, and an
invoice is created from a "delivered" ticket. Approximate status codes in parentheses.

```
Client created (CLT code)
  └─ Ticket created (status NON_TRAITE=1, etat NON_DIAGNOSTIQUER=0)
       │  (optional) return ticket "-R-n" clones parent links
       ▼
  Diagnosis: technician opens  → auto-assign + EN_COURS_DE_DIAGNOSTIC=2
       │  save report → set etat
       │  send report:
       │     etat=REPARABLE → EN_ATTENTE_DE_DEVIS=7 (close diag report)
       │     etat=NON_REPARABLE → RETOUR_NON_REPARABLE=4
       ▼
  Estimate (devis) created with lines + tickets attached
       └─ all attached tickets → EN_ATTENTE_DE_BON_DE_COMMAND=8
       ▼
  Client answer (DiagnostiqueController::sendConfirm, requires diagnostic.confirm)
       │  accepted → A_REPARER=10, estimates.status=ACCEPTE
       │  refused  → RETOUR_DEVIS_NON_CONFIRME=5, estimates.status=NON_ACCEPTE
       ▼
  Repair: open (assigned tech) → EN_COURS_DE_REPARATION=3
       │  save with "done" → PRET_A_ETRE_LIVRE=11, can_invoiced=true, finished_at
       ▼
  Delivery (Reception): confirmLivrable
       │  → Delivery row + status LIVRE=13 + WARRANTY (3 months if reparable)
       │  (Admin may first set livrable=true via confirmLivrableAdmin)
       ▼
  Invoice: created from delivered ticket(s) (awaitingInvoice scope)
       │  status 'non-paid'; attached via ticket_invoice
       ▼
  Payment (bill): created on the invoice → invoice status 'paid'; bill is REGL-xxxxx
       │  delete bill → invoice back to 'non-paid'
       ▼
  (Optional) Credit note (avoir) against an invoice
```

**CONFIRMED differences vs. the task's assumed chain**
- **Delivery precedes invoicing** (warranty starts at delivery; invoicing is from delivered tickets).
- **Estimate approval is a ticket-level action** (`sendConfirm`) that also flips the estimate
  status; there is no separate estimate-accept button on the estimate page.
- **Invoice is not auto-created from the estimate**: `createInvoice` only pre-fills the form;
  the user saves it.
- **No payment status on `invoice_avoirs`** beyond the string `status`.

**CONFIRMED — Work-queue boards** (`Support/DiagnosticBoard`, `DeliveryBoard`, `TicketBoard`):
tickets are grouped into "steps" (one status each) with counts; the selected step is chosen by
`?etape=` else the first non-empty step.

**CONFIRMED — Naming/annoyances:** several French method names are misspelled
(`caluculateTva`, `caluculateRemise`, `canRepear`, `generateRepport`, `repear_url`). Keep them;
they are public surface used by views/routes/tests.

---

## 8. Model relationships (condensed map)

```
Client 1─* Ticket
Client 1─* Invoice, InvoiceAvoir, BLivraison
Client 1─* (through Invoice) Bill
Client 1─1 Category (belongsTo, withDefault)
Client n─1 Company (declared but no clients.company_id column)

Ticket n─1 Client
Ticket n─1 User (technicien, tickets.user_id)
Ticket *─* User (ticket_user)
Ticket *─* Status (ticket_status, with history pivot)
Ticket *─* Estimate (ticket_estimate)
Ticket *─* Invoice (ticket_invoice)
Ticket 1─* Report (diagnostique | reparation)
Ticket 1─1 Delivery
Ticket 1─1 Warranty

Company 1─* Invoice | Estimate | InvoiceAvoir | BCommand | BLivraison | Bill
Provider 1─* BCommand (and Provider 1─* BLivraison declared by provider_id but unused)

Invoice n─1 Client, n─1 Company
Invoice *─* Ticket
Invoice 1─1 Estimate (estimate.invoice_id)
Invoice 1─1 InvoiceAvoir (avoir)
Invoice 1─1 Bill (morphOne billable)
Invoice 1─* Article (morphMany articleable)
Invoice 1─* History (morphMany historyable)

Estimate n─1 Client,Company ; 1─1 Invoice ; *─* Ticket ; 1─* Article ; 1─* History
InvoiceAvoir n─1 Invoice,Client,Company ; 1─1 Bill ; 1─* Article
BCommand n─1 Provider,Company ; 1─* Article ; 1─* History
BLivraison n─1 Client,Company ; 1─* Article ; 1─* History
Bill n─1 Company ; morphTo billable (Invoice/InvoiceAvoir)
Article morphTo articleable (any document)
Telephone / Email morphTo (Client, Provider, ...)
History morphTo historyable (documents)
```

---

## 9. Authentication and authorization

**CONFIRMED — Authentication**
- Session guard `web` (config/auth.php) with Eloquent `users` provider. Only `web` guard exists.
- `AuthController` (login form/post with `throttle:login` = 4/min, logout). Password reset via
  `ForgotPasswordController` / `ResetPasswordController` under `/app/password`.
- `User` uses `HasApiTokens` (Sanctum) and `HasRoles` (Spatie). `User::$guard_name = 'admin'`
  even though the auth guard is `web` — Spatie reads the model's guard name; permissions/roles must
  be created with guard `admin` (BACKLOG BL-29, open).
- Active flag `users.active` gates access (login/active checks in `AuthController`).

**CONFIRMED — Authorization model**
- **Permissions-only** since 2026-12-01 (migrations `apply_role_permission_presets`,
  `move_role_permissions_to_users`, `remove_permission_management_permissions`): every role except
  `SuperAdmin` was removed; their permissions were moved to users as direct grants. Roles remain as
  "presets" only conceptually.
- `AppServiceProvider::boot` registers `Gate::before(fn ($user) => $user->hasRole('SuperAdmin') ? true : null)`
  — a SuperAdmin passes every `can()` / `@can` / policy. **Caution:** `checkPermissionTo()` is used
  deliberately wherever "technician work" must exclude a SuperAdmin (documented in `User`).
- **Enforcement happens in three places:**
  1. Route middleware `->can('x.y')` (financial/browse routes).
  2. Controller `$this->authorize(...)` with Policies (64 calls).
  3. Permission checks inside views (`@can(...)`) and the `AdminNavigation` menu builder.
- **Policies (9):** Ticket, Client, Provider, Invoice, Estimate, InvoiceAvoir, Bill, BCommand,
  BLivraison. They are auto-discovered by Laravel's default guesser. **Note (CONFIRMED by reading
  `Gate::guessPolicyName`):** for a model in a sub-namespace such as `App\Models\Finance\Invoice`,
  the guesser builds several candidate names (`App\Policies\InvoicePolicy`,
  `App\Policies\Finance\InvoicePolicy`, `App\Models\Finance\Policies\InvoicePolicy`, …) and resolves
  the first existing one in reverse order. Since `App\Policies\InvoicePolicy` exists, it is the one
  used for `App\Models\Finance\Invoice` (and similarly for the other `Finance\*` models). So the
  `App\Policies\*` classes are the active policies.
- **Permission vocabulary** is grouped by module in `Support/PermissionGroups` for the per-user
  permissions page (`admin.permissions.manage`).

**INFERENCE / risk** — Some model-level routes rely on controller `authorize()` rather than route
middleware (e.g. `invoices.single`, `tickets.attachements`, `deleteMedia`, `warranty.*`). Where the
authorize call is missing or commented (e.g. `TicketController::attachements` has
`// $this->authorize('update', $ticket);`), any authenticated user with route access can act.
See Section 17.

---

## 10. Frontend architecture and Tailwind CSS integration

**CONFIRMED — Tailwind is v4, CSS-first.**
- Version **4.3.5** (`package.json`); unified with the Vite plugin `@tailwindcss/vite`.
- **No `tailwind.config.js`.** Configuration is CSS-first via `@theme` tokens in
  `ui-kit/theme/theme.css`, imported by the single entry `resources/css/ui-kit.css`.
- CSS entry point: **`resources/css/ui-kit.css`**:
  ```css
  @import "tailwindcss" source(none);
  @import "../../ui-kit/theme/theme.css";
  @source "../views";
  @source "../js";
  @source not "../views/theme/Emails";
  @source not "../views/theme/pdf";
  @source not "../views/theme/invoices_template";
  /* …PDF/estimate/bons templates excluded from the utility scan… */
  ```
- `@source(none)` disables auto-detection; content sources are declared explicitly. PDF, e-mail and
  legacy export views keep their own inline CSS and are excluded from Tailwind scanning.
- Vite `vite.config.mjs` inputs: `resources/css/ui-kit.css` and `resources/js/app.js`; the Tailwind
  plugin is applied. `resources/views` is watched for class changes during dev.
- JS: `resources/js/app.js` imports Alpine, registers the kit (`ui-kit/laravel/js/index.js` →
  `adminNavGroups`, `adminSelect2`), and starts Alpine. Theme (light/dark) is applied by
  `layouts/partials/theme-head.blade.php` before first paint (no flash), not by `app.js`.

**CONFIRMED — Design tokens / design system**
- Semantic tokens (`--color-canvas`, `surface`, `line`, `fg`, `status-*`, `chart-1..6`, sidebar
  colours) live in `ui-kit/theme/theme.css`; brand tokens (colours, font) in
  `ui-kit/brand/brand.css` generated from `brand.json`.
- Rules (from `ui-kit/REFERENCE.md`): use tokens only; **forbid** Tailwind palette colours
  (`slate`, `gray`, `blue`…, `white`, `black`), arbitrary values (`[13px]`, `[#…]`), hex/rgb/hsl,
  and `font-bold`/`extrabold`/`black`. `tools/check-tokens.mjs` enforces this on the kit.
- Dark mode via `<html data-theme="dark">`; `dark:` is allowed only when tokens cannot express a
  case (rare), never for colours.

**CONFIRMED — Blade component library** (`resources/views/components/admin/*`, anonymous, used as
`<x-admin.*>`). Usage counts across views:
`button` (254), `form-input` (112), `detail-item` (89), `page-header` (59), `icon` (54),
`form-select` (53), `amount` (52), `icon-button` (46), `date` (43), `date-picker` (41),
`empty-state` (35), `textarea` (34), `stats-card` (34), `table` (28), `alert` (26),
`detail-section` (22), `delete-action` (16), `status-badge` (11), `detail-page` (10), `modal` (9),
`file-upload` (7), `badge` (6), `stats-grid` (5), `segmented-radio` (4), `guest-heading` (4),
`form` (4), `theme-toggle` (2), `setting-field` (2), `nav-link` (1).
- Status badges are driven by enums implementing `App\Support\UiKit\HasStatusBadge`
  (`InvoiceStatus`, `EstimateStatus`), rendering `x-admin.status-badge`.

**CONFIRMED — Layouts:** `layouts.admin` (59 views), `layouts.guest` (3 views),
`layouts.platform` present. `AdminNavigation` produces the sidebar groups + phone bottom bar and is
attached by `AdminLayoutComposer`.

**CONFIRMED — Legacy CSS frameworks still present in views (migration in progress):**
- 46 view files still contain Bootstrap-style classes (`col-md-`, `btn btn-`, etc.), including
  `Ticket/index`, `Ticket/__single_v2`, `Ticket/__diagnostic`, several Commercial list/edit pages.
- `public/assets/libs` still ships **ApexCharts** and **TinyMCE** static assets.
- "Skote" references remain in a few views (`Home`, `Profile`, `Excel`), a leftover of the old
  ThemeForest demo.

**CONFIRMED — `resources/css` and `resources/js` are near-minimal.** The old per-page CSS/SCSS is
gone; everything routes through `ui-kit.css` + tokens. PDF/e-mail templates are intentionally
isolated with inline CSS.

---

## 11. Theme integration and reusable UI conventions

**CONFIRMED — The ThemeForest theme is NOT integrated; the `admin-panel-theme/` folder does not
exist.** BACKLOG BL-30: the Skote demo pack was deleted 2026-12-01. What exists instead is a
purpose-built, portable **UI kit** (`ui-kit/`) exported from the app, with:

- `ui-kit/REFERENCE.md` — the authoritative design/usage rules for agents (read before any UI work;
  AGENTS.md mandates this).
- `ui-kit/static/index.html` — a browsable gallery of every component and pattern (no build).
- `ui-kit/laravel/` — Blade components, layouts, `js/` Alpine modules, `support/` (`Format`,
  `BadgeVariant`, `HasStatusBadge`), and `INSTALL.md`.
- `ui-kit/theme/theme.css` + `ui-kit/brand/` — tokens and brand.

**CONFIRMED — The kit is fully integrated for migrated screens:** copies of the components live in
`resources/views/components/admin`, layouts in `resources/views/layouts`, support classes in
`app/Support/UiKit`. New screens must use `<x-admin.*>`, token utilities and the two layouts.

**CONFIRMED — Page patterns to follow (from REFERENCE + existing migrated pages such as
`Commercial/Invoice/index`):**
- Layout: `@extends('layouts.admin')` → `@section('title')` → `@section('content')`.
- Header: `<x-admin.page-header :title=... description=...>` with `x-slot:actions`.
- Lists: a GET filter form posting the same `appFilter[...]` query parameters used by the
  controllers' Spatie `QueryBuilder` filters; `x-admin.table`; `x-admin.empty-state`;
  `x-admin.status-badge`; row actions via `x-admin.button` / `x-admin.delete-action`.
- Forms: `x-admin.form-input`, `x-admin.form-select`, `x-admin.form-select2`,
  `x-admin.date-picker`, `x-admin.textarea`, `x-admin.file-upload`,
  `x-admin.form.field` for error display.
- Detail pages: `x-admin.detail-page` + `x-admin.detail-section` + `x-admin.detail-item` +
  `x-admin.amount` / `x-admin.date`.
- Flash messages: `x-messages` (via layout) and `x-admin.alert`.
- Modals: native `<dialog>` + `x-admin.modal`, Alpine for state (no per-row Bootstrap modals).

**CONFIRMED — `Format` helper defaults:** currency `DH` (set in `AppServiceProvider`), French
locale, `d/m/Y` dates; `AmountInWords` uses `NumberFormatter('fr')`.

**CONFIRMED — JavaScript conventions:** Alpine only; no jQuery (TinyMCE/ApexCharts remain as static
libraries for specific pages). Charting for reports is ApexCharts via `<x-charts.monthly>`
(`Support/MonthlyTotals`).

---

## 12. PDF / reporting architecture

**CONFIRMED — one PDF facade, two rendering styles.**

- `App\Support\Facades\Pdf` → `App\Support\PdfGenerator` (mPDF, A4, temp dir `storage/app/mpdf`).
  `loadView(view, data)` returns `PdfDocument` with `output()` (string) and `stream(filename)`
  (inline response). Special margins when the view is the ticket report.
- **Public document PDFs** — `Web/PDFPublicController` renders financial document templates
  (`theme.invoices_template.template1`, `theme.invoices_template.avoirs`,
  `theme.estimates_template.template1`, `theme.bons_template.*`) served at `/views/...` with
  `?has_header=1|0`. These templates are **excluded from Tailwind** and use inline CSS.
- **Internal PDF** — `Administration/Invoice/PDFBuilderController` builds invoice / avoir PDFs for
  authenticated users; `Support/TicketReportPdf` builds the full ticket report with logo, photos
  (data URIs from the `normal` 800px conversion) and letterhead.
- **Mail attachments** — `Mail/Commercial/*` mailables build the same PDF view and attach it to the
  message (`SendInvoiceMail`, `SendEstimateMail`, `SendBCMail`, `SendInvoiceAvoirMail`).
- **Excel/PDF exports** — `app/Exports/*` (Clients, Providers, Warranties) support `.xlsx` and `.pdf`
  through maatwebsite/excel, passing `Excel::MPDF` explicitly (the config default `Excel::DOMPDF`
  is wrong — dompdf is not installed; BACKLOG BL-58).

**CONFIRMED — Reporting pages:** `Administration/Report/ReportController` (client ranking + monthly
invoice/payment charts), `Rapport/RapportController` (ticket reports list, edition, PDF),
`Administration/Client/ClientController::show` (per-client monthly chart).

**Risk (CONFIRMED)** — Public PDF routes are reachable at `/views/...` and only require a `uuid`
route param (no auth), with `has_header` validation. UUIDs are unguessable but there is no signed-URL
or token gate (Section 17).

---

## 13. External integrations

| Integration | Status | Evidence | Label |
|---|---|---|---|
| SMTP mail | Configured (dev: smtp) | `.env`, `config/mail.php` | CONFIRMED |
| Google Drive backup | Supported, selected by `BACKUP_PROVIDER` | `GoogleDriveServiceProvider`, `config/backup-provider.php` (default `google`) | CONFIRMED |
| Dropbox backup | Supported | `DropboxServiceProvider`, `spatie/flysystem-dropbox` | CONFIRMED |
| Sanctum API | `/api/user`, `/api/clients` (auth) | `routes/api.php` | CONFIRMED |
| Phone validation | propaganistas/laravel-phone | `composer.json` | CONFIRMED |
| ApexCharts / TinyMCE | Static libs in `public/assets/libs` | filesystem | CONFIRMED |
| Payments provider | None | no gateway code | CONFIRMED |
| E-invoicing / tax authority | None | none | CONFIRMED |
| Backup destination secrets | In `.env` (not inspected) | `config/backup-provider.php` | CONFIRMED (existence only) |

**UNKNOWN** — Whether production actually uses Google Drive or Dropbox backups, and the SMTP relay.

---

## 14. Queue and background processing

**CONFIRMED**
- `QUEUE_CONNECTION=sync` in dev — jobs run inline. `jobs`, `job_batches`, `failed_jobs` tables exist.
- `App\Jobs\Backup\CreateBackupJob` — wraps spatie/laravel-backup factory; can back up DB only,
  files only or both.
- `App\Jobs\Importer\CSV\CSVImporterJob` — batchable; writes rows to `Utilities\Sale`. **No `sales`
  table exists** (no migration, model `Sale` is `$guarded = []` only), so the CSV importer always
  fails in practice (BACKLOG BL-59, open).
- `App\Console\Commands\ClearJobsTables` — `jobs:clear` truncates job tables.
- **No scheduled tasks** are registered in `routes/console.php` (no `Schedule::` calls). The backup
  and cleanup are triggered from the UI (`BackupController`) or manually. **CONFIRMED** there is no
  cron schedule in code; any production scheduler would be external/UNKNOWN.

---

## 15. Testing architecture and current test status

**CONFIRMED — framework & structure**
- Pest 5 over PHPUnit; `tests/Pest.php` maps `tests/Feature` to `Tests\TestCase`.
- `tests/TestCase.php` **refuses to boot on any database whose name does not end with `_testing`**
  (protects production). `phpunit.xml` pins `DB_CONNECTION=mysql`, `DB_DATABASE=maintenanceapp_testing`,
  `CACHE_STORE=array`, `QUEUE_CONNECTION=sync`, `SESSION_DRIVER=array`, `MAIL_MAILER=array`.
- 33 Feature test files, 3 Unit test files. Helpers in `tests/Pest.php`: `useFakeViteServer`,
  `insertTicket`, `insertTicketStatuses`, `userWithPermissions`, `technicianPermissions`,
  `receptionPermissions`. Tests insert tickets with `DB::table()` because `TicketFactory`
  downloads a remote image.
- Feature tests cover page rendering, permissions (`PermissionBasedAccessTest`), route actions
  (`RouteActionsTest` ensures every route reaches a real method), dashboard charts, UI kit
  components, dark mode, and the role-removal migration.

**CONFIRMED — current status (run during discovery)**
- `php artisan test` → **269 passed, 10 failed**, in ~111 s.
- Failing files/tests: `ClientPagesTest` (1), `DiagnosticPagesTest` (1), `TicketPagesTest` (8).
- **Root cause of all 10 failures:** `SQLSTATE[42S02] Table 'maintenanceapp_testing.media' doesn't
  exist` — the spatie media library table is missing from the local testing database. This is a
  **local test-environment setup gap, not an application logic bug.** The application expects the
  `media` table (it exists in any migrated DB). RECOMMENDATION: run `php artisan migrate` against
  the `maintenanceapp_testing` database (or fix test bootstrap) so the media table exists; this is
  a setup action, not a code change.
- Individual test file `tests/Feature/ExampleTest.php` passes on its own.

**RECOMMENDATION** — Add a guard/migration check that the testing DB has all migrations, and set up
the missing `media` table in the test DB, so the suite is green before any future feature work.

---

## 16. Existing technical debt

**CONFIRMED unless labelled otherwise**
- **Bootstrap → Tailwind migration half-done:** 46 views still contain Bootstrap classes; a few
  "Skote" references remain. `MIGRATION_AUDIT.md` and `BACKLOG.md` track the batches.
- **Commented-out code everywhere** (old implementations, `// dd(...)` debug calls, commented
  relationships, `SoftDeletes` traits). `dd()`/debug comments left in controllers (e.g.
  `EstimateController::store`, `InvoiceAvoirController::store`).
- **Commented-out deletes:** `ClientController::delete`, `CompanyController::destroy`,
  `AdminController::delete` show success but do not delete (BACKLOG BL-65 open for users).
- **Empty warranty CRUD:** `WarrantyController::create/store` are empty method bodies.
- **Broken CSV import:** importer writes to a non-existent `sales` table (BL-59).
- **Wrong Excel PDF driver:** config default is DOMPDF (not installed); callers pass MPDF explicitly
  (BL-58).
- **Mixed status vocabularies** (string `impayee`/`non-paid`/`paid` vs integer statuses).
- **Dead/inconsistent relations:** `Client::company()` without `clients.company_id`;
  `BLivraison::provider_id` unused; `Ticket::scopeFiltersCompanies` references a non-existent
  `tickets.company_id`; `Ticket::getAllPhotosAttribute` calls `Voyager::image` (Voyager not
  installed) — latent 500 if ever used.
- **Legacy helper traits** (`CalculatorHelpers`, `InvoiceHelpers`, `BackHelpers`, `FrontHelpers`)
  and repository cache logic that is switched off (`use-cache => false`), so the abstraction adds
  indirection without benefit.
- **Factory stubs:** most `database/factories/Finance/*` and `Utilities/*` are empty; `TicketFactory`
  downloads from `source.unsplash.com` (offline-hostile).
- **Duplicated totals logic** across Estimate/Invoice/CreditNote/BC/BL controllers (gross vs
  discounted, TVA 20%). `UpdateDocumentArticle` consolidates only the single-line update path.
- **Date-format fragility:** filters accept `d-m-Y` in some places and `Y-m-d` in others; the
  invoice list converts between them in the view (Alpine).
- **French misspellings in public API** (`caluculateTva`, `canRepear`, `generateRepport`,
  `repear_url`) — do not rename.

---

## 17. Security and data integrity findings

Severity / Confidence are my assessment; file:line citations are from the current tree.

| # | Finding | Severity | Confidence | Evidence | Business impact | Recommendation |
|---|---|---|---|---|---|---|
| S1 | **Cleartext passwords stored** in `users.public_password` (and legacy `clear_password`); shown to SuperAdmins. | High | CONFIRMED | `AdminController::store/update` write `public_password = plaintext`; `ProfilController::update`; migration `add_public_password`; BACKLOG BL-61 "Won't fix (client requirement)". | Account compromise if DB or user list leaks. | Do not change without owner decision; at minimum restrict who can read it and log access. |
| S2 | **Public PDF document routes lack auth/signature.** | Medium | CONFIRMED | `routes/web.php` `/views/{invoices,invoices-avoir,estimates,bons,...}/{uuid}`; `PDFPublicController` only validates `has_header`. | Anyone with a document UUID can download a customer invoice/estimate. UUIDs are hard to guess but not secret enough for financial docs. | Add signed URLs or an access token; rate-limit; consider `auth`. |
| S3 | **`/dev` destructive HTTP endpoints.** | High (if reachable in prod) | CONFIRMED | `routes/developper/routes.php` gate `role:SuperAdmin`: `/dev/migrate`, `/dev/seed`, `/dev/clear-tables`, `/dev/cache`, `/dev/composer-update` (runs `shell_exec`). | A compromised SuperAdmin (or CSRF/GI) can run migrations/seeds/shell. | Ensure the group is environment-gated (local only) and remove `composer-update`/`shell_exec`; require re-auth. |
| S4 | **CSRF / mass-assignment on some endpoints** and missing `authorize()` on a few model routes. | Medium | CONFIRMED | `TicketController::attachements` has `// $this->authorize(...)`; `deleteMedia`, `tickets.settings` (`ticketSettings`) have no explicit permission; `WarrantyController` create/store empty but routable. | Authenticated-but-unauthorized users may modify tickets/media/settings. | Add route `->can(...)` or policy checks; verify each mutating route. |
| S5 | **Missing indexes on hot columns** (`tickets.client_id`, `tickets.user_id`, `tickets.status`, `tickets.etat`). | Medium | CONFIRMED | `create_tickets_table` comments out `->index()`; filters/sorts hit these columns on large tables. | Slow lists/boards under load. | Add composite indexes `(status,etat)`, `(client_id)`, `(user_id)`. |
| S6 | **Document numbering race condition.** | Medium | CONFIRMED (code) / INFERENCE (impact) | `Invoice/Estimate/BCommand/BLivraison/Ticket::boot()` compute `max(code)+1` at `creating`. | Two concurrent saves can produce duplicate `full_number` (unique constraint → 500) or gaps. | Move numbering to a locked sequence (DB transaction + `lockForUpdate` or a counters table). |
| S7 | **Additive totals on edit.** | Medium | CONFIRMED | `EstimateController::update` line 261, `InvoiceController::update` line 227: `price_ht = price_ht + newLinesTotal`. | Re-saving an edit with lines can inflate document totals; inconsistent with line-item delete which subtracts. | Make totals a function of the document's line items (recompute from `articles`). |
| S8 | **Decimal quantity truncated to integer.** | Medium | CONFIRMED | `Article` casts `quantity => 'integer'` while column is `float`; invoice/estimate form requests validate `quantity => integer`. | Fractional quantities (e.g. meters) silently truncated. | Decide unit policy; if fractional allowed, remove the integer cast and validation. Needed for a future stock module. |
| S9 | **Inconsistent soft deletes.** | Medium | CONFIRMED | `deleted_at` columns exist but `SoftDeletes` trait commented on Ticket/Invoice/Estimate/InvoiceAvoir/Article; delete flows detach/force-delete manually. | "Deleted" rows persist unexpectedly or history is lost; orphan history. | Standardise: either enable soft deletes everywhere or remove the columns; review each delete flow. |
| S10 | **Orphan relation `clients.company_id`.** | Medium | CONFIRMED | `Client::company()` + company filtering, but no `clients.company_id`. | Company scoping of clients is unreliable; multi-company correctness depends on documents only. | Add `clients.company_id` (with backfill) or remove the relation/filters. |
| S11 | **Dead scope `Ticket::scopeFiltersCompanies`** on missing column. | Low | CONFIRMED | `Ticket::scopeFiltersCompanies` → `where('company_id', ...)` on `tickets`. | Any use throws SQL error. | Remove or add the column; do not rely on it in new code. |
| S12 | **`Voyager::image` call in legacy accessor.** | Low | CONFIRMED | `Ticket::getAllPhotosAttribute` references `Voyager`. | 500 if invoked. | Remove the accessor (unused) in a considered cleanup. |
| S13 | **N+1 / heavy dashboard queries.** | Low–Medium | INFERENCE | `DashboardController` loads collections and filters in PHP (`$allInvoices = $invoices->get()` then `->filter()`), `AdminNavigation` runs several `Ticket::query()->...count()` per request (cached to once where possible). | Dashboard slow on large data. | Push aggregates into SQL; cache counts. |
| S14 | **Public route `/` redirect and `Route::redirect`** are fine; but `example.com` locale defaults French, fallback English — partial translations (`resources/lang/en` lacks many keys). | Low | CONFIRMED | `resources/lang/en` has only auth/navbar/pagination/passwords/validation. | English UI partially untranslated. | Acceptable if French-only; document it. |
| S15 | **Backup provider default `google`** may throw if credentials missing (`BackupServiceProvider` throws on unknown, registers Google). | Low | INFERENCE | `config/backup-provider.php`, `BackupServiceProvider::register`. | Boot failure if provider misconfigured. | Make provider optional and degrade gracefully. |
| D1 | **Production schema vs migrations.** | Unknown | UNKNOWN | Migrations exist, but production schema not inspected (constraint respected). | Migration drift risk. | Compare `php artisan migrate:status` + schema dumps on a copy before any schema work. |
| D2 | **Legacy/backup tables** (`removed_*`, `contacts`, `sales` model) present but unused. | Low | CONFIRMED | tables/models exist. | Clutter; confusion. | Audit before dropping (they hold migration backups). |

**Data-integrity assumptions to preserve (CONFIRMED):** foreign keys exist for tickets/documents;
`full_number` is unique; money is `decimal(12,2)`; ticket code numbering is business-critical and
must not be reformatted. Any change must keep historical `full_number`/`code` values intact
(backward compatibility is mandatory).

---

## 18. Extension conventions for future modules

**CONFIRMED conventions to follow when adding functionality** (derived from existing code):

1. **Models** — place under `app/Models/<Domain>`; use `Traits\UuidGenerator` + `Traits\GetModelByUuid`
   (unique `uuid`, route key by uuid). Add `searchColumns()` + `HasSearch` for lists. Put query
   scopes as `scopeX` methods. Document numbering goes in `boot()::creating` only if it follows the
   existing company-prefix scheme.
2. **Controllers** — place under `app/Http/Controllers/<Area>/<Domain>`; thin, with `authorize()`
   and `FormRequest` validation; list pages use Spatie `QueryBuilder::for` + `allowedFilters` with
   `AllowedFilter::scope('GetX', 'filters_x')`; support `?q=` through `ListSearch::term()` and
   `$model->search($term)`.
3. **Business services** — put multi-step logic in `app/Services` or `app/Actions` (follow the
   `SendDocumentByMail` / `UpdateDocumentArticle` pattern: `__invoke`, DB transaction, history row).
4. **Authorization** — permissions only (Spatie), guard `admin`; add `x.browse/read/create/edit/delete`
   to `PermissionSeeder`/preset migrations and to `PermissionGroups::LABELS`; enforce with route
   `->can(...)` (preferred) or a Policy under `app/Policies`. Remember SuperAdmin bypass via
   `Gate::before`.
5. **Validation** — `app/Http/Requests/<Area>/<Domain>`, French labels; date formats accepted by the
   list filters are `d-m-Y` (tickets/docs) or `Y-m-d` (create forms) — keep the existing contract.
6. **Translations** — `resources/lang/fr` for UI strings; status labels in `resources/lang/fr/status.php`;
   add `__('...')` keys rather than hardcoding (though many strings are currently hardcoded French).
7. **UI** — read `ui-kit/REFERENCE.md` first; use `layouts.admin`, `x-admin.*`, token utilities only;
   list = filter form + `x-admin.table` + `x-admin.empty-state` + `x-admin.status-badge`; forms =
   `x-admin.form-*`; detail = `x-admin.detail-page/section/item`. Status enums implement
   `HasStatusBadge`.
8. **Files/attachments** — spatie medialibrary on models implementing `HasMedia`; collections named
   like `tickets-images`, `clients-logo`; conversions `nonQueued()` for shared hosts; public disk
   with `public/storage` symlink.
9. **PDF** — use `\PDF::loadView(...)` (facade → `PdfGenerator`/mPDF); keep PDF templates in
   `resources/views/theme/*_template` or `theme/pdf` with inline CSS (excluded from Tailwind).
10. **Tests** — Pest Feature tests using `userWithPermissions()`, `insertTicket()`,
    `insertTicketStatuses()`, `useFakeViteServer()`; never run on a non-`_testing` DB; use factories
    where they are real (not the empty stubs).
11. **Frontend build** — no `tailwind.config.js`; add classes in views (Tailwind scans
    `resources/views` and `resources/js`). Rebuild with `npm run build` / `npm run dev`.

---

## 19. Important files to inspect before implementing new features

**CONFIRMED — read these first:**

- **Business rules / state machine:** `app/Constants/Etat.php`, `app/Constants/Status.php`,
  `app/Constants/Response.php`, `app/Constants/InvoiceStatus.php`, `app/Constants/EstimateStatus.php`,
  `app/Http/Controllers/Administration/Diagnostique/DiagnostiqueController.php`,
  `app/Http/Controllers/Administration/Reparation/ReparationController.php`,
  `app/Http/Controllers/Administration/Admin/DashboardController.php`,
  `app/Models/Scopes/TicketScopes.php`, `app/Support/DiagnosticBoard.php`, `DeliveryBoard.php`,
  `TicketBoard.php`.
- **Documents & money:** `app/Http/Controllers/Commercial/{Estimate,Invoice,InvoiceAvoir, Bill, BCommand, BL}/*Controller.php`,
  `app/Actions/Commercial/UpdateDocumentArticle.php`, `app/Services/Commercial/Taxes/TVACalulator.php`,
  `app/Services/Commercial/Remise/RemiseCalculator.php`, `app/Models/Finance/*`.
- **Auth / permissions:** `bootstrap/app.php`, `app/Providers/AppServiceProvider.php`,
  `app/Policies/*`, `app/Support/PermissionGroups.php`, `app/Support/AdminNavigation.php`,
  `database/migrations/2026_11_25_221952_apply_role_permission_presets.php`,
  `database/migrations/2026_12_01_210628_move_role_permissions_to_users.php`.
- **Schema truth:** `database/migrations/*` (especially the 2026_* ones), `app/Models/Finance/Article.php`.
- **Frontend conventions:** `ui-kit/REFERENCE.md`, `ui-kit/laravel/INSTALL.md`,
  `resources/css/ui-kit.css`, `resources/js/app.js`, `resources/views/layouts/admin.blade.php`,
  `resources/views/components/admin/*`, a migrated example
  `resources/views/theme/pages/Commercial/Invoice/index.blade.php`.
- **PDF:** `app/Support/PdfGenerator.php`, `PdfDocument.php`, `TicketReportPdf.php`,
  `app/Http/Controllers/Web/PDFPublicController.php`, `resources/views/theme/pdf/*`.
- **Known issues:** `BACKLOG.md` (BL-xx register), `MIGRATION_AUDIT.md`.

---

## 20. Open business questions

**UNKNOWN — cannot be resolved from the repository; needs the owner:**

1. **Production schema** — does it match the 69 migrations exactly (any manual columns/indexes)?
2. **Company model** — are there truly multiple issuing companies? The invoice list hardcodes
   `company_id = 1`, `DefaultCompanyTrait` hardcodes `1`, yet companies are creatable. What is the
   multi-company policy? Should clients belong to a company?
3. **Client deletion** — deletes are intentionally disabled (commented). Is client deletion ever
   allowed, or should the UI stop claiming success?
4. **Cleartext passwords** — is storing `public_password` a hard client requirement (BACKLOG says
   yes)? What is it used for? Who may see it?
5. **Numbering** — should document codes be strictly sequential and gap-free per company (legal
   requirement?), which affects how a fix must behave? Are existing gaps acceptable?
6. **Delivery vs invoicing order** — confirm the workflow is "deliver then invoice" (as coded), and
   whether an estimate-approved → repair → invoice-without-delivery path is ever used.
7. **TVA** — always 20 %? Any exempt lines or multiple rates (services vs parts)?
8. **Discounts** — percentage-only line discounts; is a fixed-amount discount used?
9. **Warranty policy** — always 3 months? Can staff extend/create warranties manually (the CRUD is
   stubbed)? Should customers be notified (`notify_client`)?
10. **Public document links** — is the current `uuid`-only public PDF access acceptable to the
    business (shareable links to clients), or must it be access-controlled?
11. **Backups** — which provider is actually used in production, and where? Is there an offsite
    retention policy?
12. **Locales** — is English ever needed, or is the product French-only?
13. **CSV import** — is the `sales` importer still wanted (currently broken), or dead?
14. **Search** — should lists use Scout (Elasticsearch/Meilisearch) or stay SQL `LIKE`?
15. **Stock (Section 10)** — see open questions below.

---

## 21. Special focus — preparing for Stock Management

> **Update (2026-12-13):** the Stock Management module described as an *option* in this section has
> since been implemented. See `docs/STOCK_MANAGEMENT.md`. The reconnaissance below is kept as the
> "before" snapshot; `articles` remains a document line and `articles.stock_item_id` is now the
> optional, nullable provenance link. No existing table's behaviour was changed.

**CONFIRMED — there is no stock/inventory functionality today.** Searches for
`stock|inventaire|inventory|warehouse|magasin|seuil|entrepot|quantite_stock|piece|rechange|
consommable` across `app/`, `config/`, `database/`, `routes/`, `resources/views` return **nothing
relevant** (only `articles.quantity`, which is a per-document line quantity). There is **no product
catalogue**, **no stock movement table**, and **no supplier-part linkage**.

### What exists that a stock module could relate to

| Existing concept | Tables / models | Reusable for stock? | Label |
|---|---|---|---|
| Line items on documents | `articles` (polymorphic `articleable`) — designation, quantity, prix_unitaire, montant_ht, remise | Only as a **source of demand**, NOT a catalogue. Lines are free-text designations with no product id. | CONFIRMED |
| Suppliers | `providers` (`Finance/Provider`) | Yes — natural link for purchases/receipts. | CONFIRMED |
| Purchase orders | `b_commands` (+ `articles`) | Yes — could drive stock "in" on receipt. | CONFIRMED |
| Delivery notes to clients | `b_livraisons` (+ `articles`, `client_id`) | Yes — could drive stock "out" (but note: today they are *client* delivery notes, not supplier receipts). | CONFIRMED |
| Ticket device | `tickets.article`, `tickets.article_reference` (free text) | The device under repair; **not** a stock item. | CONFIRMED |
| Ticket repair report | `reports` (type `reparation`) | Free text only; no parts consumed list. | CONFIRMED |
| Invoice/estimate lines | `articles` | Financial lines; **not** evidence of a physical stock item. | CONFIRMED |
| Pricing on lines | `prix_unitaire`, `montant_ht` | A price exists after the fact, but no catalogue price. | CONFIRMED |

### Key conclusions (CONFIRMED / INFERENCE)
- **No current model can represent a stock item.** `Article` is a document-line record, not a product.
  An invoice line is **not** a physical stock item (task warning confirmed by design).
- **Suppliers, purchase orders and delivery notes are the natural anchors** for a stock module, but
  the current BL (bons de livraison) are **outgoing to clients**, so incoming receipts are not
  modelled anywhere. A stock module needs its own "goods receipt" or a supplier-side BL.
- **No quantity-on-hand exists**; `articles.quantity` is per document line only.
- **No import/export for products** exists; only clients/providers/warranties exports and a broken
  CSV `sales` importer.

### Conflicts to anticipate with existing behaviour
- **`articles` is shared by every document** (invoices, estimates, avoirs, BC, BL). Adding a
  `product_id` there is possible without breaking history, but **must be nullable** and must not
  change existing rows (backward compatibility). **CONFIRMED** the table is polymorphic and joined
  to nothing today.
- **Additive totals + decimal/integer quantity bug** (S7, S8) will directly hurt any stock
  quantity logic; fix the quantity type before relying on it for stock.
- **Soft-delete inconsistency** (S9) risks "ghost" stock if stock rows are soft-deleted variably.
- **Company scoping** — decide whether stock is global or per `company_id` (the app currently leans
  on `company_id = 1` hardcoding — question 2).

### Initial architectural option (clearly labelled — NOT a proposal to implement)
> **RECOMMENDATION (option only)** — a new, additive domain, not tied to `articles`:
> - `stock_items` (product master): sku, designation, unit, `is_service` (services are not stock),
>   optional `min_quantity`, `active`, `uuid`, `company_id` (nullable), timestamps.
> - `stock_movements` (append-only ledger): stock_item_id, quantity (signed or typed), type
>   (in/out/adjust), reference (document type + id), occurred_at, user_id, note. On-hand = SUM.
> - Optional `stock_item_prices` or a single current `purchase_price`/`sale_price`.
> - Link `articles.product_id` **nullable** so existing document lines are untouched and a line *may*
>   reference a stock item when the business wants it.
> - Receipts: a supplier-side receipt (new) or an inbound BL; issues: ticket repair consumption or
>   an outbound document. **Do not** infer stock from invoices.
> Label this as a starting point for discussion; it is not validated against business rules.

**Open stock questions (UNKNOWN):** Are parts tracked per device model? Per company/branch? Is a
service item distinct from a physical part? Should a repair line decrement stock automatically?
Who may adjust stock? Is there an existing paper/Excel inventory to migrate?

---

## 22. What remains unknown overall

- The **actual production database schema** and row volumes (not inspected; constraint respected).
- Real **roles/permissions** currently granted (users are permissions-only; the exact direct grants
  live in the DB).
- Whether **Google Drive vs Dropbox** backup is active in production, and the SMTP relay.
- The **production scheduler** (no `Schedule::` in code).
- The **multi-company** operating policy (hardcoded company 1 in several queries).
- Whether the **broken CSV importer** is still a desired feature.

---

*End of report. Discovery complete; no Stock Management or other feature was implemented. Awaiting
next instructions.*
