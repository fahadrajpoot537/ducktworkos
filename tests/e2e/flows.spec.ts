import { expect, test, type Page } from '@playwright/test';
import { attachGuard, logText, manifest, refused, signIn, signOut, writeFixtures, type Fixtures, type Manifest } from './support';

const files: Fixtures = writeFixtures();
const state: { jobUrl: string; projectUrl: string } = { jobUrl: '', projectUrl: '' };

let guard: { mute(on: boolean): void; assert(): void };
let people: Manifest;

test.describe.configure({ mode: 'serial' });

test.beforeAll(() => {
    people = manifest();
});

test.beforeEach(async ({ page }) => {
    guard = attachGuard(page);
});

test.afterEach(() => {
    guard.assert();
});

test('each role can sign in and is stopped from pages it cannot open', async ({ page }) => {
    await signIn(page, people.admin, people.password);
    await expect(page).toHaveTitle(/Dashboard/);
    await signOut(page);

    await signIn(page, people.dispatcher, people.password);
    await page.goto('/app/dispatch');
    await expect(page.getByRole('heading', { name: 'Dispatch' })).toBeVisible();
    await refused(page, '/app/settings/projects');
    await signOut(page);

    await signIn(page, people.technician, people.password);
    await page.goto('/app/my-day');
    await expect(page).toHaveTitle(/My day/);
    await refused(page, '/app/users');
    await refused(page, '/app/projects');
    await page.goto('/app/equipment');
    await page.getByRole('link', { name: 'Open' }).first().click();
    await expect(page.getByRole('button', { name: 'Save nameplate' })).toHaveCount(0);
    await signOut(page);

    await signIn(page, people.technician2, people.password);
    await page.goto('/app/my-day');
    await expect(page).toHaveTitle(/My day/);
    await signOut(page);

    await signIn(page, people.accountant, people.password);
    await page.goto('/app/invoices');
    await expect(page.getByRole('heading', { name: 'Invoices' })).toBeVisible();
    await page.goto('/app/reports/jobs-losing-money');
    await expect(page.getByRole('heading', { name: 'Jobs losing money' })).toBeVisible();
    await refused(page, '/app/customers/create');
});

test('an admin can add, edit, and archive a customer', async ({ page }) => {
    await signIn(page, people.admin, people.password);
    await page.goto('/app/customers/create');
    await page.locator('#name').fill('E2E Market');
    await page.locator('#email').fill('market@e2e.test');
    await page.locator('#phone').fill('312-555-0100');
    await page.getByRole('button', { name: 'Save customer' }).click();
    await expect(page.getByRole('heading', { name: 'E2E Market' })).toBeVisible();
    await page.getByRole('link', { name: 'Edit' }).click();
    await expect(page.getByRole('heading', { name: 'Edit customer' })).toBeVisible();
    await expect(page.locator('#phone')).toHaveValue('312-555-0100');
    await setControlled(page, '#phone', '312-555-0199');
    await page.getByRole('button', { name: 'Save customer' }).click();
    await expect(page.getByText('312-555-0199')).toBeVisible();
    await page.getByRole('button', { name: 'Archive' }).click();
    await page.getByRole('alertdialog').getByRole('button', { name: 'Confirm' }).click();
    await expect(page.getByText('Customer archived.')).toBeVisible();
});

test('equipment files, labels, scan, move, decommission, and replace', async ({ page }) => {
    await signIn(page, people.admin, people.password);
    await saveEquipment(page, 'E2E-MOVE');
    await page.locator('#unit_tag').fill('E2E-MOVE-EDIT');
    await page.getByRole('button', { name: 'Save' }).first().click();
    await expect(page.locator('#unit_tag')).toHaveValue('E2E-MOVE-EDIT');

    await page.getByRole('button', { name: 'files' }).click();
    await upload(page, files.jpg, 'photo.jpg');
    await upload(page, files.png, 'photo.png');
    await page.locator('#kind').selectOption('document');
    await upload(page, files.pdf, 'sheet.pdf');
    await page.locator('#equipment-file').setInputFiles(files.disguise);
    await page.getByRole('button', { name: 'Upload' }).click();
    await expect(page.getByText('Use a file name with a single extension, such as photo.jpg.')).toBeVisible();
    await page.locator('#equipment-file').setInputFiles(files.php);
    await page.getByRole('button', { name: 'Upload' }).click();
    await expect(page.getByText('Use a photo, or a PDF, Word, Excel, PowerPoint, or text file.')).toBeVisible();
    await page.locator('#equipment-file').setInputFiles(files.oversize);
    await page.getByRole('button', { name: 'Upload' }).click();
    await expect(page.getByText('That file is too large.')).toBeVisible();

    await page.getByRole('button', { name: 'overview' }).click();
    await page.locator('#location_ulid').fill(people.shopLocationUlid);
    await page.locator('#move_reason').fill('Moved to the shop for the e2e check');
    await page.getByRole('button', { name: 'Move' }).click();
    await expect(page.getByText('Shop floor')).toBeVisible();

    await saveEquipment(page, 'E2E-OUT');
    await expect(page.getByRole('button', { name: 'Decommission' })).toBeVisible();
    await page.locator('#decommission_reason').fill('Taken out of service');
    await expect(page.locator('#decommission_reason')).toHaveValue('Taken out of service');
    await page.getByRole('button', { name: 'Decommission' }).click();
    await expect(page.locator('#status')).toHaveValue('decommissioned');

    await saveEquipment(page, 'E2E-OLD');
    await expect(page.getByRole('button', { name: 'Replace unit' })).toBeVisible();
    await page.locator('#replacement_manufacturer').fill('Replacement Co');
    await page.locator('#replacement_serial').fill('E2E-NEW');
    await page.locator('#replacement_reason').fill('The old unit failed');
    await page.getByRole('button', { name: 'Replace unit' }).click();
    await expect(page.locator('#serial_number')).toHaveValue('E2E-NEW');

    await page.goto('/app/equipment');
    await page.getByRole('checkbox', { name: 'Label' }).first().check();
    await page.getByRole('link', { name: 'Print labels' }).click();
    await expect(page.getByRole('heading', { name: 'QR labels' })).toBeVisible();
    await expect(page.locator('article')).toHaveCount(1);

    await page.goto('/app/scan');
    await page.locator('#code').fill('not-a-real-code');
    await page.getByRole('button', { name: 'Look up' }).click();
    await expect(page.getByText('That code was not recognized.')).toBeVisible();
    const missing = await page.goto('/q/00000000000000000000000000000000');
    expect(missing?.status()).toBe(404);
    await expect(page.getByText('The link may be out of date, or the record is not in this company.')).toBeVisible();
});

test('a job can be assigned, held, resumed, signed, completed, canceled, and reopened', async ({ page }) => {
    await signIn(page, people.admin, people.password);
    await createJob(page, 'E2E boiler');
    state.jobUrl = page.url();
    await expect(page.getByRole('button', { name: 'Assign' })).toBeVisible();
    await page.locator('#technician_ulid').selectOption({ label: 'Terry Tech' });
    await page.locator('#assign_start').fill('2026-12-20T09:00');
    await page.locator('#assign_end').fill('2026-12-20T11:00');
    await page.getByRole('button', { name: 'Assign' }).click();
    await expect(page.getByText('assigned', { exact: true })).toBeVisible();
    await signOut(page);

    await signIn(page, people.technician, people.password);
    await page.goto('/app/my-day');
    await expect(page.getByText('E2E boiler')).toBeVisible();
    await page.goto(state.jobUrl);
    await page.getByRole('button', { name: 'Notes' }).click();
    guard.mute(true);
    await page.context().setOffline(true);
    await page.locator('#note_body').fill('Offline note synced once');
    await page.getByRole('button', { name: 'Save note' }).click();
    await expect(page.getByText('Saved on this device. It will sync when you are online.')).toBeVisible();
    const synced = page.waitForResponse((response) => response.request().method() === 'POST' && response.request().url().includes('/notes'));
    await page.context().setOffline(false);
    await synced;
    guard.mute(false);
    await page.reload();
    await page.getByRole('button', { name: 'Notes' }).click();
    await expect(page.getByText('Offline note synced once')).toHaveCount(1);
    await page.reload();
    await page.getByRole('button', { name: 'Notes' }).click();
    await expect(page.getByText('Offline note synced once')).toHaveCount(1);
    await signOut(page);

    await signIn(page, people.admin, people.password);
    await page.goto(state.jobUrl);
    await page.getByRole('button', { name: 'Start' }).click();
    await expect(page.getByRole('button', { name: 'Hold' })).toBeVisible();
    await page.getByRole('button', { name: 'Hold' }).click();
    await setControlled(page, '#reason', 'Waiting on a part');
    await page.getByRole('alertdialog').getByRole('button', { name: 'Confirm' }).click();
    await page.getByRole('button', { name: 'Resume' }).click();
    await page.getByRole('button', { name: 'Time & Materials' }).click();
    await page.locator('#labor_technician').selectOption({ label: 'Terry Tech' });
    await page.locator('#labor_minutes').fill('60');
    await page.locator('#labor_description').fill('E2E labor');
    await page.getByRole('button', { name: 'Save time' }).click();
    await expect(page.getByText('60 min')).toBeVisible();
    await page.getByRole('button', { name: 'Files' }).click();
    await page.locator('#job_file').setInputFiles(files.jpg);
    await page.getByRole('button', { name: 'Upload file' }).click();
    await expect(page.getByRole('link', { name: 'photo.jpg' })).toBeVisible();
    await page.locator('#signer_name').fill('Avery Cole');
    const pad = page.locator('canvas');
    const box = await pad.boundingBox();
    expect(box).not.toBeNull();
    await page.mouse.move((box?.x ?? 0) + 16, (box?.y ?? 0) + 16);
    await page.mouse.down();
    await page.mouse.move((box?.x ?? 0) + 140, (box?.y ?? 0) + 70);
    await page.mouse.up();
    await page.getByRole('button', { name: 'Save signature' }).click();
    await expect(page.getByText('Avery Cole').first()).toBeVisible();
    await completeJob(page);

    await createJob(page, 'E2E cancel');
    await page.getByRole('button', { name: 'Cancel' }).click();
    await setControlled(page, '#reason', 'The customer postponed');
    await page.getByRole('alertdialog').getByRole('button', { name: 'Confirm' }).click();
    await expect(page.getByText('The customer postponed')).toBeVisible();

    await createJob(page, 'E2E reopen');
    await expect(page.getByRole('button', { name: 'Assign' })).toBeVisible();
    await page.locator('#technician_ulid').selectOption({ label: 'Terry Tech' });
    await page.locator('#assign_start').fill('2026-12-21T09:00');
    await page.locator('#assign_end').fill('2026-12-21T10:00');
    await page.getByRole('button', { name: 'Assign' }).click();
    await page.getByRole('button', { name: 'Start' }).click();
    await completeJob(page);
    await page.getByRole('button', { name: 'Reopen' }).click();
    await setControlled(page, '#reason', 'The reading was wrong');
    await page.getByRole('alertdialog').getByRole('button', { name: 'Confirm' }).click();
    await expect(page.getByRole('button', { name: 'Complete', exact: true })).toBeVisible();
});

test('dispatch can drag an unassigned job onto a technician', async ({ page }) => {
    await signIn(page, people.admin, people.password);
    await createJob(page, 'E2E dispatch');
    await page.goto('/app/dispatch');
    const card = page.locator('aside').getByRole('button', { name: /E2E dispatch/ });
    const cell = page.locator('[data-tech]').first();
    await card.dragTo(cell);
    await expect(page.locator('aside').getByText('E2E dispatch')).toHaveCount(0);
});

test('a quote can be accepted by a logged-out customer and converted once', async ({ page }) => {
    await signIn(page, people.admin, people.password);
    await page.goto('/app/quotes/create');
    await page.locator('#customer_ulid').selectOption({ label: 'Harbor Freight Depot' });
    await chooseContaining(page, '#location_ulid', 'Warehouse roof');
    await page.locator('#valid_until').fill('2027-06-01');
    await page.locator('#line_description_0').fill('E2E condenser');
    await page.locator('#line_quantity_0').fill('1');
    await page.locator('#line_price_0').fill('15000');
    await page.getByRole('button', { name: 'Save quote' }).click();
    await expect(page).toHaveURL(/\/app\/quotes\/(?!create)/);
    const quoteUrl = page.url();
    await page.getByRole('button', { name: 'Duplicate as draft' }).click();
    await expect(page.getByText('Draft created.')).toBeVisible();
    await page.goto(quoteUrl);
    const before = logText().length;
    await page.getByRole('button', { name: 'Send quote' }).click();
    await expect(page.getByText('Saved.')).toBeVisible();
    let token = '';
    await expect.poll(() => {
        const match = logText().slice(before).match(/\/quote\/([a-f0-9]{64})/);
        token = match?.[1] ?? '';

        return token;
    }).not.toBe('');
    await signOut(page);

    const guest = await page.context().browser()?.newContext();
    expect(guest).toBeTruthy();
    const publicPage = await guest!.newPage();
    const publicGuard = attachGuard(publicPage);
    await publicPage.goto(`/quote/${token}`);
    await publicPage.locator('#name').fill('Priya Shah');
    await publicPage.getByRole('button', { name: 'Accept' }).click();
    await expect(publicPage.getByText('Your response was recorded.')).toBeVisible();
    publicGuard.assert();
    await guest!.close();

    await signIn(page, people.admin, people.password);
    await page.goto(quoteUrl);
    await page.locator('#type_ulid').selectOption({ index: 1 });
    await page.locator('#priority_ulid').selectOption({ index: 1 });
    await page.getByRole('button', { name: 'Create job' }).click();
    await expect(page).toHaveURL(/\/app\/work-orders\//);
    const jobUrl = page.url();
    await page.goto(quoteUrl);
    await page.locator('#type_ulid').selectOption({ index: 1 });
    await page.locator('#priority_ulid').selectOption({ index: 1 });
    await page.getByRole('button', { name: 'Create job' }).click();
    await expect(page).toHaveURL(jobUrl);
});

test('an invoice can be sent, partly paid, reversed, paid, voided, and kept private', async ({ page, request }) => {
    await signIn(page, people.admin, people.password);
    await page.goto('/app/invoices');
    await chooseContaining(page, '#work_order_ulid', 'E2E boiler');
    await page.getByRole('button', { name: 'Create invoice' }).click();
    await expect(page).toHaveURL(/\/app\/invoices\//);
    const invoiceUrl = page.url();
    await page.getByRole('button', { name: 'Send' }).click();
    await expect(page.getByText('sent', { exact: true }).first()).toBeVisible();
    await page.locator('#amount_cents').fill('1000');
    await page.getByRole('button', { name: 'Record payment' }).click();
    await expect(page.getByText('partially paid').first()).toBeVisible();
    await page.locator('#reverse_reason').fill('The amount was wrong');
    await page.getByRole('button', { name: 'Reverse' }).click();
    await expect(page.getByText('reversed').first()).toBeVisible();
    await expect(page.getByText('sent', { exact: true }).first()).toBeVisible();
    const balance = await page.locator('p.text-2xl').innerText();
    const cents = balance.replace(/\D/g, '');
    await page.locator('#amount_cents').fill(cents);
    await page.getByRole('button', { name: 'Record payment' }).click();
    await expect(page.getByText('paid', { exact: true }).first()).toBeVisible();
    const pdf = await page.request.get(`${invoiceUrl}/pdf`);
    expect(pdf.ok()).toBeTruthy();
    expect(pdf.headers()['content-type'] ?? '').toContain('pdf');
    await page.getByRole('button', { name: 'Duplicate as draft' }).click();
    await expect(page.getByText('Draft created.')).toBeVisible();
    await page.goto(invoiceUrl);
    await page.locator('#void_reason').fill('Issued against the wrong job');
    await page.getByRole('button', { name: 'Void invoice' }).click();
    await expect(page.getByText('Issued against the wrong job')).toBeVisible();
    await signOut(page);

    const guestPdf = await request.get(`${invoiceUrl}/pdf`);
    expect(guestPdf.url()).toContain('/login');
    const storage = await request.get('/storage/invoices/secret.pdf');
    expect(storage.status()).toBe(404);
});

test('an agreement can be marked lost, activated, and renewed', async ({ page }) => {
    await signIn(page, people.admin, people.password);
    await agreement(page, '900');
    await page.locator('#agreement-reason').fill('The customer chose another company');
    await page.getByRole('button', { name: 'Mark lost' }).click();
    await expect(page.getByText('Canceled')).toBeVisible();

    await agreement(page, '1200');
    await page.getByRole('button', { name: 'Activate' }).click();
    await expect(page.getByText('Active', { exact: true })).toBeVisible();
    await page.getByRole('link', { name: 'Renewal', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Renew' })).toBeVisible();
    await setControlled(page, '#agreement-reason', 'Renewing the annual term');
    const currentNumber = await page.getByRole('heading', { level: 1 }).innerText();
    await page.getByRole('button', { name: 'Renew' }).click();
    await expect(page.getByRole('heading', { level: 1 })).not.toHaveText(currentNumber);
    await page.getByRole('link', { name: 'Renewal', exact: true }).click();
    await expect(page.getByText(/Renewed from/)).toBeVisible();
});

test('a completed job becomes a project, then a progress invoice, and one over-budget email', async ({ page }) => {
    await signIn(page, people.admin, people.password);
    await page.goto(state.jobUrl);
    await page.getByRole('button', { name: 'Convert to project' }).click();
    await expect(page).toHaveURL(/\/app\/projects\//);
    state.projectUrl = page.url();
    const projectNumber = (await page.getByRole('heading').first().innerText()).split('·')[0]?.trim() ?? '';

    await page.getByRole('link', { name: 'Estimates' }).click();
    await page.locator('#estimate_description').fill('Replacement');
    await page.locator('#estimate_quantity').fill('1');
    await page.locator('#estimate_unit_cost').fill('40.00');
    await page.locator('#estimate_unit_price').fill('100.00');
    await page.getByRole('button', { name: 'Save line' }).click();
    await page.locator('#approved_by_name').fill('Avery Cole');
    await page.getByRole('button', { name: 'Approve baseline' }).click();
    await page.getByRole('link', { name: 'Overview' }).click();
    await expect(page.locator('dt', { hasText: /^Baseline$/ }).locator('..')).toContainText('$100.00');

    await page.getByRole('link', { name: 'Change Orders' }).click();
    await page.locator('#change_description').fill('Extra crane time');
    await page.locator('#change_amount').fill('20.00');
    await page.getByRole('button', { name: 'Save draft' }).click();
    await page.locator('#change_approved_by').fill('Avery Cole');
    await page.getByRole('button', { name: 'Approve' }).click();
    await page.getByRole('link', { name: 'Overview' }).click();
    await expect(page.locator('dt', { hasText: /^Baseline$/ }).locator('..')).toContainText('$100.00');
    await expect(page.locator('dt', { hasText: /^Current budget$/ }).locator('..')).toContainText('$120.00');

    await page.getByRole('link', { name: 'Costs' }).click();
    await addCost(page, 'At the line', '132.00');
    await expect(page.getByText('This project is over the allowed budget threshold.')).toHaveCount(0);
    const before = logText().split('A project is over budget').length - 1;
    await addCost(page, 'One cent over', '0.01');
    await expect(page.getByText('This project is over the allowed budget threshold.')).toBeVisible();
    await expect.poll(() => logText().split('A project is over budget').length - 1).toBe(before + 1);
    await addCost(page, 'Second cent', '0.01');
    await expect.poll(() => logText().split('A project is over budget').length - 1).toBe(before + 1);

    await page.getByRole('link', { name: 'Deposits' }).click();
    await page.locator('#deposit_amount').fill('20.00');
    await page.getByRole('button', { name: 'Request deposit' }).click();
    await page.locator('#deposit_method').selectOption('check');
    await page.locator('#deposit_reference').fill('NW-E2E');
    await page.getByRole('button', { name: 'Mark received' }).click();
    await page.locator('main').getByRole('link', { name: 'Invoices', exact: true }).click();
    await page.locator('#invoice_amount').fill('500.00');
    await page.getByRole('button', { name: 'Create invoice' }).click();
    await expect(page.getByText('This invoice would bill more than the approved budget. Nothing was saved.')).toBeVisible();
    await page.locator('#invoice_amount').fill('100.00');
    await page.getByRole('button', { name: 'Create invoice' }).click();
    await expect(page.getByText('Billed so far $80.00 of $120.00')).toBeVisible();
    await page.locator('main').getByRole('link', { name: 'Open' }).click();
    await expect(page.getByText('Deposit applied $20.00')).toBeVisible();

    await page.goto('/app/reports/jobs-losing-money');
    await expect(page.getByText(projectNumber)).toBeVisible();
});

test('invitation and password reset emails can be used', async ({ page }) => {
    await signIn(page, people.admin, people.password);
    await page.goto('/app/users');
    const email = 'clerk-e2e@example.test';
    await page.locator('#invite-email').fill(email);
    await page.locator('#invite-role').selectOption('dispatcher');
    const before = logText().length;
    await page.getByRole('button', { name: 'Send invitation' }).click();
    const link = page.getByRole('link', { name: /\/invitations\// });
    await expect(link).toBeVisible();
    const href = await link.getAttribute('href');
    expect(href).toBeTruthy();
    await expect.poll(() => logText().slice(before)).toContain(email);
    await signOut(page);

    await page.goto(href ?? '/');
    await page.locator('#name').fill('Casey Clerk');
    await page.locator('#password').fill('E2e-clerk-pass-1');
    await page.locator('#password_confirmation').fill('E2e-clerk-pass-1');
    await page.getByRole('button', { name: 'Create account' }).click();
    await page.waitForURL(/\/app/);
    await signOut(page);

    await page.goto('/forgot-password');
    await page.locator('#email').fill(email);
    const resetBefore = logText().length;
    await page.getByRole('button', { name: 'Send reset link' }).click();
    let resetUrl = '';
    await expect.poll(() => {
        const match = logText().slice(resetBefore).match(/https?:\/\/[^\s"]+reset-password\/[^\s"]+/);
        resetUrl = (match?.[0] ?? '').replace(/&amp;/g, '&');

        return resetUrl;
    }).not.toBe('');
    await page.goto(resetUrl);
    await expect(page.getByRole('button', { name: 'Update password' })).toBeVisible();
    await setControlled(page, '#email', email);
    await setControlled(page, '#password', 'E2e-clerk-pass-2');
    await setControlled(page, '#password_confirmation', 'E2e-clerk-pass-2');
    await page.getByRole('button', { name: 'Update password' }).click();
    await page.waitForURL(/\/(login|app)(\/|$|\?)/);
    if (!page.url().includes('/app')) {
        await signIn(page, email, 'E2e-clerk-pass-2');
    }
});

test('a fourth technician is stopped by the seat limit', async ({ page }) => {
    await signIn(page, people.admin, people.password);
    await page.goto('/app/technicians');
    await page.locator('#first_name').fill('Extra');
    await page.locator('#last_name').fill('Person');
    await page.getByRole('button', { name: 'Add technician' }).click();
    await expect(page.getByText('Seat limit reached. Upgrade the plan to add another technician.')).toBeVisible();
});

test('a suspended company can open billing and nothing else', async ({ page }) => {
    await signIn(page, people.pausedEmail, people.password);
    await expect(page.getByRole('heading', { name: 'Billing' })).toBeVisible();
    await expect(page.getByText('Your account is suspended due to billing')).toBeVisible();
    const blocked = await page.goto('/app/customers');
    expect(blocked?.status()).toBe(403);
    await expect(page.getByText('Your subscription has expired. Open Billing to renew.')).toBeVisible();
});

test('another company record is a friendly 404', async ({ page }) => {
    await signIn(page, people.admin, people.password);
    const response = await page.goto(`/app/customers/${people.otherCustomerUlid}`);
    expect(response?.status()).toBe(404);
    await expect(page.getByText('The link may be out of date, or the record is not in this company.')).toBeVisible();
    await expect(page.getByText('Other Tenant Customer')).toHaveCount(0);
});

test('a platform setting lets a technician edit a nameplate', async ({ page }) => {
    await page.goto('/admin/login');
    await setControlled(page, '#email', people.superEmail);
    await setControlled(page, '#password', people.superPassword);
    await page.getByRole('button', { name: 'Continue' }).click();
    await setControlled(page, '#recovery_code', people.recoveryCode);
    await page.getByRole('button', { name: 'Continue' }).click();
    await page.waitForURL(/\/admin/);
    await page.goto('/admin/settings');
    const toggle = page.locator('[id="technician.can_edit_equipment"]');
    await toggle.scrollIntoViewIfNeeded();

    if ((await toggle.getAttribute('aria-checked')) !== 'true') {
        await toggle.click();
    }

    await expect(toggle).toHaveAttribute('aria-checked', 'true');
    await page.getByRole('button', { name: 'Save settings' }).click();
    await expect(page.getByText('Saved.')).toBeVisible();
    await page.locator('header').getByRole('button').last().click();
    await page.getByRole('button', { name: 'Sign out' }).click();
    await page.waitForURL(/\/login/);

    await signIn(page, people.technician, people.password);
    await page.goto('/app/equipment');
    await page.getByRole('link', { name: 'Open' }).first().click();
    await expect(page.getByRole('button', { name: 'Save nameplate' })).toBeVisible();
});

async function setControlled(page: Page, id: string, value: string): Promise<void> {
    const field = page.locator(id);
    await expect.poll(async () => {
        await field.click();
        await field.press('Control+A');
        await field.press('Backspace');
        await field.pressSequentially(value, { delay: 10 });

        return field.inputValue();
    }).toBe(value);
}

async function chooseContaining(page: Page, id: string, text: string): Promise<void> {
    const select = page.locator(id);
    const value = await select.locator('option', { hasText: text }).first().getAttribute('value');
    expect(value).toBeTruthy();
    await select.selectOption(value ?? '');
}

async function saveEquipment(page: Page, serial: string): Promise<void> {
    await page.goto('/app/equipment/create');
    await chooseContaining(page, '#location_ulid', 'Warehouse roof');
    await page.locator('#unit_tag').fill(serial);
    await page.locator('#manufacturer').fill('E2E');
    await page.locator('#model').fill('Box');
    await page.locator('#serial_number').fill(serial);
    await page.getByRole('button', { name: 'Save' }).click();
    await expect(page).toHaveURL(/\/app\/equipment\/(?!create)/);
}

async function upload(page: Page, file: string, name: string): Promise<void> {
    await page.locator('#equipment-file').setInputFiles(file);
    await page.getByRole('button', { name: 'Upload' }).click();
    await expect(page.locator('p.font-semibold').filter({ hasText: name })).toBeVisible();
}

async function createJob(page: Page, title: string): Promise<void> {
    await page.goto('/app/work-orders/create');
    await page.locator('#title').fill(title);
    await page.locator('#customer_ulid').selectOption({ label: 'Harbor Freight Depot' });
    await chooseContaining(page, '#location_ulid', 'Warehouse roof');
    await page.locator('#scheduled_start_at').fill('2026-12-20T09:00');
    await page.locator('#scheduled_end_at').fill('2026-12-20T11:00');
    await page.getByRole('button', { name: 'Save' }).click();
    await expect(page).toHaveURL(/\/app\/work-orders\/(?!create)/);
}

async function completeJob(page: Page): Promise<void> {
    await page.getByRole('button', { name: 'Overview' }).click();
    await page.locator('#completion_summary').fill('Finished the e2e visit.');
    const next = page.locator('#recommended_next_action');

    if (await next.count()) {
        const value = await next.locator('option').first().getAttribute('value');

        if (value) {
            await next.selectOption(value);
        }
    }

    await page.getByRole('button', { name: 'Complete', exact: true }).click();
    const finished = page.getByRole('button', { name: 'Reopen' }).or(page.getByRole('button', { name: 'Convert to project' }));
    const blocked = page.getByText('Finish the required checklist items');
    await expect(finished.or(blocked)).toBeVisible();

    if (await blocked.isVisible()) {
        await page.getByRole('button', { name: 'Checklist' }).click();

        while (await page.getByRole('button', { name: 'Mark done' }).count()) {
            const remaining = await page.getByRole('button', { name: 'Mark done' }).count();
            await page.getByRole('button', { name: 'Mark done' }).first().click();
            await expect(page.getByRole('button', { name: 'Mark done' })).toHaveCount(remaining - 1);
        }

        await page.getByRole('button', { name: 'Overview' }).click();
        await page.locator('#completion_summary').fill('Finished the e2e visit.');
        await page.getByRole('button', { name: 'Complete', exact: true }).click();
    }

    await expect(finished).toBeVisible();
}

async function addCost(page: Page, description: string, amount: string): Promise<void> {
    await page.locator('#cost_description').fill(description);
    await page.locator('#cost_quantity').fill('1');
    await page.locator('#cost_unit').fill(amount);
    await page.locator('#cost_spent').fill('2026-12-15');
    await page.getByRole('button', { name: 'Add cost' }).click();
    await expect(page.getByText(description)).toBeVisible();
}

async function agreement(page: Page, price: string): Promise<void> {
    await page.goto('/app/agreements/create');
    await page.locator('#agreement-customer').selectOption({ label: 'Harbor Freight Depot' });
    await page.getByRole('button', { name: 'Continue' }).click();
    await page.getByRole('button', { name: 'Continue' }).click();
    await page.getByRole('checkbox').first().check();
    await page.getByRole('button', { name: 'Continue' }).click();
    await page.locator('#agreement-start').fill('2026-12-15');
    await page.locator('#agreement-end').fill('2027-12-15');
    await page.locator('#agreement-price').fill(price);
    await page.locator('#agreement-hours').fill('8');
    await page.getByRole('button', { name: 'Continue' }).click();
    await page.getByRole('button', { name: 'Create agreement' }).click();
    await expect(page).toHaveURL(/\/app\/agreements\/(?!create)/);
}
