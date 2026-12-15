# Architecture

Ductworkos is a Laravel 12 application with an Inertia v2 and Vue 3 client. One process serves every company. The database row's `company_id` is the tenant boundary.

## Tenancy

```mermaid
flowchart TD
    request[HTTP request] --> middleware[ResolveTenant]
    middleware --> context[TenantContext scoped singleton]
    context --> scope[CompanyScope on tenant models]
    scope --> query[Queries in app/Queries]
    admin[Super Admin route] --> bypass[withoutTenancy]
    bypass --> audit[activity log tenancy.bypass]
    bypass --> context
```

`ResolveTenant` forgets the previous context, then sets it from the authenticated user's `company_id`. Creating a tenant row copies that id. Updating `company_id` throws. `User` is the exception when no tenant is set, so login and Super Admin lookup still work. Every other tenant model matches nothing until a tenant is set, which keeps queued code from accidentally reading another company.

Route parameters bind on the public ULID. Binding runs after `ResolveTenant`, so a ULID from another company is not found and the response is 404.

## Layers

```mermaid
flowchart LR
    vue[Vue pages and layouts] --> inertia[Inertia controllers]
    inertia --> requests[Form requests]
    inertia --> policies[Policies]
    inertia --> actions[Actions]
    actions --> models[Eloquent models]
    inertia --> queries[Query classes]
    queries --> models
    actions --> cache[Redis cache]
    actions --> mail[Queued mail]
```

Controllers authorize, then either call an action or a query class. Query classes select columns explicitly and use `withCount` instead of loading child collections. Lists are paginated. Settings, branding, permissions, and dashboard counts are cached under `company:{id}:...` and forgotten on write.

## Request lifecycle

```mermaid
sequenceDiagram
    participant Browser
    participant Middleware
    participant Controller
    participant Database
    Browser->>Middleware: Inertia visit
    Middleware->>Middleware: session, auth, active company, tenant
    Middleware->>Controller: ULID binding inside the tenant
    Controller->>Database: one paginated query plus shared props
    Controller-->>Browser: Inertia JSON props
    Browser->>Browser: Vue swaps the page, layout stays mounted
```

Internal navigation uses Inertia `<Link>`. Forms use `useForm`. The company layout and the platform layout stay mounted across those visits. Impersonation starts and stops with `Inertia::location` because the session id changes. A 419 response renders the error page and asks the browser to reload.

## Roles

Permissions are declared once in `PermissionRegistry` as `resource.action`. Each company gets Admin, Dispatcher, Technician, and Accountant. Super Admin is `users.is_super_admin`, not a role row. The frontend receives the permission names in `auth.can` and hides links. The policy still runs on the direct URL.

## Subscriptions and seats

Plans and `platform_settings` are global. A company subscription stores a price, interval, and seat-cap snapshot, so editing a plan does not change companies already on it. `SubscriptionStateMachine` is the only allowed path between `trialing`, `active`, `past_due`, `grace`, `suspended`, and `canceled`. Each change writes `subscription_events`.

Billable seats are active rows in `technicians`. The count is cached at `company:{ulid}:seats` and forgotten when a technician changes. Creating or activating a technician locks the subscription row, counts active technicians, and rejects the write when `seat_limit` or the snapshotted max is already full. `past_due` and `grace` keep the workspace usable. A subscription suspension sets `companies.suspension_reason` to `billing`. That owner can still open the billing page and sign out. A Super Admin suspension sets `manual`, and billing changes do not clear it. `EnsureAccountIsActive` returns 403 for every other workspace route. A canceled subscription returns to `active` or `trialing` only through `reactivate`.

`subscriptions:advance` and `billing:generate` are scheduled, chunked, and safe to run twice. Invoices are keyed by company and period. `BillingGateway` is bound to `ManualGateway`. There is no card processor.

## Field work, agreements, and projects

Jobs, quotes, service invoices, and agreements go through `app/Services/Operations`. `WorkOrderStateMachine` is the only path between job statuses. Quote expiry and invoice payment status are computed in `CommercialDocuments`. Agreement visits, renewal, and missed visits are computed in `AgreementWorkflow`. Projects, estimate versions, change orders, deposits, and progress invoices are in `ProjectController`. Money is integer cents. A progress invoice cannot exceed the baseline plus approved change orders.

A missing record can be thrown by route binding before the Inertia middleware shares page data. `RenderInertiaErrors` shares the signed-in user before it renders `Errors/Show`, so the shell does not crash. A route with no session gets a guest shell instead of a 500.

The service worker caches the app shell plus My day and a job the technician already opened. Other pages are not cached. Offline writes replay with `client_uuid` and are stored once.

Registration starts a trial from the plan named by `platform_settings.billing.default_plan_slug`. Trial length and grace days come from that plan row. Skill suggestions are copied from `skill_suggestions` when the company is provisioned. Equipment types and refrigerants are copied from `equipment_type_suggestions` and `refrigerant_type_suggestions` the same way. `TechnicianAvailabilityService::isAvailable()` is the check later dispatch can call.

## Equipment

Customers, locations, and equipment stay inside the company scope. A child row also has a composite foreign key on `(company_id, parent_id)`, so it cannot point at another company's parent. Service history is append-only: the model throws on update or delete, and MySQL/MariaDB triggers reject the same writes. Warranty state is calculated in the company timezone from `WarrantyStatus`, and the equipment list filters that state in SQL. Replacement flags are stored on the unit and refreshed by `equipment:refresh-flags`. Equipment files live on the private disk named by `EQUIPMENT_DISK` and are downloaded only through an authorized controller. `/q/{token}` and `/app/scan` resolve a unit for the signed-in company and return the same not-found or unrecognized result for every other token. Unexpected errors become a short flash or the `Errors/Show` page, with a reference such as `ERR-7K3F2` in the log.
