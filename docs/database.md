# Database

Public identifiers are ULIDs (`char(26)`). The numeric primary key stays internal and is not sent to the client. Tenant tables carry `company_id` and indexes that start with it. Migrations use types that MariaDB 10.4 and MySQL 8 both accept. JSON columns are used for settings, skills, and availability.

## Relationships

```mermaid
erDiagram
    companies ||--o| company_profiles : has
    companies ||--o{ company_settings : has
    companies ||--o| company_brandings : has
    companies ||--o{ users : employs
    companies ||--o{ invitations : sends
    companies ||--o{ customers : owns
    companies ||--o{ roles : defines
    users ||--o| technician_profiles : has
    companies ||--o{ subscriptions : bills
    plans ||--o{ subscriptions : prices
    subscriptions ||--o{ subscription_events : records
    companies ||--o{ technicians : employs
    technicians ||--o{ technician_skill : has
    skills ||--o{ technician_skill : tagged
    technicians ||--o{ technician_availability_rules : works
    technicians ||--o{ technician_time_off : blocks
    companies ||--o{ billing_invoices : receives
    billing_invoices ||--o{ billing_invoice_items : contains
    billing_invoices ||--o{ billing_payments : paid
    customers ||--o{ locations : has
    locations ||--o{ equipment : has
    users ||--o{ activity_log : causes
```

`companies.status` is `active`, `suspended`, or `trial`. `companies.suspension_reason` is `billing` or `manual`, with `suspended_at`, and both are empty when the company is not suspended. `users.status` is `active` or `disabled`. `customers.type` is `residential` or `commercial`. `equipment.status` is `active`, `inactive`, `needs_service`, `decommissioned`, `replaced`, or `retired`. Customers, locations, equipment, users, and companies soft-delete. Job status is `pending`, `assigned`, `in_progress`, `on_hold`, `completed`, or `canceled`. Service invoice status is `draft`, `sent`, `partially_paid`, `paid`, or `void`. Overdue is not stored. Quote status is `draft`, `sent`, `accepted`, `declined`, or `expired`. Agreement status is `draft`, `active`, `expiring`, `expired`, `canceled`, or `renewed`. Project status is `draft`, `estimating`, `proposed`, `approved`, `in_progress`, `on_hold`, `completed`, or `canceled`.

Spatie permission tables are team-scoped with `company_id`. The activity log has `event`, `batch_uuid`, and `company_id`.

## Indexes

| Index | Query it serves |
| --- | --- |
| `companies.slug` unique | Public company lookup and reserved-slug checks |
| `users (company_id, email)` and `users (company_id, status)` | Workspace user lists |
| `users.email` unique | Login |
| `invitations (company_id, email)` and `token_hash` unique | Invite lookup without storing the raw token |
| `customers (company_id, name)`, `(company_id, email)`, `(company_id, type)` | Customer search, sort, and type filter |
| `locations (company_id, customer_id)` and `(company_id, label)` | Locations on a customer page |
| `equipment (company_id, location_id)`, `(company_id, serial_number)`, `(company_id, status)` | Equipment on a location, serial search |
| `equipment.qr_token` unique | `/q/{token}` and `/app/scan` |
| `company_settings (company_id, key)` unique | Settings read and write |
| `subscriptions (company_id, status)` | Current subscription lookup |
| `technicians (company_id, status)` and `(company_id, employee_code)` unique | Seat count and employee codes. Null codes do not collide |
| `skills (company_id, slug)` unique | Per-company skill catalog |
| `technician_availability_rules (company_id, technician_id, weekday)` | Weekly grid |
| `technician_time_off (company_id, technician_id, starts_at)` | Time-off overlap checks |
| `seat_snapshots (company_id, captured_on, kind)` | Daily and on-change seat history |
| `billing_invoices (company_id, number)` unique and `idempotency_key` unique | One invoice per company period |
| `billing_payments (company_id, billing_invoice_id)` | Manual payments |
| `plans.slug` unique | Default plan lookup from `platform_settings` |

Leading with `company_id` lets the tenant filter and the sort or parent filter use one index.

## Query shape

Customer index, one page, measured with 5 rows and again with 50. Both runs issue the same two customer statements. Shared props add a fixed set of company, branding, and permission reads. The row count does not add queries.

```sql
select count(*) as aggregate
from customers
where customers.company_id = ? and customers.deleted_at is null;

select id, ulid, company_id, type, name, company_name, email, phone, created_at,
       (select count(*) from locations
        where customers.id = locations.customer_id
          and locations.company_id = ?
          and locations.deleted_at is null) as locations_count
from customers
where customers.company_id = ? and customers.deleted_at is null
order by name asc
limit 15 offset 0;
```

On MySQL 8 and MariaDB 10.4 the count and the page query can use `customers (company_id, name)`. The location subquery can use `locations (company_id, customer_id)`. `EXPLAIN` should show `ref` or `range` on those indexes, not a full scan of another company's rows, because `company_id` is the first column.

The workspace dashboard is one statement, cached for 60 seconds per company:

```sql
select
  (select count(*) from customers where company_id = companies.id and deleted_at is null) as customers,
  (select count(*) from locations where company_id = companies.id and deleted_at is null) as locations,
  (select count(*) from equipment where company_id = companies.id and deleted_at is null) as equipment,
  (select count(*) from users where company_id = companies.id and deleted_at is null) as users
from companies
where id = ?;
```

Each subquery is a count filtered by `company_id`. The platform dashboard uses the same idea: one aggregate over `companies` with conditional sums, and the 30-day chart is a deferred grouped query rather than a loop.

Milestone 3 adds `customer_contacts`, `equipment_types`, `refrigerant_types`, `equipment_files`, `equipment_service_events`, and `numbering_sequences`, plus suggestion tables for the two catalogs. New foreign keys use `restrict`. `equipment_service_events` has `BEFORE UPDATE` and `BEFORE DELETE` triggers that signal SQLSTATE `45000` on MySQL 8 and MariaDB 10.4, and `RAISE(ABORT)` on SQLite. Warranty counts use the company ULID cache key `company:{ulid}:dashboard-counts-v3`. File limits and the warranty window live in `platform_settings` (`equipment.files.*`, `equipment.warranty_expiring_days`, `equipment.replacement.watch_age_percent`). Rolling that migration back drops the append-only triggers, then `equipment_service_events`, `equipment_files`, `equipment`, `locations`, `customer_contacts`, `customers`, the two catalogs and their suggestion tables, and `numbering_sequences`.

Jobs, checklists, labor, materials, quotes, and service invoices are in `2026_12_15_100000_create_field_service_tables`. Child rows use a composite foreign key that includes `company_id`. Agreements, visits, projects, estimates, phases, milestones, costs, change orders, and deposits are in `2026_12_15_110000_create_agreement_and_project_tables`. Money columns are integer cents. A second run of the visit generator does not insert a second work order because the source unique key on `work_orders` rejects it.
