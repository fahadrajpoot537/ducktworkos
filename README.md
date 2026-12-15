# Ductworkos

Ductworkos is multi-tenant software for HVAC companies. Each company is a tenant. Inside a company the records run Customer, then Location, then Equipment, then an append-only service history. Jobs, scheduling, agreements, card payments, QuickBooks, and offline mobile use are not in this codebase.

## Setup

You need PHP 8.2 or newer with `argon2id`, `gd`, and `fileinfo`, Composer, Node 22, Redis, and MySQL 8 or MariaDB 10.4. Do not use partial unique indexes. On Windows, if PHPStan crashes, run `php -d opcache.jit=0 vendor/bin/phpstan analyse --memory-limit=2G`.

```bash
composer install
cp .env.example .env
php artisan key:generate
# Create the empty database named in DB_DATABASE, then:
php artisan migrate --seed
npm install
npm run build
php artisan storage:link
php artisan serve
```

Mail is queued. Thumbnails are queued. In a second terminal:

```bash
php artisan queue:work
```

The scheduler runs subscription, billing, flag, and file-purge commands. Locally:

```bash
php artisan schedule:work
```

In production, cron should run `php artisan schedule:run` every minute. `composer dev` runs the HTTP server, the queue listener, the log tail, and Vite together.

`scripts/deploy.sh` installs dependencies, builds assets, migrates, links storage, and caches config. Do not copy a local `.env` over a live one. Do not run `migrate:fresh` on a database that already has company data.

Set `SUPER_ADMIN_EMAIL` and `SUPER_ADMIN_PASSWORD` (8 or more characters) before seeding if you want a platform owner. An empty pair is skipped locally. Production seeding throws if either value is missing or the password is shorter than 8 characters. The Northwind demo company is seeded only when `APP_ENV=local`.

| Demo account | Value |
| --- | --- |
| Company | Northwind Mechanical (`northwind-mechanical`) |
| Email | `admin@northwind.test` |
| Password | `Ductworkos-demo-1` |

Branding files use `BRANDING_DISK` (default `public`) under `companies/{ulid}/branding/`. Equipment files use `EQUIPMENT_DISK` (default `local`, root `storage/app/private`). Do not set `EQUIPMENT_DISK` to `public`.

## Environment

| Variable | Purpose |
| --- | --- |
| `APP_ENV`, `APP_DEBUG` | `APP_DEBUG` must be `false` when `APP_ENV` is `production`. The app logs a warning at boot if both are wrong. |
| `APP_URL` | Used to accept scanned QR links. The host must match. |
| `HASH_DRIVER`, `ARGON_MEMORY`, `ARGON_TIME` | Argon2id. Tests lower the cost. |
| `SESSION_DRIVER`, `SESSION_LIFETIME`, `SESSION_ENCRYPT` | Redis session, 30-minute idle, encrypted cookie |
| `SESSION_SECURE_COOKIE` | `true` in production. `false` only for local HTTP |
| `CACHE_STORE`, `QUEUE_CONNECTION` | Redis in the app. Tests use the array cache and the sync queue |
| `REDIS_CLIENT` | `predis` on this workstation. `phpredis` is fine in production |
| `SUPER_ADMIN_NAME`, `SUPER_ADMIN_EMAIL`, `SUPER_ADMIN_PASSWORD` | First platform owner |
| `BRANDING_DISK` | Disk for logos and favicons. Default `public` |
| `EQUIPMENT_DISK` | Private disk for equipment files. Default `local` |
| `TRUSTED_PROXIES` | Comma-separated proxy IPs, or `*` behind a load balancer |
| `TELESCOPE_ENABLED` | Leave false outside local |

Mail defaults to the `log` mailer. Point `MAIL_MAILER` at a real transport before inviting users in production.

## URLs

| URL | Who |
| --- | --- |
| `/` | Welcome |
| `/login`, `/register` | Company sign-in and new company |
| `/forgot-password`, `/reset-password/{token}` | Password reset |
| `/email/verify` | Required before `/app` |
| `/two-factor-challenge` | Authenticator or recovery code |
| `/invitations/{ulid}` | Accept an invitation |
| `/up` | Health check |
| `/app` | Company dashboard |
| `/app/customers`, `/app/customers/create`, `/app/customers/{ulid}` | Customers, contacts, locations, equipment tab |
| `/app/locations/{ulid}` | One location and its units |
| `/app/equipment`, `/app/equipment/{ulid}` | Equipment list and unit page |
| `/app/equipment/labels` | Printable QR labels |
| `/app/equipment/{ulid}/qr` | QR SVG, shown with an image tag |
| `/app/scan` | Camera or typed code |
| `/q/{token}` | Signed-in scan of one unit. Unknown, foreign, and deleted tokens look the same |
| `/app/technicians`, `/app/users`, `/app/roles` | Team, logins, and permissions |
| `/app/projects`, `/app/projects/create`, `/app/projects/{ulid}` | Projects, estimates, costs, and billing |
| `/app/reports/jobs-losing-money` | Work orders and projects with a negative margin |
| `/app/settings/projects` | Project threshold, categories, retainage, and markup |
| `/app/settings/profile`, `/workspace`, `/branding`, `/billing` | Company settings |
| `/app/settings/equipment-types`, `/app/settings/refrigerants` | Catalogs |
| `/admin/login`, `/admin/two-factor` | Super Admin sign-in. Two-factor is required |
| `/admin` | Platform dashboard |
| `/admin/companies`, `/admin/users`, `/admin/roles`, `/admin/audit` | Companies, platform users, roles, audit |
| `/admin/plans`, `/admin/subscriptions` | Plans and company billing |

Company users who open `/admin` get 404. A disabled user, or a company suspended by a Super Admin, gets 403. A company suspended for an unpaid bill can still open billing and sign out.

## How a request is isolated

`/app` resolves the tenant from the signed-in user's company. `ResolveTenant` runs before route-model binding, and `CompanyScope` hides every other company's rows. A cross-tenant ULID is 404. Super Admin routes call `withoutTenancy()` and write an audit row for that bypass. Tenant state lives on a scoped `TenantContext`. There is no mutable static tenant. The app does not ship Laravel Octane. If you add Octane, keep that reset.

## Business logic

### Milestone 1: tenants, roles, and audit

A company is the tenant. Users belong to one company, except the Super Admin, who has `is_super_admin` and no company role. Permissions are `resource.action` names in `PermissionRegistry`. Each company gets Admin, Dispatcher, Technician, and Accountant. The screen hides links the user cannot use. The policy still runs on the direct URL.

Super Admin uses `/admin`, must confirm two-factor authentication, and can impersonate a company's active admin for 30 minutes. Impersonation writes an audit row and will not sign in as another Super Admin. Login, logout, failed login, role changes, and platform actions are audited. Passwords are never logged.

Sessions are encrypted, idle out after 30 minutes, and carry a `session_version`. Disabling a user or changing their role bumps that version and logs the old session out. A user cannot change their own role, disable themselves, or assign a role with a stronger rank. The last active admin cannot be removed.

### Milestone 2: plans, seats, and billing

Plans and prices live in the database. A subscription stores a snapshot of the price, interval, and seat cap, so editing a plan does not change companies already on it. `SubscriptionStateMachine` is the only path between states. Each change writes `subscription_events`.

```mermaid
stateDiagram-v2
    [*] --> trialing
    trialing --> active
    trialing --> suspended
    active --> past_due
    past_due --> grace
    past_due --> active
    grace --> suspended
    grace --> active
    suspended --> active
    active --> canceled
    past_due --> canceled
    grace --> canceled
    suspended --> canceled
    canceled --> active
    canceled --> trialing
```

`trialing`, `active`, `past_due`, and `grace` can use the workspace. `suspended` can open the billing page and sign out when the reason is `billing`. A Super Admin suspension sets `manual`, and paying an invoice does not clear it. `canceled` returns only through `reactivate`. `EnsureAccountIsActive` enforces this. The allow-list is only the billing page and logout.

Billable seats are active rows in `technicians`. Creating or activating a technician locks the subscription, counts seats, and rejects the write when the cap is full. Invoices are keyed by company and period. `BillingGateway` is bound to `ManualGateway`. There is no card processor. `subscriptions:advance` ends trials, opens grace, and suspends. `billing:generate` issues the next period invoice. Both are safe to run twice.

### Milestone 3: customers, equipment, and history

A customer has a number such as `C-00001`, a billing address, and contacts. One contact is primary. A second primary is rejected. A customer is archived, not hard-deleted.

A location belongs to one customer. Access notes are encrypted. `locations:encrypt-access-notes` encrypts any leftover plaintext, and the cast no longer returns plaintext when decryption fails. A location cannot be archived while it still has equipment that is active or needs service.

Equipment stores manufacturer, model, serial, unit tag, tonnage, type, refrigerant, install date, warranty dates, status, and a random QR token. The serial is unique per company and manufacturer. Empty serials are stored as null. Status changes that matter (move, decommission, reactivate, replace) go through their own actions, each in one database transaction, and each writes a service event.

Catalogs of equipment types and refrigerant types are copied from suggestion tables when the company is created, then edited under settings.

`/q/{token}` and `/app/scan` resolve a token for the signed-in company. An unknown token, another company's token, and a deleted unit all look the same. The scanner accepts this application's host or a raw token. QR images are SVG with a locked-down content security policy and are shown with `<img>`.

Files are sniffed with `finfo`, re-encoded when they are images, stored under a random ULID name on the private disk, and downloaded only through an authorized controller. SVG, HTML, PHP, executables, double extensions, empty files, and damaged images are rejected. Delete is a soft delete plus an audit row. `equipment:purge-files` removes files older than the retention setting.

Service history is append-only. The model throws on update or delete, and database triggers reject the same writes. A correction is a new row that points at the original. The original then shows as corrected. There are no edit or delete buttons.

Warranty status is `active`, `expiring_soon`, `expired`, or `none`, computed in the company timezone. The expiry date counts through the end of that day. "Expiring soon" uses `equipment.warranty_expiring_days` (default 60). The equipment list filters that status in SQL. The dashboard count is cached per company ULID and forgotten when equipment changes.

Replacement flags are `none`, `watch`, or `recommended`. The rules are age at or past the type's life, age at or past the watch percent, repeated failures in the window, and a phased-out refrigerant. The highest rule wins. A dismissal stores a reason, an until-date, and a signature of the current reasons. The dismissal clears when the reasons change. `equipment:refresh-flags` recomputes flags nightly and is safe to run twice.

## Workflows

### A new company through the first invoice

1. Someone opens `/register` and creates the company and the first admin.
2. The app starts a trial from the plan named by `platform_settings.billing.default_plan_slug`, copies skill and equipment suggestions, and seeds the four roles.
3. The admin verifies email and signs in at `/login`.
4. They invite users and add technicians. Each active technician uses one seat.
5. `subscriptions:advance` ends the trial. `billing:generate` writes the first invoice for that period.
6. A Super Admin records a manual payment on `/admin/subscriptions`. A paid invoice moves `past_due`, `grace`, or a billing suspension back to `active`.

### A customer, a location, and a unit

1. Create the customer. The app assigns the next customer number inside a transaction.
2. Add a primary contact and a location. Access notes are encrypted on save.
3. Add the unit on that location. The app generates the QR token.
4. Open the unit, print a label, or scan `/q/{token}`.

### A technician scans a label

1. The technician signs in and opens `/app/scan`.
2. The page uses the browser barcode detector, or the bundled ZXing library if that API is missing. It explains a blocked camera, a missing camera, and a page that is not HTTPS.
3. A match redirects to the unit. Anything else stays on the scan page with "That code was not recognized."

### History and a correction

1. On the unit, add an event with a type, a time, and a summary. Mark it as a failure when the unit broke.
2. To correct it, add a correction event that points at the original. The original stays in the list and shows as corrected.
3. The flag refresher runs after the write.

### How a unit becomes "Recommended replacement"

The nightly command, and the refresher after a relevant write, compare the unit with its equipment type. Age at or past the expected life, or enough failures inside the window, sets `recommended`. Age near the life threshold, or a phased-out refrigerant, sets `watch` unless a stronger rule already applies. A person with `equipment.dismiss-flag` can snooze the flag with a reason and a date. A new reason clears the snooze.

### A suspended subscription

1. An unpaid period moves the subscription through `past_due` and `grace`, then `suspended` with reason `billing`.
2. The workspace closes except billing and logout.
3. Recording the payment moves it back to `active`.
4. A Super Admin suspension uses reason `manual`. Billing payments do not clear that. The Super Admin reactivates it.

## Permissions

Admin has every permission below. The other roles have the marked cells.

| Permission | Dispatcher | Technician | Accountant |
| --- | --- | --- | --- |
| customers.view / create / update | yes | view | view |
| customers.archive | | | |
| locations.view / create / update | yes | view | view |
| locations.archive | | | |
| locations.view-access-notes | yes | yes | |
| equipment.view / create / update | yes | view | view |
| equipment.move / replace / dismiss-flag | yes | | |
| equipment.decommission / regenerate-qr | | | |
| equipment.files.view / upload / delete | yes | view and upload | view |
| equipment.history.view / add | yes | yes | view |
| equipment-types.manage / refrigerant-types.manage | yes | | |
| technicians.* and skills.manage | yes | | |
| users.manage, roles.manage, company.update, branding.update, settings.update | | | |
| audit.view, subscription.view | | | yes |

`users.manage` and `technicians.manage` do not grant customer, location, or equipment actions. Those policies check the specific permission. Technician does not have `equipment.update`. Reactivate uses that permission, so a technician cannot reactivate a unit. That is a business choice, not an accident.

Project permissions:

| Permission | Admin | Dispatcher | Technician | Accountant |
| --- | --- | --- | --- | --- |
| projects.view / create / update | yes | yes | | view |
| projects.approve / cancel | yes | | | |
| project-estimates.manage | yes | yes | | |
| change-orders.manage | yes | yes | | |
| change-orders.approve | yes | | | |
| project-costs.add | yes | yes | | |
| project-deposits.manage | yes | | | yes |
| project-invoices.create / send | yes | | | yes |
| profitability.view | yes | | | yes |

## Settings, schedule, and jobs

| Key | Default |
| --- | --- |
| `billing.default_plan_slug` | Plan used at registration |
| `support.email` | `sales@ductworkos.com` |
| `equipment.warranty_expiring_days` | `60` |
| `equipment.replacement.watch_age_percent` | `80` |
| `equipment.files.max_bytes` | `10485760` |
| `equipment.files.max_per_unit` | `20` |
| `equipment.files.allowed` | `jpg,png,webp,gif,bmp,tiff,heic,heif,avif,pdf,txt,csv,doc,docx,xls,xlsx,ppt,pptx` |
| `equipment.files.retention_days` | `30` |

A company can override the warranty window with company setting `equipment.warranty_expiring_days` shaped as `{ "days": 60 }`.

| Command | When | What it does |
| --- | --- | --- |
| `subscriptions:advance` | Hourly | Ends trials, opens grace, suspends |
| `billing:generate` | Daily 02:15 | Issues the next period invoice |
| `equipment:refresh-flags` | Daily 03:10 | Recomputes replacement flags |
| `equipment:purge-files` | Daily 03:40 | Deletes files past the retention setting |
| `agreements:generate-work-orders` | Daily 04:10 | Creates one work order per due visit and marks a visit missed once the grace period has passed. Running it twice does not create a second work order. |
| `agreements:send-reminders` | Daily 04:25 | Sends each renewal reminder once. The unique key is the agreement and the day offset. |
| `locations:encrypt-access-notes` | Manual, once | Encrypts leftover plaintext access notes |

| Job or mail | When |
| --- | --- |
| `GenerateEquipmentThumbnail` | After an image upload |
| `BillingNotice` | Trial, invoice, overdue, and suspended mail |

## Email

Queued mail waits in Redis until `php artisan queue:work` is running. The web request does not deliver it. A status of **Queued** means the job was accepted. **Sent** means the transport accepted it. **Email could not be sent. Resend.** means the job failed after three tries (15 seconds, then 1 minute, then 3 minutes).

| Email | When it fires | How it is sent |
| --- | --- | --- |
| User invitation and resend | An admin invites or resends | Queued `InvitationMail`. The users page says queued, sent, or the resend failure. |
| Email verification | Registration and a verification resend | Queued `QueuedVerifyEmail` |
| Password reset | The forgot-password form | Queued `QueuedResetPassword` |
| Two-factor | Never. The second factor is an authenticator code, not an email. | |
| Trial ending | `subscriptions:advance`, once per subscription | Queued `BillingNotice` |
| Invoice created | `billing:generate` or the trial ending, once per invoice | Queued `BillingNotice` |
| Payment overdue | `billing:generate`, once per invoice | Queued `BillingNotice` |
| Workspace suspended | `subscriptions:advance`, once per suspension reason | Queued `BillingNotice` |
| Job scheduled | A job is scheduled and the company toggle is on | Queued `FieldNotice` |
| Job assigned | A job is assigned and the company toggle is on | Queued `FieldNotice` |
| Quote sent | A quote is sent, once per token | Queued `QuoteMail` |
| Service invoice sent | An invoice is sent, with the PDF attached | Queued `ServiceInvoiceMail` |
| Agreement renewal | `agreements:send-reminders`, once per agreement and offset | Queued `FieldNotice` |
| Over-budget alert | A project cost crosses the threshold. Exactly the threshold is not over. One email per crossing. | Queued `FieldNotice` |
| Company welcome | Registration | Queued `CompanyWelcomeMail` |

`php artisan mail:test you@example.com` sends one message immediately and prints the mailer name and from address. It does not print passwords. Super Admin → Platform settings shows the mailer, from address, queue connection, failed jobs and failed notifications for the last 7 days, and a test button limited to 5 sends an hour. The send is audited.

Local Mailpit: `MAIL_MAILER=smtp`, host `127.0.0.1`, port `1025`, no username or password. Open `http://127.0.0.1:8025`. Mailtrap uses host `sandbox.smtp.mailtrap.io` and port `2525` with the inbox username and password. Production can use SMTP (`MAIL_SCHEME=smtps`, port `465`) or Resend's SMTP host `smtp.resend.com` on port `587`. See `.env.example`.

Failed queue jobs are in the `failed_jobs` table (`php artisan queue:failed`). Invitation failures are on the users page. Other product mail records a row in `company_notifications` or `notification_logs` with status `failed`.

## Security

Tenant scope, policies, and form-request allow-lists run on every write. Requests cannot set `company_id`, `qr_token`, flag values, prices, or ownership. Files stay on a private disk and are streamed with `nosniff`, a private cache header, and an ETag. QR responses are SVG with `default-src 'none'`. Access notes are encrypted and are not written to logs, shared Inertia props, or audit payloads. Named rate limiters cover login, registration, password reset, invitations, two-factor, uploads, the workspace, seats, plan changes, scans, service events, and QR regeneration. Unexpected errors return a short message and a reference such as `ERR-7K3F2`. Details stay in the log. See [docs/security.md](docs/security.md).

## Error handling

A failed save redirects back with "We could not save your changes. Nothing was saved. Please try again." and `Reference: ERR-XXXXX`. The same reference is on the matching log line, with the user id, company id, and route, and without passwords, tokens, access notes, or file contents. Validation errors stay on the fields. The form also shows "Data was not saved. Please fix the highlighted fields." Success shows "Saved."

403, 404, 419, 429, and 503 keep their own pages. 419 says the session expired. 429 asks the person to wait. A lost network request, a 419, a 429, and a 500 show a toast and do not show a raw HTML error modal. A section that fails to load shows "Could not load this section. Retry."

## What was built

Milestone 1: company registration, email verification, invitations, Argon2id passwords, encrypted sessions, 2FA for Super Admin, roles and the permission editor, policies, audit log, impersonation, and tenant isolation. Main code: `app/Actions/Auth`, `app/Support/Tenancy`, `app/Support/Authorization/PermissionRegistry.php`, `app/Policies`, `app/Support/Audit`. Tests live under `tests/Feature/Auth`, `tests/Feature/Workspace`, and `tests/Feature/Admin`.

Milestone 2: plans, subscription state machine, seat limits, invoices, manual payments, `BillingGateway`, the billing lock, and the advance and generate commands. Main code: `app/Services/Billing`, `app/Http/Controllers/Admin/SubscriptionAdminController.php`, `app/Http/Middleware` account check. Tests: `tests/Feature/Billing`.

Milestone 3: customers and contacts, locations, equipment actions, catalogs, QR and scan, private files, warranty, replacement flags, and append-only history. Main code: `app/Services/Equipment`, `app/Services/Files`, `app/Http/Controllers/App`, `resources/js/Pages/App/Equipment`, `resources/js/Pages/App/Scan`. Tests: `tests/Feature/Equipment` and `tests/Unit/Equipment`.

## Known limits

Tax rates and proration are not decided. Refrigerant amounts are stored in grams. File size, count, and types come from `platform_settings`. Whether technicians should get `equipment.update` is open. They do not have it now.

Not built yet: agreement and project screens, QuickBooks, and card processing. The offline foundation is described under Offline and PWA. Full sync hardening is still ahead.

## Offline and PWA

A technician can install Ductworkos and keep working on jobs already opened on that device. The app shell (JavaScript, CSS, fonts, and icons) is cached by a service worker bundled with the app. My day and an assigned job page are cached only for the signed-in user and company. Admin pages, billing, invoices, quotes, PDFs, and file downloads are not cached.

What works offline, after the page was opened while online: My day, the job you already opened, and saving a note, a checklist answer, labor, materials, a photo, or a signature. The screen says "Saved on this device. It will sync when you are online." It does not say the server saved it.

What needs the internet: signing in, dispatch, quotes, invoices, settings, file downloads, and any job that was never opened on this device.

Sync: the device sends queued changes one at a time, in order, when the browser comes back online, on a timer, and with Background Sync where the browser supports it. The same `client_uuid` is sent again if a request is retried. The server returns the existing row instead of creating a second one. A job that is finished, no longer assigned, or blocked by a suspended subscription is marked failed with a short reason and is not retried forever. A 401 or 419 stops the queue and asks the person to sign in again. The queued changes stay on the device.

Privacy: the queue is stored in IndexedDB under the user and company, and it does not hold passwords, session tokens, or location access notes. Signing out asks to sync first, then warns before unsynced changes are removed, and deletes the cache and the queue. Switching user or company warns and then deletes them too. Those changes cannot be synced under the new sign-in.

## Testing and quality

| Command | Purpose |
| --- | --- |
| `composer test` | Pest |
| `composer lint:check` | Pint |
| `composer analyse` | Larastan level 8 |
| `composer ci` | Pint, Larastan, and Pest |
| `npm run typecheck` | `vue-tsc` |
| `npm run test:js` | Vitest for the offline queue and cache allow-list |
| `npm run build` | Production assets, including the web app manifest and service worker |

## Docs

- [Architecture](docs/architecture.md)
- [Security](docs/security.md)
- [Database](docs/database.md)
