# Manual test checklist

Use the Northwind demo company. The only seeded login is `admin@northwind.test` / `Ductworkos-demo-1`. Miles Okada and Lena Brooks are technician records and do not have passwords. Invite a dispatcher, a technician, and an accountant from Users before the role sections below. The browser suite creates `dispatcher@northwind.test`, `technician@northwind.test`, and `accountant@northwind.test` on its own scratch database, not in the demo database.

Super Admin signs in at `/admin/login` and then enters a recovery code or authenticator code. A company user who opens `/admin` should see "That page is not here."

## Admin

1. Sign in at `/login`. The workspace opens.
2. Customers: create a commercial customer, add a contact, add a location, edit the phone, archive the customer. The row leaves the active list. History stays.
3. Equipment: add a unit on that location. Upload a jpg, a png, and a pdf. Upload a renamed `.php` file and confirm it is rejected. Move the unit, decommission it, and replace it. Each action asks for a reason.
4. Open `/app/scan` and type a bad code. The page says the code was not recognized.
5. Open `/app/equipment/labels` and print. The label page has no app chrome in print.
6. Jobs: create a job, assign the technician, start it, put it on hold with a reason, resume it, add labor, upload a photo, draw a signature, complete the checklist, and complete the job. Cancel a second job with a reason. Reopen a completed job with a reason.
7. Dispatch: drag an unassigned job onto a technician. The job leaves the unassigned list.
8. Quotes: create a draft, send it, open the public link while logged out, accept it, and convert it to a job. Convert again. The same job opens.
9. Invoices: send, record a partial payment, reverse it with a reason, pay the balance, open the PDF, void a copy with a reason. While logged out, the PDF URL goes to login. `/storage/invoices/secret.pdf` is not found.
10. Agreements: create a draft, mark one lost, activate another, and renew it with a reason. The new agreement says it was renewed from the old number.
11. Projects: convert a completed job. Convert it again and confirm the message that it is already a project. Approve an estimate. Add a change order and approve it. The baseline stays put. Record a deposit and a progress invoice. An amount over the budget is refused on the amount field. A cost exactly at 10 percent is not over. One cent over sends one email.
12. Open Jobs losing money and Project settings. Save the threshold.
13. Users: invite a dispatcher, open the invitation, set a password, then use Forgot password and the reset link.
14. Technicians: add people until the seat limit stops the next one.

## Dispatcher

1. Sign in. Customers, equipment, jobs, dispatch, agreements, and projects are in the menu.
2. Create a customer, a job, and a draft agreement.
3. Open a project, add a cost, and draft a change order. There is no Approve, no invoice, and no deposit button.
4. Open Project settings and Jobs losing money. Both say the account does not have access.

## Technician

1. Sign in. The menu has My day, jobs, equipment, and scan. It does not have Projects, Invoices, or Settings.
2. Open My day. The assigned job is listed.
3. Open that job. Add a note. Turn the network off, save another note, and confirm it says it was saved on this device. Turn the network on. The note appears once. Reload. It is still once.
4. Open a unit. There is no Save button for the full record. If a Super Admin has turned on "Technicians may edit nameplate data", Save nameplate is on the overview tab.
5. Open `/app/projects`. The page says the account does not have access.

## Accountant

1. Sign in. Invoices, projects, reports, and billing are available.
2. Create and send a service invoice. Record a payment.
3. Open a project. Record a deposit. There is no cost form and no change-order button.
4. Open Jobs losing money. The report loads.
5. Open Project settings. The page says the account does not have access.

## Suspended company

1. Sign in as a company whose subscription is suspended for billing.
2. The billing page opens and says the account is suspended due to billing.
3. Open `/app/customers`. The page says the subscription has expired and links to billing.

## Another company

1. As the Northwind admin, open a customer URL that belongs to a different company.
2. The page says the link may be out of date, or the record is not in this company. The other company's name is not shown.
