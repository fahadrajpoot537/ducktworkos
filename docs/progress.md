# Progress

Resume from **ITEM 1**. Do not tick it until the browser checks below are done.

Done in this item so far:

- Sidebar scrollbar is hidden on the company menu and the Super Admin menu. The menu still scrolls.
- Project list has a date range (start date, or the day it was created when there is no start date), sortable columns (number, title, status, estimate), a Reset button, and every filter in the URL.
- Agreement health contract margin is tested on an active agreement with linked work-order labor and material cost: value $100.00, cost $70.00, margin 30%.

Still open before ITEM 1 can be ticked. Browser-verify and fix:

- Convert a completed job. A second attempt shows a friendly message and a link to the existing project.
- Convert a unit flagged Recommended into a replacement proposal. A second attempt links to the existing project.
- Estimate versions. An approved estimate cannot be edited. A new version is a new draft.
- Phases and milestones.
- Cost entries, including work-order costs imported once.
- Change order approval writes an adjustment and leaves the baseline alone.
- Deposit, then a progress invoice that cannot exceed the budget plus approved change orders, with the deposit applied as a credit.
- Over budget: exactly 10% is not over. Above that is over, and one email is sent.
- Profitability, jobs-losing-money, and /app/settings/projects.
- Permissions: admin all; accountant view, profitability, invoices, deposits; dispatcher view/create/update/costs and no approve; technician none.

- [ ] ITEM 1: Verify Projects (commit 2d5352a) is really complete
- [ ] ITEM 2: Functional matrix (docs/functional-matrix.md)
- [ ] ITEM 3: Lifecycles
- [ ] ITEM 4: Automated tests
- [ ] ITEM 5: Design system on every remaining page
- [ ] ITEM 6: Playwright end-to-end
- [ ] ITEM 7: Gates and live-readiness
- [ ] ITEM 8: Docs
