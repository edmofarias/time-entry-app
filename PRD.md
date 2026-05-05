# PRD — Time Entry App

## Context

`time-entry-app` is a freshly bootstrapped Laravel 13 project with a complete Docker stack (PHP 8.4-FPM, Nginx, MySQL 8.4, Node 22 + Vite). The skeleton has no Vue, no auth scaffolding, and only Laravel's default migrations (`users`, `cache`, `jobs`). The next step is to build the first feature — a time-entry workflow for recording employee hours against projects and tasks per company.

The product problem: operators need to log many time entries quickly across multiple companies, and the system must guarantee that the company → employee → project → task chain is always internally consistent. The new app enforces this with backend validation and a UI optimised for keyboard-only multi-row entry.

This document is the source of truth for v1. Anything not listed under **In scope** is out of scope.

## Decisions locked with the user

| Decision | Choice |
|---|---|
| Frontend integration | Vue 3 SPA served by Vite, talks to Laravel via JSON API. No Sanctum, no Inertia. |
| Authentication (v1) | Out of scope. App is open; any visitor can submit and view. To be revisited post-v1. |
| Hours input/storage | User enters `HH:MM` string. Backend parses → stores as `INT minutes`. UI re-formats `minutes` back to `HH:MM` on display. |

---

## Goals

1. Operators can record one or more time entries per submission, fully via keyboard.
2. Every saved entry is internally consistent: employee, project, and task all belong to the chosen company; the employee is assigned to the chosen project.
3. An employee cannot be recorded against more than one project on a given date.
4. A history view lists all entries with search, sort, filter, and pagination.
5. The full stack runs from `docker compose up`; tests run inside the container.

## Non-goals (v1)

- Authentication / authorisation / multi-tenant scoping per user.
- Editing or deleting time entries (read-only history).
- Reporting, exports, charts, approval workflows.
- Mobile-specific layouts (desktop keyboard workflow is the priority).
- Real-time collaboration / multi-user concurrency handling beyond standard DB transactions.
- Seeding production data; only demo seeders for development.

---

## User stories

- **U1.** As an operator, I open the app and the company filter defaults to **All** so I can immediately see history across every company.
- **U2.** As an operator, I switch to **New Entries**, add several rows with TAB only, and submit. Every row is saved or none of them are.
- **U3.** As an operator, when I pick a company on a row, the employee/project/task dropdowns for that row immediately narrow to valid options.
- **U4.** As an operator, if I try to submit a row where the employee isn't assigned to the chosen project, the row is highlighted and submission is blocked with a clear message.
- **U5.** As an operator, I cannot save a second entry for an employee on the same date against a different project; the system tells me which entry conflicts.
- **U6.** As an operator, in **History** I can search by employee name, sort by date, filter by company/project, and page through results.

---

## Functional requirements

### FR1 — Top-bar company filter

- Persistent control on the page header. Options: `All` (default) plus one entry per company.
- Affects **both** tabs:
  - **New Entries:** when a specific company is selected, every new row is pre-filled with that company and the field is locked. When `All` is selected, company is editable per row.
  - **History:** filters the listing to that company. `All` shows every company.

### FR2 — New Entries tab

- Editable grid. Columns in this exact order: **Company, Date, Employee, Project, Task, Hours**. A trailing remove (`×`) action column is allowed but not in the field tab order.
- "Add row" button and `Enter` on the last field of the last row both append a new row.
- "Submit" sends **all rows in one request** to `POST /api/time-entries`.
- Submission is atomic: if any row fails validation, **no** rows are saved and per-row errors are surfaced inline.
- Cascading dropdowns are populated by API calls (see API spec):
  - Selecting `Company` resets `Employee`, `Project`, `Task` for that row.
  - Selecting `Employee` narrows the `Project` dropdown to projects that employee is assigned to.
  - `Task` list depends on company only (tasks are not project-scoped).
- Each row exposes the validation state of every field (valid / invalid / pending). A row is submittable only when all six fields are filled.

### FR3 — History tab

- Read-only paginated table. Columns: **Company, Date, Employee, Project, Task, Hours** (rendered as `HH:MM`).
- Server-side search, sort, filter, and pagination via query string.
- Search: free-text match against `employees.name`, `projects.name`, `tasks.name`, `companies.name`.
- Filters: company (driven by top-bar filter), date range (from/to), project, employee.
- Sort: any of the six columns, asc/desc. Default sort `date desc, id desc`.
- Pagination: page size selectable from `[15, 50, 100]`, default `15`.

### FR4 — Keyboard-first entry

- TAB order on a New Entries row: `Company → Date → Employee → Project → Task → Hours`.
- After `Hours` of the **last** row, TAB or `Enter` adds a new row and focuses its `Company` field.
- All dropdowns must be combobox-style (typeable + arrow-key + Enter to select). No mouse required.
- `Shift+Tab` walks fields in reverse.
- A visible focus ring is required on every interactive element.
- `Ctrl+Enter` submits the form. `Enter` on the last field only appends a new row.

---

## Data model

MySQL 8.4. All tables include `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`, `created_at`, `updated_at TIMESTAMP NULL`. Foreign keys default to `ON UPDATE CASCADE, ON DELETE RESTRICT` unless noted.

### `companies`
| Column | Type | Notes |
|---|---|---|
| `name` | `VARCHAR(150) NOT NULL` | unique |

### `employees`
| Column | Type | Notes |
|---|---|---|
| `name` | `VARCHAR(150) NOT NULL` | |
| `email` | `VARCHAR(180) NULL` | unique when not null |

### `company_employee` (pivot)
| Column | Type |
|---|---|
| `company_id` | FK → `companies.id` (composite PK) |
| `employee_id` | FK → `employees.id` (composite PK) |

### `projects`
| Column | Type | Notes |
|---|---|---|
| `company_id` | FK → `companies.id` ON DELETE CASCADE | |
| `name` | `VARCHAR(150) NOT NULL` | unique per `(company_id, name)` |

### `tasks`
| Column | Type | Notes |
|---|---|---|
| `company_id` | FK → `companies.id` ON DELETE CASCADE | |
| `name` | `VARCHAR(150) NOT NULL` | unique per `(company_id, name)` |

> Tasks are company-scoped, **not** project-scoped.

### `employee_project` (pivot)
| Column | Type |
|---|---|
| `employee_id` | FK → `employees.id` (composite PK) |
| `project_id` | FK → `projects.id` ON DELETE CASCADE (composite PK) |

### `time_entries`
| Column | Type | Notes |
|---|---|---|
| `company_id` | FK → `companies.id` | |
| `employee_id` | FK → `employees.id` | |
| `project_id` | FK → `projects.id` | |
| `task_id` | FK → `tasks.id` | |
| `entry_date` | `DATE NOT NULL` | |
| `minutes` | `SMALLINT UNSIGNED NOT NULL` | range 1–1440 |

Indexes: `(employee_id, entry_date)`, `(company_id, entry_date)`, `(project_id)`.

> No `UNIQUE (employee_id, entry_date, task_id)` — multiple time blocks for the same task on the same day are allowed. The one-project-per-day rule (BR2) is enforced in the service layer.

---

## Eloquent models & relationships

- `Company` — `hasMany(Project)`, `hasMany(Task)`, `belongsToMany(Employee)`, `hasMany(TimeEntry)`
- `Employee` — `belongsToMany(Company)`, `belongsToMany(Project)`, `hasMany(TimeEntry)`
- `Project` — `belongsTo(Company)`, `belongsToMany(Employee)`, `hasMany(TimeEntry)`
- `Task` — `belongsTo(Company)`, `hasMany(TimeEntry)`
- `TimeEntry` — `belongsTo` Company, Employee, Project, Task. Accessor `formatted_hours` returns `HH:MM`.

---

## Project structure additions

```
app/
├── Http/
│   ├── Controllers/Api/
│   │   ├── CompanyController.php
│   │   ├── EmployeeController.php          # nested under companies
│   │   ├── ProjectController.php           # nested under companies
│   │   ├── TaskController.php              # nested under companies
│   │   └── TimeEntryController.php
│   ├── Requests/
│   │   ├── StoreTimeEntriesRequest.php     # validates batch payload
│   │   └── ListTimeEntriesRequest.php      # validates query string
│   └── Resources/
│       ├── CompanyResource.php
│       ├── EmployeeResource.php
│       ├── ProjectResource.php
│       ├── TaskResource.php
│       └── TimeEntryResource.php
├── Models/
│   ├── Company.php
│   ├── Employee.php
│   ├── Project.php
│   ├── Task.php
│   └── TimeEntry.php
├── Services/
│   ├── HoursParser.php                     # "HH:MM" ⇄ minutes
│   └── TimeEntryService.php                # batch persist + BR2 enforcement

resources/js/
├── app.js                                  # mount Vue SPA
├── App.vue                                 # root: company filter + tabs
├── components/
│   ├── CompanyFilter.vue
│   ├── NewEntriesTab.vue
│   ├── HistoryTab.vue
│   └── Combobox.vue                        # keyboard-accessible combobox
└── composables/
    ├── useApi.js                           # fetch wrapper
    └── useHoursMask.js                     # HH:MM input mask
```

---

## API design (JSON, no auth)

All endpoints under `/api`. Routes registered in `routes/api.php` (already wired via `bootstrap/app.php`).

| Method | Path | Purpose |
|---|---|---|
| `GET` | `/api/companies` | List all companies |
| `GET` | `/api/companies/{company}/employees` | Employees linked to the company |
| `GET` | `/api/companies/{company}/projects` | Projects owned by the company |
| `GET` | `/api/companies/{company}/tasks` | Tasks owned by the company |
| `GET` | `/api/companies/{company}/employees/{employee}/projects` | Intersection: company's projects this employee is assigned to |
| `POST` | `/api/time-entries` | Batch create (atomic). Body: `{ entries: [{ company_id, employee_id, project_id, task_id, entry_date, hours: "HH:MM" }] }` |
| `GET` | `/api/time-entries` | Paginated list. Params: `company_id`, `project_id`, `employee_id`, `date_from`, `date_to`, `q`, `sort`, `per_page`, `page` |

Responses use `App\Http\Resources\*`. Errors return HTTP 422 with dotted keys (`entries.2.project_id`) so the frontend can pin errors to the exact row and field.

---

## Business rules

**BR1 — Relational consistency (per row)**
For every entry submitted:
- `employee` ∈ `company.employees` (via `company_employee` pivot)
- `project.company_id == entry.company_id`
- `task.company_id == entry.company_id`
- `employee` ∈ `project.employees` (via `employee_project` pivot)

Enforced in `StoreTimeEntriesRequest` via Form Request rules and a custom rule. Frontend mirrors these for instant UX feedback but is not authoritative.

**BR2 — One project per employee per date**
For any `(employee_id, entry_date)`, every existing and newly submitted entry must reference the same `project_id`. Enforced inside a DB transaction in `TimeEntryService::storeBatch()`:
1. Validate every row independently (BR1, hours range, FKs).
2. Group submitted rows by `(employee_id, entry_date)`; reject if any group has > 1 distinct `project_id`.
3. For each group, lock existing `time_entries` for that `(employee_id, entry_date)` with `SELECT ... FOR UPDATE`. Reject if any existing entry references a different `project_id`.
4. Insert; rollback on any failure.

**BR3 — Hours range**
`1 ≤ minutes ≤ 1440`. Strings outside `00:01`–`24:00` rejected at parse time by `HoursParser`.

**BR4 — Hours format**
`HH:MM`, `H:MM`, or `HH:M` accepted; whitespace trimmed. Anything else returns a field-level validation error.

---

## UX & accessibility

- **Layout:** full-width header with app name and the company filter; below it a `Tabs` component with **New Entries** and **History**.
- **Styling:** Tailwind CSS 4 (already installed). No third-party component library required for v1.
- **Combobox dropdowns:** typeable + arrow-key selectable + Enter to confirm. ARIA `role="combobox"` with matching `listbox`. No mouse required at any point.
- **Errors:** inline below each invalid field; linked via `aria-describedby`. Submit button is disabled while any async validation is pending.
- **Empty states:** each tab displays a descriptive empty state with a hint.
- **Submit safety:** `Ctrl+Enter` submits the batch. `Enter` on the last field only appends a row to prevent accidental submission while entering data.

---

## Testing strategy

PHPUnit runs inside the container against SQLite in-memory (already configured in `phpunit.xml`).

**Feature tests (all mandatory):**
- `GET /api/companies` returns expected shape
- `GET /api/companies/{company}/employees` returns only employees linked via pivot
- `GET /api/companies/{company}/employees/{employee}/projects` returns the correct intersection
- `POST /api/time-entries` happy path (batch of 3 valid rows) → 201, all persisted
- `POST /api/time-entries` rejects employee not in company → 422 on correct key
- `POST /api/time-entries` rejects project from a different company → 422
- `POST /api/time-entries` rejects employee not assigned to project → 422
- `POST /api/time-entries` rejects two rows with same employee+date but different projects → 422, nothing persisted
- `POST /api/time-entries` rejects a row whose project conflicts with an existing entry on that date → 422
- `POST /api/time-entries` accepts multiple tasks for same employee+date+project → 201
- `GET /api/time-entries` honours `company_id`, `q`, `sort`, `per_page`

**Unit tests:**
- `HoursParser` — happy paths, edge cases (`0:00`, `24:00`, `25:00`, `1:60`, empty string, garbage)
- `TimeEntryService::storeBatch` — group conflict detection logic in isolation

**Frontend tests:** out of scope for v1; manual smoke check acceptable.

---

## Seed data (development only)

`database/seeders/DevSeeder.php` creates: 3 companies, 8 employees (4 belonging to 2 companies), 4–6 projects per company, 3–5 tasks per company, 2–4 employees per project, ~25 random `time_entries` over the last 30 days (all respecting BR1 + BR2).

```bash
docker compose exec app php artisan migrate:fresh --seed
```

---

## Files to create or modify

```
database/migrations/
  *_create_companies_table.php             new
  *_create_employees_table.php             new
  *_create_company_employee_table.php      new
  *_create_projects_table.php              new
  *_create_tasks_table.php                 new
  *_create_employee_project_table.php      new
  *_create_time_entries_table.php          new

app/Models/{Company,Employee,Project,Task,TimeEntry}.php    new
app/Http/Controllers/Api/*Controller.php                    new (5 files)
app/Http/Requests/{Store,List}TimeEntriesRequest.php        new
app/Http/Resources/*Resource.php                            new (5 files)
app/Services/{HoursParser,TimeEntryService}.php             new

routes/api.php                             modify — add resource routes
routes/web.php                             modify — catch-all → SPA shell
resources/views/app.blade.php              new — SPA entry point
resources/js/app.js                        modify — mount Vue
resources/js/App.vue                       new
resources/js/components/*.vue              new (4 components)
resources/js/composables/*.js              new (2 composables)

package.json                               modify — add vue, @vitejs/plugin-vue
vite.config.js                             modify — register Vue plugin

database/factories/*.php                   new (5 factories)
database/seeders/DevSeeder.php             new
database/seeders/DatabaseSeeder.php        modify — call DevSeeder

tests/Feature/Api/TimeEntryStoreTest.php   new
tests/Feature/Api/TimeEntryIndexTest.php   new
tests/Feature/Api/CompanyApiTest.php       new
tests/Unit/HoursParserTest.php             new
tests/Unit/TimeEntryServiceTest.php        new
```

---

## Acceptance checklist

A reviewer takes a clean clone, runs the sequence below, and reaches every checkpoint.

```bash
docker compose up -d --build
docker compose exec app composer install
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate:fresh --seed
docker compose exec app php artisan test
```

- [ ] `php artisan test` passes (≥ 15 feature tests + ≥ 2 unit tests).
- [ ] `http://localhost:8000` loads the SPA; History tab is populated from seed data; company filter shows `All` + 3 companies.
- [ ] On New Entries, a full row can be completed using TAB only; Enter on the last `Hours` field appends a new row.
- [ ] Selecting a company narrows employee/project/task dropdowns. Selecting an employee narrows projects to those the employee is assigned to.
- [ ] Submitting two rows for the same employee+date with different projects shows row-level errors; nothing is persisted.
- [ ] Submitting two rows for the same employee+date+project but different tasks succeeds.
- [ ] History supports text search, column sorting, company/date filters, and 15-per-page pagination.

---

## Open questions / risks

- **Same-task duplicates per day.** Multiple entries for the same `(employee, date, task)` are currently allowed (e.g. two stand-ups logged separately). If business wants to collapse these, add `UNIQUE (employee_id, entry_date, task_id)` — non-breaking if existing data already conforms.
- **Entry editing.** Out of scope for v1 but the obvious first follow-up. The data model already supports it; only `PATCH`/`DELETE` endpoints and UI flows are missing.
- **Concurrency on BR2.** Two simultaneous batch submissions for the same `(employee, date)` could race past the conflict check. Mitigation: `SELECT ... FOR UPDATE` inside the transaction. Revisit with a queue-based lock if the race is observed in practice.
- **Open API.** With auth deferred, the API is fully open. This is acceptable inside the dev container but must be addressed before any non-local deployment.
