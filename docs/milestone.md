# Milestone 4 and Milestone 5

This is the working guide for the field-service half of Ductworkos (Milestone 4) and the project-cost half (Milestone 5). Open the app at `http://127.0.0.1:8000` and sign in at `/login`.

The demo company is Northwind. Every company login below uses the password `Ductworkos-demo-1`.

| Person | Email | What they can do in these two milestones |
| --- | --- | --- |
| Avery Cole, admin | `admin@northwind.test` | Every step below |
| Dana Dispatch, dispatcher | `dispatcher@northwind.test` | Jobs, dispatch, draft agreements, draft projects, costs, and draft change orders. No activate, renew, approve, deposit, or invoice |
| Terry Tech, technician | `technician@northwind.test` | My day and jobs assigned to Terry. Checklist, time, notes, files. No Projects menu |
| Avery Accounts, accountant | `accountant@northwind.test` | Read jobs and agreements. Invoices, deposits, and the losing-money report. No cost form and no change order |

Miles Okada and Lena Brooks are technician records. They have no password.

Mail is queued. A button that says the message was queued has only accepted the job. Run this in the project folder, then look in `storage/logs/laravel.log`. With Mailpit configured, the same message is at `http://127.0.0.1:8025`.

```powershell
php -d opcache.jit=0 artisan queue:work --once
```

## Milestone 4 — jobs, quotes, invoices, and agreements

The purpose is to run a service visit from the office schedule through the technician’s work, the customer’s quote, the invoice, and the maintenance contract. Money on a job stays in cents. A required checklist item can stop a job from being completed. An offline save is stored once.

### 1. Work orders

**Purpose.** One visit is one job: who is going, when, what they did, and whether the job can close.

**How it works.** A new job is `pending`. Assign moves it to `assigned`. Start moves `assigned` to `in_progress`. Hold can pause `pending`, `assigned`, or `in_progress`. Resume on a held job is the Start button and returns it to `in_progress`. Complete is legal only from `in_progress`, and only after every required checklist item is done. Cancel needs a reason. Reopen is only from `completed` and needs a reason; it returns the job to `in_progress`. Notes are append-only. After an invoice for the job has been sent, new labor and materials must be adjustments of an existing row.

**Where.** Menu **Work orders** → `/app/work-orders`.

**Create.** **New work order** opens the form.

| Field | What to enter | What happens |
| --- | --- | --- |
| Customer | Harbor Freight Depot, or any customer | Locations for that customer load |
| Location | The site | Equipment at that site loads |
| Equipment | A unit, or “No single unit” | The job is tied to that unit when one is chosen |
| Type | Callback, Maintenance, or another type | Maintenance on an RTU copies the RTU PM checklist |
| Priority | Normal, or another priority | Shows on the job header |
| Title and description | What the visit is | Shown on the job page |

Save. The list shows the new number, still `pending`.

**Job page tabs.** Open the number.

| Tab | What is on it | What to do | What you should see |
| --- | --- | --- | --- |
| Header, above the tabs | Number, title, status, customer, location, type, priority, technician, schedule | Read it after every save and after a refresh | The assigned technician and the schedule stay filled in |
| Status bar, above the tabs | The next legal status buttons | Use only the button that matches the status | `pending`: Hold and Cancel. `assigned`: Start, Hold, Cancel. `in_progress`: Hold and Cancel. `on_hold`: Resume, Cancel. `completed`: Reopen. Start is not offered on a pending job because pending cannot jump to in progress |
| Overview | Description, equipment, summary | Assign: choose Terry Tech, set Starts and Ends, **Assign**. Then **Start**. To finish: fill Summary, optional “A failure was found”, choose Next action, **Complete** | Assign shows “Assigned to Terry Tech.” Status becomes Assigned, then In Progress. Complete without a summary stays on the page and names the missing field. Complete from Assigned says to start the job first. After complete, the summary is on the page and the Complete form is gone |
| Overview, after complete | Next step | Read the suggested action. Use Create quote, Schedule return visit, Close, Convert to project, or Quote replacement | The suggestion matches the Next action chosen at complete. Convert to project is Milestone 5 |
| Checklist | The copied template | Mark a required check, save a reading, save an answer, upload a required photo | Required items say Required. Optional items do not block Complete. A missing required item names itself in the Complete error |
| Time & Materials | Labor table and materials table | **Start timer**, wait, **Stop timer**, **Save time**. Then description, quantity, unit cost, **Save material** | The clock counts in minutes and seconds. Stop writes at least 1 minute. The row appears in the table. If the job is on a sent invoice, the form asks which row the adjustment belongs to |
| Notes | The note list and Add a note | Write a note, choose Internal or Customer, **Save note** | The note stays. A second save adds another note. Notes are not edited in place |
| Files | File list, Upload, Signature | Choose a photo or PDF, **Upload file**. Signer name, **Save signature** | The file name is a link. The signature is listed with the signer |
| Invoice/Quote | Quotes and invoices already made from this job | Open a number | Empty until a quote or invoice exists |
| History | Status timeline | Open it after each status change | Each move is listed, with the reason when one was required |

**Hold, cancel, reopen.** The button opens a confirm dialog. The reason field is `#reason`. Confirm. The reason is on the job and in History.

**Offline.** Open the job while online. Turn the network off. Save a note, a checklist answer, time, a photo, or a signature. The page says it was saved on this device. Turn the network on. The row appears once. Reload. It is still once.

**Who else.** A technician sees only assigned jobs, and only Start, Complete, checklist, time, notes, and files. A dispatcher can create, assign, and run the visit. An accountant can open the job and read it. Complete, assign, and the entry forms are not there.

### 2. Dispatch

**Purpose.** The office sees the day or the week and places unassigned work on a technician.

**Where.** Menu **Dispatch** → `/app/dispatch`.

| Control | What to do | What you should see |
| --- | --- | --- |
| Day | Hours 7 AM–5 PM down the left, one column per technician | A job sits in the hour it starts |
| Week | One column per day | The same jobs across the week |
| Unassigned list | Drag a card onto a technician cell | The card leaves the unassigned list. The schedule saves |
| Assign dialog | Technician, start, end, **Assign** | The job is `assigned` and appears on that technician |

A technician does not get this menu. An accountant does not get this menu.

### 3. My day

**Purpose.** The person in the field sees today’s assigned work without the office board.

**Where.** Menu **My day** → `/app/my-day`. Sign in as `technician@northwind.test`.

The list is Terry’s jobs for today in the company timezone (America/Chicago). Open one. It is the same job page as section 1, limited to Terry’s permissions.

### 4. Checklists, photos, and signatures

**Purpose.** A visit cannot be closed while required proof is missing.

**How it works.** A new job copies a checklist. The match is the template chosen on the job, then the equipment type, then the work-order type, then the general Service visit list. Service visit items are optional: Work area checked, Reading, Visit notes. RTU PM and Split system PM include a required photo and a required signature.

**Test the block.**

1. Create a job with type Maintenance and an RTU, or generate a PM job from an agreement (section 7).
2. Open **Checklist**.
3. Leave Nameplate photo and Customer signature empty.
4. On **Overview**, write a summary and press **Complete**.
5. The error names the missing items. The status stays In Progress.
6. On the photo row, upload a picture. On **Files**, pick that checklist item, sign, and **Save signature**.
7. Complete again. The job becomes Completed.

### 5. Quotes

**Purpose.** Price the work and let the customer accept it without an account. One accepted quote becomes one job.

**How it works.** A quote is `draft` until **Send quote**. Send creates a public token and queues `QuoteMail`. **Send a new link** replaces the token. The old link stops working. The customer can accept or decline while logged out. A sent quote past its date becomes `expired` on the office page and the public page. `quotes:expire` is safe to run twice. **Create job** works once. A second convert opens the same job. Edit is only while the quote is a draft. **Duplicate as draft** makes a new draft.

**Where.** Menu **Quotes** → `/app/quotes`. Or, on a completed job, **Overview** → **Create quote**.

| Step | Where | What happens |
| --- | --- | --- |
| Create | Quotes → new quote. Customer, lines, expiry | Status is draft |
| Edit | The quote page, while draft | **Save draft** updates the lines |
| Send | **Send quote** | Status is sent. Run `queue:work --once`. The log contains the public link |
| Public page | Open that link in a private window | **Accept** records the response. The thanks page says the response was recorded |
| Convert | Back on the quote, choose job type and priority, **Create job** | One work order opens |
| Convert again | **Create job** a second time | The same job opens. A second job is not created |
| Expire | Set the quote date in the past and run `php -d opcache.jit=0 artisan quotes:expire` | Status is expired. The public page no longer accepts it |
| Duplicate | **Duplicate as draft** | A new draft number. The sent quote is unchanged |

A technician has no Quotes menu. An accountant can read quotes and cannot send them.

### 6. Service invoices

**Purpose.** Bill the completed visit, take payment, and keep a PDF the office can resend.

**How it works.** An invoice is `draft` until **Send**. Resend attaches the same PDF. A payment moves `sent` to `partially_paid`, then `paid`. **Reverse** puts the money back and recomputes the status. **Void invoice** needs a reason. Void is not how a wrong payment is fixed; reverse the payment first. Overdue is a badge from the due date. The stored status stays `sent`. The PDF requires a signed-in user. `http://127.0.0.1:8000/storage/invoices/secret.pdf` is not found.

**Where.** Menu **Invoices** → `/app/invoices`. The create form asks for a completed job.

| Step | Button or field | What you should see |
| --- | --- | --- |
| Create | Choose the completed job and save | A draft invoice |
| Send | **Send** | Status sent. `queue:work --once` writes `ServiceInvoiceMail` to the log, with the PDF |
| PDF | **Download PDF** while signed in | The invoice PDF |
| PDF while logged out | Paste the PDF URL in a private window | The login page |
| Partial payment | Payment amount less than the total, **Record payment** | Status partially paid |
| Reverse | **Reverse** on that payment, with a reason | Status returns to sent. The payment row shows reversed |
| Balance | Record the remaining amount | Status paid |
| Void | Duplicate the invoice, send the copy, **Void invoice** with a reason | The reason is on the page. The original paid invoice is unchanged |
| Direct file | Open `/storage/invoices/secret.pdf` | 404 |

A dispatcher can create and send a service invoice and record a payment. An accountant can do that and can void. A technician cannot open Invoices.

### 7. Agreements

**Purpose.** Sell a maintenance contract, remember the price and the limits, schedule the visits, and turn each due visit into one work order.

**How it works.** The agreement can be edited, including its units, only while it is a draft. **Activate** makes it `active` and builds the visit rows. `expiring` and `expired` are computed from the end date; they are not buttons. **Mark lost** from a draft cancels it. **Renew** needs a reason, marks the old agreement `renewed`, and opens a new active agreement. **Generate due work orders** creates a job only when the visit due date is inside the lead window (14 days by default). A second click does not create a second job. A visit still scheduled after the grace period (2 days) is marked missed once. Usage warns at 80 percent of included hours or the materials cap.

The seeded template is **Semi-annual RTU PM**: equipment type RTU, twice a year, 4 included hours, $150 materials cap, 24 hour response, exclusions for refrigerant and major parts, and the RTU PM checklist.

**Template.** Menu **Agreement settings** → `/app/settings/agreements`.

| Field | Purpose |
| --- | --- |
| Name | What the office picks on the new-agreement wizard |
| Equipment type | Which units this template is for |
| Cadence | Monthly, quarterly, twice a year, annual, or custom |
| Included labor hours | The contract allowance |
| Materials cap | The parts allowance, in dollars |
| Exclusions | What the contract does not cover |
| Response hours | The SLA |
| Checklist | The list copied onto each generated PM job |
| Default price | The annual price the wizard fills in |

**Create.** Menu **Agreements** → **New agreement**. The wizard is five steps. **Continue** moves forward. **Back** returns. **Create agreement** is on the last step.

| Step | Tab label on the wizard | What you enter | What happens |
| --- | --- | --- | --- |
| 1 | Customer | The customer | Their units become available on the next step |
| 2 | Template | Semi-annual RTU PM | Price, hours, visit rhythm, response hours, and exclusions fill in. You can still change them |
| 3 | Units | Check a unit. Visit rhythm Twice a year | A customer with no units stops here until equipment exists |
| 4 | Contract | Start date = today, so the first visit is due now. End date = the renewal date. Annual price, billing, included labor hours, materials cap, response hours, auto renew, notes, exclusions | These are the contract record |
| 5 | Review | Read the unit count, dates, price, hours, and cap | **Create agreement**. Status is draft |

**Agreement page.** Open the new number.

| Tab | What you should see | What to do |
| --- | --- | --- |
| Overview | Customer, template, term, annual price, included hours, materials cap, response hours, exclusions, notes | **Edit draft** while it is a draft. **Activate** when the contract is right. After activate, Edit draft is gone. Response hours and exclusions stay on this tab |
| Units | Each unit and its cadence | Confirm the RTU is on the contract |
| Visit schedule | Empty until activate. After activate, one row per visit with due date, window, unit, and status | **Generate due work orders** when a visit is due within 14 days. The work-order column links the job. Press the button again. The same job remains; a second job is not created. To skip a future visit, choose it, enter a reason, **Skip visit** |
| Work orders | Jobs created from this contract | Open the PM job. Its checklist is RTU PM, including the required photo and signature from section 4 |
| Usage | Labor hours used against the allowance, and material cost against the cap | Add time and materials on the PM job, then return. Crossing 80 percent warns. Crossing the cap says the allowance is used up |
| Renewal | Renewal date, auto renew, and the previous agreement when this one was renewed | Enter a reason and **Renew**. The old number becomes renewed. The new agreement is active and says it was renewed from the old number |
| Documents | Photos and signatures filed on the visits | Empty until the PM job has a photo or a signature. Then the file name is a link. A completed visit also has **Record** on the Visit schedule tab, which opens the completion page and its PDF |

Under the tabs, while the agreement is not canceled or renewed: enter a reason, **Cancel agreement**, or **Mark lost**. Mark lost is the draft path for a contract that was never won.

**Renewals pipeline.** Menu **Renewals** → `/app/agreements/renewals`.

The page has three sections: Within 30 days, Within 60 days, and Within 90 days. An agreement appears when its renewal date falls inside that window. **Renew** on a row does the same renewal as the agreement’s Renewal tab.

To test the email, set the end date inside 30 days, activate, put an email on the customer, then run:

```powershell
php -d opcache.jit=0 artisan agreements:send-reminders
php -d opcache.jit=0 artisan queue:work --once
```

One reminder is sent for that offset. Run the command again. A second email is not sent. The other offsets (60 and 90) each send once when the date is inside them.

**Health.** Menu **Agreement health** → `/app/agreements/health`. The cards are scheduled visits, completed visits, completion percent, contract margin, at-risk renewals, and active contract value against cost. This page is a reading. It does not change a contract.

**Nightly commands.** You do not have to wait for 4:10.

| Command | What it does |
| --- | --- |
| `agreements:generate-work-orders` | Same as **Generate due work orders**, for every active agreement. A second run does not duplicate a job. A visit past the grace period is marked missed once |
| `agreements:send-reminders` | The 90, 60, and 30 day customer emails, once each |

**Who else.** A dispatcher can create a draft and cannot activate, cancel, or renew. A technician has no Agreements menu. An accountant can open the list, the agreement, Renewals, and Health, and cannot change them.

### 8. Milestone 4 emails

| Email | What triggers it | Where to look |
| --- | --- | --- |
| Job scheduled | Assign with a start time, and the job-scheduled toggle on Job settings | The log, after `queue:work --once` |
| Job assigned | Assign, to the technician email | The same log |
| Quote sent | **Send quote** | The log, once per token |
| Invoice sent | **Send** on an invoice | The log, PDF attached |
| Agreement renewal | `agreements:send-reminders` | The log, once per agreement and offset |

Job settings are at `/app/settings/work-orders`. The notification toggles live there.

## Milestone 5 — projects and cost

The purpose is to turn finished service work, or a unit that should be replaced, into a priced project: a locked estimate, phases, extra scope, deposits, progress bills, and a margin that flags the job when cost passes 10 percent over the current budget.

A project is created once from a completed job or from a recommended unit. The second attempt opens the project that already exists.

### 1. Turn a job into a project

**Purpose.** The office keeps selling and building after the service visit, without typing the customer again.

**Test.**

1. Sign in as admin.
2. Open a completed job. WO-00003 is already completed: `/app/work-orders/01M9VGV0M74FXVMQBQQX2YW0ZN`.
3. On **Overview**, in Next step, press **Convert to project**.
4. The project page opens. The number starts with `PR-`.
5. Return to the job and press **Convert to project** again.
6. The page says this is already a project and links the same `PR-` number.

On the complete form, **Next action** is the recommended next step. The choices are Close, Repair, Quote replacement, Schedule return, and Convert to project. After complete, Overview shows that suggestion above the buttons.

**From equipment.** Open a unit whose replacement flag is Recommended. Convert it to a project. That project is the replacement proposal. A second convert opens the same project.

### 2. Project page

**Where.** Menu **Projects** → `/app/projects` → the project number.

The header is the number, title, customer, and status. These tabs are links, so each one has its own URL (`?tab=estimates` and the rest).

| Tab | Purpose | What to do | What you should see |
| --- | --- | --- | --- |
| Overview | The scope and the money summary | Read Estimate, Baseline, Current budget, Billed, Start, and End. Status buttons are the legal moves for this project | Before an approved estimate, baseline and current budget are empty or zero. After approval they match the estimate. After an approved change order, current budget moves and baseline stays |
| Estimates | The priced scope, in versions | Add a line: category labor or material, description, quantity, unit cost, unit price. **Add line**. Enter a name and **Approve baseline** | The open version is Draft. Approve locks it and shows who approved it. The next line starts a new draft version. The approved total does not change. Markup and contingency come from Project settings and are calculated on the server |
| Phases & Milestones | How the work is split, and which steps can be billed | **Add phase**: name, sequence, planned start, planned end, planned amount, status, completion percent. Then **Add milestone**: name, phase, date, amount, status, and Billing milestone checked | The phase and the milestone are listed. A billing milestone can be chosen on the Invoices tab |
| Costs | Labor, material, and the other cost categories actually spent | Category, description, quantity, unit cost, date, phase. **Add cost** | The row shows category, quantity, unit cost, total, phase, and date. This is the cost side of the margin. It is not the estimate |
| Change Orders | Extra scope after the baseline is locked | Description and amount. Save the draft. Enter who approved it and press **Approve** | The change order shows the approver. Overview current budget increases by that amount. Baseline is unchanged |
| Deposits | Money taken before the progress bill | Amount, then receive it: method cash, check, card, transfer, or other, and a reference | The deposit is received. It is not yet applied. The next progress invoice credits it and then marks it applied |
| Invoices | Deposit, progress, and final bills against the approved budget | Type Progress, amount, optional milestone. Create the invoice | The billed amount on Overview increases. An amount that would bill more than the baseline plus approved change orders is refused on the amount field. Nothing is billed. A deposit already received is subtracted, so a $100 invoice after a $20 deposit bills $80 |
| Profitability | Margin and the 10 percent flag | Read it after each cost | Margin uses contract or billed. Over budget compares cost with the current budget plus 10 percent. Exactly on that line is No. One cent past it is Yes |
| History | The project record | Open after approve, change order, deposit, and invoice | The actions are listed |

**10 percent test.** Use round dollars so the result is obvious.

1. Approve an estimate whose total is $100.00. Overview baseline and current budget are $100.00.
2. On **Costs**, add labor of $110.00.
3. Open **Profitability**. Over budget is **No**. Cost may sit on the line. The line is not over.
4. Add $0.01 more.
5. Over budget is **Yes**. Run `php -d opcache.jit=0 artisan queue:work --once`. The log has one `project_over_budget` message.
6. Add another cost. A second over-budget email is not sent.

**Jobs losing money.** Menu **Reports** → `/app/reports/jobs-losing-money`. A job or project appears when margin is negative. If a non-void invoice exists, the report uses billed revenue. Otherwise it uses the current budget.

**Project settings.** Menu **Project settings** → `/app/settings/projects`. The threshold defaults to 10. Markup defaults to 2000 basis points (20 percent). Retainage and contingency default to 0. Cost categories are labor, material, subcontract, equipment, and other. Saving the threshold changes the Profitability test above for the next cost.

### 3. Who can touch a project

| Action | Admin | Dispatcher | Technician | Accountant |
| --- | --- | --- | --- | --- |
| Open Projects | Yes | Yes | The page says the account does not have access. Projects is not in the menu | Yes, read |
| Convert a completed job | Yes | Yes, when they can create projects | No | No |
| Add an estimate line, a phase, a milestone, a cost, or a draft change order | Yes | Yes | No | No |
| Approve the baseline or a change order | Yes | The Approve button is absent | No | No |
| Record a deposit | Yes | The deposit button is absent | No | Yes |
| Create a progress invoice | Yes | The invoice button is absent | No | Yes |
| Profitability and Jobs losing money | Yes | Both pages say the account does not have access | No | Yes |
| Project settings | Yes | The page says the account does not have access | No | The page says the account does not have access |

## Suggested order for one sitting

1. As admin, create a job, assign Terry, start it, fill the checklist, add time and a photo, and complete it.
2. Send a quote from that job, accept it in a private window, and convert it once.
3. Create the service invoice, send it, pay part, reverse it, pay the rest, and download the PDF.
4. Create the Semi-annual RTU PM agreement with today’s start date, activate it, generate the due work order, and complete that PM job only after the photo and signature.
5. Put the renewal inside 30 days and run the reminder command once, then once more.
6. On the completed service job, convert to a project, approve a $100 estimate, approve a change order, receive a deposit, bill a progress invoice inside the budget, then cross the 10 percent cost line by one cent.

Run `queue:work --once` after each email step. Then repeat the rows that your role is allowed to see as dispatcher, technician, and accountant.
