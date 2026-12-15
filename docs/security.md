# Security

## One-way hashes

| Value | Storage | Why |
| --- | --- | --- |
| Password | Argon2id via the `hashed` cast | The check only needs to know whether the input matches. A reversible password is a stolen database. |
| Invitation token | SHA-256 hex in `invitations.token_hash` | The email carries the raw token once. The database can confirm it with `hash_equals` and cannot recreate the link. |
| Recovery codes | SHA-256 of each code, then the list is stored in Fortify's encrypted column | Fortify's default comparison expects the plaintext code inside its encrypted payload. We hash before that write, and the challenge compares `hash('sha256', $code)`. A database copy still cannot be typed back in. |

Passwords also require 8 characters and Laravel's uncompromised-password check. Changing a password logs out other sessions.

## Encrypted, not hashed

| Value | Mechanism | Why it is not a hash |
| --- | --- | --- |
| Tax number | Eloquent `encrypted` cast on `company_profiles.tax_number` | The company profile screen has to show the value again. A hash could not. |
| Two-factor secret | Fortify encrypts it with the application encrypter | The authenticator check needs the secret. A second Eloquent `encrypted` cast would encrypt it twice, so the column is plain text from Eloquent's point of view and ciphertext in the database. |
| Session | `SESSION_ENCRYPT=true` | The cookie holds the session id payload, not a searchable field. |

Searchable columns (email, name, serial number, slug) stay plaintext so indexes and filters work.

## Tenant and platform access

A missing permission is 403. A row in another company is 404, including a guessed ULID. Disabled users, and companies suspended by a Super Admin, are stopped by `EnsureAccountIsActive`. A billing suspension still allows the billing page and logout. `/admin` is 404 unless `is_super_admin` is true, and the platform area stays closed until two-factor authentication is confirmed. A Super Admin cannot turn that requirement off for their own account.

Impersonation signs in as a company's active admin, writes `impersonation.started`, expires after 30 minutes, and restores the original session on stop. It will not sign in as a Super Admin.

`withoutTenancy()` is the only supported way to skip `CompanyScope`. It writes a `tenancy.bypass` activity row and is limited to Super Admin code.

## Other controls

- Named rate limiters for login, registration, password reset, invitations, two-factor, uploads, the workspace, technician creates (`seats`), plan changes (`plan-change`), QR scans (`scan`), service events (`service-events`), QR regeneration (`qr`), field sync (`field-sync`), public quotes (`quote-public`), and the mail test (`mail-test`). Login backoff starts at 60 seconds and doubles up to 15 minutes.
- Quote links carry a random token. Resending replaces it. The public page does not require a company session. Invoice PDFs require a signed-in user. A file under `/storage/invoices/` is not a public download. `/up` returns plain text and does not load a script or stylesheet from another host.
- Equipment files are sniffed with `finfo`, re-encoded with GD, stored under a random ULID name on the private equipment disk, and streamed with `nosniff` and `Cache-Control: private`. SVG, HTML, PHP, executables, double extensions, empty files, and damaged images are rejected. Location access notes are encrypted. QR images are SVG with `default-src 'none'; sandbox` and are shown with `<img>`, never `v-html`.
- A failed write redirects back with "Nothing was saved." and an `ERR-` reference. The response does not include SQL, class names, or file paths. `APP_DEBUG=true` with `APP_ENV=production` writes a boot warning.
- Nonce-based Content Security Policy, `X-Frame-Options: DENY`, `nosniff`, Referrer-Policy, and Permissions-Policy. HSTS is sent on HTTPS.
- Uploaded logos and favicons are checked with `finfo`, limited to PNG, JPEG, and WebP, re-encoded with Intervention Image, and stored under a generated name on `companies/{ulid}/branding/`. SVG is rejected.
- Mass assignment is closed: `company_id`, `is_super_admin`, `token_hash`, and `qr_token` are not fillable, and Eloquent strict mode throws if a request tries to set them.
- Login, logout, failed login, two-factor failure, role changes, and platform actions are written to the activity log. The password is never logged.
- Subscription status changes, plan edits, seat-limit overrides, technician activation, manual payments, and invoice voids write an activity row. Super Admin billing screens call `withoutTenancy()` and that call is audited.
- A user cannot change their own role, disable themselves, or assign a role with a stronger `roles.rank`. The last active admin cannot be removed. Disabling a user increments `users.session_version`. The next request with the old version logs that session out.
- Seat counts, prices, and company ids are computed on the server. Requests cannot submit them. Money is integer cents.
