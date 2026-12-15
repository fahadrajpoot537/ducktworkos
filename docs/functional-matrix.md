# Functional matrix

Checked with `tests/Feature/Operations/FunctionalMatrixTest.php` (three tests, all passing). A cell is **Pass** only when that test received the status below. Nothing here is marked from a guess.

Allowed pages return 200. Allowed writes with an empty or incomplete body return 302 or 422 and save nothing. A refused company action returns 403 and the page "Your account does not have access to this part of Ductworkos." A missing or other-company record returns 404 and the page "The link may be out of date, or the record is not in this company."

Company users who open `/admin` get that 404 on purpose, so the platform console stays hidden. A super admin with no company who opens `/app` gets the same 404.

The signed-in menu (`auth.can`) matches `PermissionRegistry` for admin, dispatcher, technician, and accountant.

| Role | What was confirmed |
| --- | --- |
| Admin | Every company permission. Platform console is 404. |
| Dispatcher | Office and field setup, no archive, no void, no project approve, no deposits, no profitability. |
| Technician | Own assigned job, customer and equipment lookup, history and files. Another technician's job is 403. |
| Accountant | Read office records, invoices, deposits, profitability, billing view. No create on customers, jobs, agreements, or projects. |
| Super admin | Platform pages 200. Settings save, mail-test, and plan create reach validation. `/app` is 404. |

## Company screens

| Screen | Admin | Dispatcher | Technician | Accountant |
| --- | --- | --- | --- | --- |
| Dashboard, search | Pass 200 | Pass 200 | Pass 200 | Pass 200 |
| Customers list, show | Pass 200 | Pass 200 | Pass 200 | Pass 200 |
| Customer create, edit | Pass 200 | Pass 200 | Pass 403 | Pass 403 |
| Location show | Pass 200 | Pass 200 | Pass 200 | Pass 200 |
| Equipment list, show, labels, QR image, scan | Pass 200 | Pass 200 | Pass 200 | Pass 200 |
| Equipment create | Pass 200 | Pass 200 | Pass 403 | Pass 403 |
| Work orders list | Pass 200 | Pass 200 | Pass 200 | Pass 200 |
| Work order create, edit | Pass 200 | Pass 200 | Pass 403 | Pass 403 |
| Assigned job | Pass 200 | Pass 200 | Pass 200 | Pass 200 |
| Job assigned to someone else | Pass 200 | Pass 200 | Pass 403 | Pass 200 |
| My day | Pass 200 | Pass 200 | Pass 200 | Pass 200 |
| Dispatch | Pass 200 | Pass 200 | Pass 403 | Pass 403 |
| Quotes list, show | Pass 200 | Pass 200 | Pass 403 | Pass 200 |
| Quote create | Pass 200 | Pass 200 | Pass 403 | Pass 403 |
| Invoices | Pass 200 | Pass 200 | Pass 403 | Pass 200 |
| Agreements list, show, renewals, health | Pass 200 | Pass 200 | Pass 403 | Pass 200 |
| Agreement create, edit | Pass 200 | Pass 200 | Pass 403 | Pass 403 |
| Projects list, show | Pass 200 | Pass 200 | Pass 403 | Pass 200 |
| Project create | Pass 200 | Pass 200 | Pass 403 | Pass 403 |
| Jobs losing money | Pass 200 | Pass 403 | Pass 403 | Pass 200 |
| Notifications | Pass 200 | Pass 403 | Pass 403 | Pass 200 |
| Technicians list, show | Pass 200 | Pass 200 | Pass 403 | Pass 403 |
| Users, roles | Pass 200 | Pass 403 | Pass 403 | Pass 403 |
| Company profile | Pass 200 | Pass 403 | Pass 403 | Pass 403 |
| Workspace, branding, project settings | Pass 200 | Pass 403 | Pass 403 | Pass 403 |
| Billing | Pass 200 | Pass 403 | Pass 403 | Pass 200 |
| Job settings | Pass 200 | Pass 200 | Pass 403 | Pass 403 |
| Agreement settings | Pass 200 | Pass 200 | Pass 403 | Pass 403 |
| Equipment types, refrigerants | Pass 200 | Pass 200 | Pass 403 | Pass 403 |

## Writes

An allowed role hits validation. The others get the friendly 403 before a row is written.

| Action | Admin | Dispatcher | Technician | Accountant |
| --- | --- | --- | --- | --- |
| Create customer, location edit, equipment edit | Pass | Pass | Pass 403 | Pass 403 |
| Create job, quote, invoice, agreement, project | Pass | Pass | Pass 403 | Pass 403 except invoice create |
| Create technician, skill, invitation, role | Pass | Pass technician and skill; 403 invitation and role | Pass 403 | Pass 403 |
| Workspace, branding, project settings, plan change | Pass | Pass 403 | Pass 403 | Pass 403 |
| Equipment types, refrigerants, job settings, agreement settings | Pass | Pass | Pass 403 | Pass 403 |
| Move, replace, dismiss flag | Pass | Pass | Pass 403 | Pass 403 |
| Decommission | Pass | Pass 403 | Pass 403 | Pass 403 |
| Add equipment history, upload equipment file | Pass | Pass | Pass | Pass 403 |
| Nameplate edit while the technician setting is off | Pass 403 | Pass 403 | Pass 403 | Pass 403 |
| Assign, hold, cancel, reopen | Pass | Pass assign and hold; 403 cancel and reopen | Pass 403 | Pass 403 |
| Start, complete, signature | Pass | Pass | Pass on an assigned job | Pass 403 |
| Note, labor, material | Pass | Pass | Pass | Pass 403 |
| Job file | Pass | Pass | Pass | Pass 403 |
| Send quote, convert quote to a job | Pass | Pass | Pass 403 | Pass 403 |
| Activate, cancel, mark lost, renew agreement | Pass | Pass 403 | Pass 403 | Pass 403 |
| Move project to estimating | Pass | Pass | Pass 403 | Pass 403 |
| Add estimate, cost, change order | Pass | Pass | Pass 403 | Pass 403 |
| Record deposit | Pass | Pass 403 | Pass 403 | Pass |
| Deactivate technician | Pass | Pass | Pass 403 | Pass 403 |
| Dispatch move | Pass | Pass | Pass 403 | Pass 403 |

Holding a job and starting it again is how a job leaves On hold. There is no separate resume URL. Start is on the job page for anyone who may start that job.

## Other company and platform

| Check | Result |
| --- | --- |
| Another company's customer URL | Pass 404 |
| Company admin opens any `/admin` page, including settings, mail test, and plan create | Pass 404 |
| Super admin opens the platform home, companies, settings, roles, users, audit, plans, and subscriptions | Pass 200 |
| Super admin saves settings, sends the mail test, or creates a plan with an empty body | Pass, validation only, nothing sent and nothing saved |
| Super admin opens `/app` | Pass 404 |

Invoice send, payment, void, and reversal, quote accept and decline, user invite resend and revoke, and catalog deactivate are lifecycle steps. They are covered in ITEM 3 rather than marked here.
