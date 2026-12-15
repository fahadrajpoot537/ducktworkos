# Progress

ITEM 1 through ITEM 6 are done. Resume from **ITEM 7**.

Verified in the browser on Northwind Mechanical, then fixed what failed:

- Admin converted completed job WO-00008 to PR-00002. A second attempt shows "This is already a project." and a link to PR-00002.
- Admin converted the Recommended unit Sample Demo to PR-00003. A second attempt shows the same message and a link to PR-00003.
- Estimate v1 on PR-00004 was approved and locked. A later line opened v2 as a draft. The baseline stayed $100.00.
- A saved phase now appears in the milestone Phase list on the same page. Milestone "Unit set" was added on the Replacement phase.
- Cost of $110.00 on a $100.00 budget is not over budget. $110.01 is over budget, the page says Yes, and one `project_over_budget` notification was queued. A later cost did not queue a second one.
- PR-00002 imported job labor of $95.00 once. The second pull says those costs are already on the project.
- Change order CO-00002 of $20.00 was approved. Baseline stayed $100.00. Current budget became $120.00.
- A $20.00 deposit was received (check NW-DEP-4). An invoice of $141.00 was refused on the amount field: "This invoice would bill more than the approved budget. Nothing was saved." Nothing was billed. A $100.00 progress invoice became INV-00004 for $80.00 after the deposit credit. Billed is $80.00 of $120.00 and the deposit is marked applied.
- Profitability shows the over-budget flag. Jobs losing money lists PR-00001, WO-00011, and PR-00004. Project settings saved at the 10 percent threshold.
- Dispatcher can open projects, start one, draft a change, and add a cost. Settings and the losing-jobs report are a friendly 403. No approve, invoice, or deposit buttons.
- Accountant can open profitability, the losing-jobs report, invoices (create and send), and deposits. No cost form, no change-order buttons, and project settings is a friendly 403.
- Technician list and project page are a friendly 403. Projects is not in that menu.

Fixes in this item: the phase and milestone dropdowns follow the latest page data, and an invoice over the budget reports the reason on the amount field.

- [x] ITEM 1: Verify Projects (commit 2d5352a) is really complete
- [x] ITEM 2: Functional matrix. `FunctionalMatrixTest` passed (3 tests, 2114 assertions): pages, writes, platform 404/200, and a cross-tenant customer 404. See docs/functional-matrix.md. Invoice payment, quote decision, user invite lifecycle, and catalog deactivate are ITEM 3.
- [x] ITEM 3: Lifecycles. `LifecycleTest` passed. Invoice draft edit, discard, send, resend of the same PDF, partial, paid, overdue badge (status stays sent), void, payment reversal, and duplicate. Quote expiry on the office page and the public page, a second expire changes nothing, edit blocked, duplicate. Job notes stay append-only, hold then Resume, edit blocked after completion. An active agreement cannot be edited. Invite, resend, revoke, disable, and enable leave the user row in place. A catalog row can be deactivated and cannot be deleted. Quote send/convert-once and the technician seat limit were re-run and passed.
- [x] ITEM 4: Automated tests. `CoverageGateTest` passed (8 tests, 635 assertions). Role pages for invoice show, create forms, scan, labels, my day, notifications, losing-jobs, and billing are 200 or a friendly 403. Guest login, register, forgot-password, and admin login are 200. Create forms for equipment, jobs, quotes, agreements, and projects render company choices for admin and dispatcher. Customer, location, skill, and equipment type saves succeed for admin, a technician gets 403, blank fields return errors, and no row is written. A forced exception returns the friendly flash and an ERR- reference with no new customer. Suspended companies get SubscriptionLocked on the new invoice and quote routes and can still open billing. Another company gets 404 on invoice show, discard, duplicate, payment reversal, and quote duplicate. List and show query counts are locked and stay flat when a second row is added.
- [x] ITEM 5: Design system. Shared PageHeader, FilterBar, StatusBadge (one map in resources/js/lib/status.ts), EmptyState, FormField, FormSection, StickyActions, Money, DateText, Quantity, MoneyInput, DatePicker, Toggle, and Stepper. Status badges and page headers are on the operational lists and shows. Dispatch on a phone is a technician list. Invoice cards no longer stick out at 375. See docs/design-audit.md. Checked in the browser at 375, 768, and 1280 as the Northwind admin. typecheck passed. status.test.ts passed.
- [x] ITEM 6: Playwright. `npm run test:e2e` passed (14 tests, 5.5m) on a scratch sqlite database that the script created and dropped. Roles, customer edit, equipment upload and rejection, scan errors, labels, move, decommission, replace, job lifecycle with one offline note, dispatch drag, logged-out quote accept, invoice send/partial/reversal/paid/void/PDF and a blocked direct file URL, agreement lost/renew, project progress invoice and one over-budget email, invitation and password reset from the log, seat limit, suspended billing, cross-tenant 404, and a platform setting that lets a technician edit a nameplate. Mailpit was not running; the emails were read from the log. Fixes in this item: password reset is bound, a hold reason sits inside the confirm dialog, a missing record page still has the signed-in user, and a missing invoice file is a 404.
- [ ] ITEM 7: Gates and live-readiness
- [ ] ITEM 8: Docs
