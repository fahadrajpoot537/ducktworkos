<script lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue';

export default { layout: AppLayout };
</script>

<script setup lang="ts">
import Badge from '@/Components/ui/Badge.vue';
import StatusBadge from '@/Components/ui/StatusBadge.vue';
import Button from '@/Components/ui/Button.vue';
import FormErrors from '@/Components/ui/FormErrors.vue';
import Input from '@/Components/ui/Input.vue';
import SectionError from '@/Components/ui/SectionError.vue';
import Select from '@/Components/ui/Select.vue';
import Textarea from '@/Components/ui/Textarea.vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

type Line = { category: string; description: string; quantity: string; unit_cost_cents: number; unit_price_cents: number; markup_bps: number; line_total_cents: number };
type Estimate = { ulid: string; version: number; status: string; contingency_bps: number; subtotal_cents: number; total_cents: number; approved_by_name: string | null; approved_at: string | null; locked: boolean; lines: Line[] };

const props = defineProps<{
    tab: string;
    project: {
        ulid: string; number: string; title: string; scope: string | null; status: string; status_label: string; origin: string;
        customer: string | null; location: string | null; start_date: string | null; end_date: string | null;
        estimated_total_cents: number; approved_budget_cents: number; current_budget_cents: number; billed_cents: number; over_budget: boolean;
    };
    moves: Array<{ value: string; label: string }>;
    estimates: Estimate[];
    phases: Array<{ ulid: string; name: string; sequence: number; planned_start: string | null; planned_end: string | null; planned_amount_cents: number; status: string; completion_percent: number }>;
    milestones: Array<{ ulid: string; name: string; sequence: number; planned_on: string | null; planned_amount_cents: number; status: string; completion_percent: number; billing_milestone: boolean }>;
    costs: Array<{ ulid: string; category: string; description: string; quantity: string; unit_cost_cents: number; total_cents: number; spent_on: string | null; phase: string | null; source: string | null }>;
    change_orders: Array<{ ulid: string; number: string; description: string; amount_delta_cents: number; status: string; approved_by_name: string | null }>;
    adjustments: Array<{ reason: string; amount_delta_cents: number; budget_after_cents: number }>;
    deposits: Array<{ ulid: string; amount_cents: number; status: string; method: string | null; reference: string | null; refundable: boolean; applied: boolean }>;
    deposit_balance_cents: number;
    invoices: Array<{ ulid: string; number: string; type: string; status: string; total_cents: number }>;
    profitability: { value_cents: number; cost_cents: number; margin_percent: number | null; over_budget: boolean } | null;
    phases_profit: Array<{ ulid: string; name: string; planned_cents: number; cost_cents: number; margin_percent: number | null }>;
    history: Array<{ description: string; at: string | null }>;
    categories: string[];
    defaults: { markup_bps: number; contingency_bps: number; retainage_bps: number; over_budget_percent: number };
    abilities: Record<string, boolean>;
}>();

const tabs = [
    { id: 'overview', label: 'Overview' },
    { id: 'estimates', label: 'Estimates' },
    { id: 'phases', label: 'Phases & Milestones' },
    { id: 'costs', label: 'Costs' },
    { id: 'changes', label: 'Change Orders' },
    { id: 'deposits', label: 'Deposits' },
    { id: 'invoices', label: 'Invoices' },
    { id: 'profit', label: 'Profitability' },
    { id: 'history', label: 'History' },
];

const estimate = useForm({ category: props.categories[0] ?? 'labor', description: '', quantity: '1', unit_cost: '0.00', unit_price: '0.00' });
const approval = useForm({ approved_by_name: '' });
const phase = useForm({ name: '', sequence: 1, planned_start: '', planned_end: '', amount: '0.00', status: 'planned', completion_percent: 0 });
const milestone = useForm({ name: '', phase_ulid: '', sequence: 1, planned_on: '', amount: '0.00', status: 'planned', completion_percent: 0, billing_milestone: true });
const cost = useForm({ category: props.categories[0] ?? 'labor', description: '', quantity: '1', unit_cost: '0.00', spent_on: '', phase_ulid: '' });
const change = useForm({ description: '', amount: '0.00' });
const changeApproval = useForm({ approved_by_name: '' });
const deposit = useForm({ amount: '0.00', refundable: true });
const receipt = useForm({ method: 'check', reference: '' });
const invoice = useForm({ type: 'progress', amount: '0.00', milestone_ulid: '' });

const base = `/app/projects/${props.project.ulid}`;
const categoryOptions = props.categories.map((value) => ({ value, label: value }));
const phaseOptions = computed(() => [{ value: '', label: 'No phase' }, ...props.phases.map((row) => ({ value: row.ulid, label: row.name }))]);
const milestoneOptions = computed(() => [{ value: '', label: 'No milestone' }, ...props.milestones.map((row) => ({ value: row.ulid, label: row.name }))]);

function money(cents: number): string {
    const sign = cents < 0 ? '-' : '';
    return `${sign}$${Math.floor(Math.abs(cents) / 100)}.${String(Math.abs(cents) % 100).padStart(2, '0')}`;
}

function percent(value: number | null): string {
    return value === null ? '—' : `${value.toFixed(1)}%`;
}
</script>

<template>
    <Head :title="project.number" />
    <p><Link class="text-sm font-semibold text-brand" href="/app/projects">Projects</Link></p>
    <div class="mt-2 flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-2xl font-semibold text-ink">{{ project.number }} · {{ project.title }}</h1>
            <p class="mt-1 text-sm text-slate-500">{{ project.customer }}<span v-if="project.location"> · {{ project.location }}</span></p>
        </div>
        <StatusBadge :status="project.status" :label="project.status_label" />
    </div>
    <p v-if="abilities.profit && project.over_budget" class="mt-4 rounded-xl bg-accent px-4 py-3 text-sm font-semibold text-brand">This project is over the allowed budget threshold.</p>
    <nav class="mt-4 flex gap-2 overflow-x-auto">
        <Link
            v-for="item in tabs.filter((row) => row.id !== 'profit' || abilities.profit)"
            :key="item.id"
            :href="`${base}?tab=${item.id}`"
            class="rounded-lg px-3 py-2 text-sm font-semibold"
            :class="tab === item.id ? 'bg-brand text-white' : 'bg-white text-brand'"
        >{{ item.label }}</Link>
    </nav>

    <SectionError class="mt-6 space-y-6">
        <div v-if="tab === 'overview'" class="space-y-4">
            <p class="whitespace-pre-wrap text-sm">{{ project.scope || 'No scope yet.' }}</p>
            <dl class="grid gap-3 text-sm sm:grid-cols-3">
                <div><dt class="text-slate-500">Estimate</dt><dd>{{ money(project.estimated_total_cents) }}</dd></div>
                <div><dt class="text-slate-500">Baseline</dt><dd>{{ money(project.approved_budget_cents) }}</dd></div>
                <div><dt class="text-slate-500">Current budget</dt><dd>{{ money(project.current_budget_cents) }}</dd></div>
                <div><dt class="text-slate-500">Billed</dt><dd>{{ money(project.billed_cents) }}</dd></div>
                <div><dt class="text-slate-500">Start</dt><dd>{{ project.start_date || '—' }}</dd></div>
                <div><dt class="text-slate-500">End</dt><dd>{{ project.end_date || '—' }}</dd></div>
            </dl>
            <div class="flex flex-wrap gap-2">
                <form v-for="move in moves" :key="move.value" @submit.prevent="router.post(`${base}/status`, { status: move.value })">
                    <Button type="submit" :variant="move.value === 'canceled' ? 'danger' : 'primary'">{{ move.label }}</Button>
                </form>
            </div>
        </div>

        <div v-else-if="tab === 'estimates'" class="space-y-6">
            <p class="text-sm text-slate-500">Markup {{ defaults.markup_bps }} bps and contingency {{ defaults.contingency_bps }} bps come from project settings. Totals are calculated on the server. An approved estimate stays locked; the next line starts a new version.</p>
            <article v-for="version in estimates" :key="version.ulid" class="rounded-xl bg-white p-4 shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="font-semibold">Version {{ version.version }}</h2>
                    <Badge>{{ version.locked ? 'Approved' : 'Draft' }}</Badge>
                </div>
                <p v-if="version.approved_by_name" class="mt-1 text-sm text-slate-500">Approved by {{ version.approved_by_name }} on {{ version.approved_at }}</p>
                <table class="mt-3 w-full text-sm">
                    <thead class="text-left text-[10px] uppercase tracking-[0.5px] text-brand/60">
                        <tr><th>Category</th><th>Description</th><th>Qty</th><th>Cost</th><th>Price</th><th>Markup</th><th>Total</th></tr>
                    </thead>
                    <tbody>
                        <tr v-for="line in version.lines" :key="line.description" class="border-t border-brand/10">
                            <td class="py-2">{{ line.category }}</td>
                            <td>{{ line.description }}</td>
                            <td>{{ line.quantity }}</td>
                            <td>{{ money(line.unit_cost_cents) }}</td>
                            <td>{{ money(line.unit_price_cents) }}</td>
                            <td>{{ line.markup_bps }}</td>
                            <td>{{ money(line.line_total_cents) }}</td>
                        </tr>
                    </tbody>
                </table>
                <p class="mt-2 text-sm">Subtotal {{ money(version.subtotal_cents) }} · Contingency {{ version.contingency_bps }} bps · Total {{ money(version.total_cents) }}</p>
                <form v-if="abilities.approve && !version.locked" class="mt-3 flex flex-wrap items-end gap-2" @submit.prevent="approval.post(`${base}/estimates/${version.ulid}/approve`)">
                    <Input id="approved_by_name" v-model="approval.approved_by_name" label="Approved by" :error="approval.errors.approved_by_name" />
                    <Button type="submit" :disabled="approval.processing">Approve baseline</Button>
                </form>
            </article>
            <form v-if="abilities.estimate" class="max-w-xl space-y-3" @submit.prevent="estimate.post(`${base}/estimates`)">
                <h2 class="font-semibold">Add a line</h2>
                <FormErrors :errors="estimate.errors" />
                <Select id="estimate_category" v-model="estimate.category" label="Category" :options="categoryOptions" :error="estimate.errors.category" />
                <Input id="estimate_description" v-model="estimate.description" label="Description" :error="estimate.errors.description" />
                <Input id="estimate_quantity" v-model="estimate.quantity" label="Quantity" :error="estimate.errors.quantity" />
                <Input id="estimate_unit_cost" v-model="estimate.unit_cost" label="Unit cost" :error="estimate.errors.unit_cost" />
                <Input id="estimate_unit_price" v-model="estimate.unit_price" label="Unit price" :error="estimate.errors.unit_price" />
                <Button type="submit" :disabled="estimate.processing">Save line</Button>
            </form>
        </div>

        <div v-else-if="tab === 'phases'" class="space-y-6">
            <article v-for="row in phases" :key="row.ulid" class="rounded-xl bg-white p-4 text-sm shadow-sm">
                <h2 class="font-semibold">{{ row.sequence }}. {{ row.name }}</h2>
                <p>{{ row.planned_start || '—' }} to {{ row.planned_end || '—' }} · {{ money(row.planned_amount_cents) }} · {{ row.status }} · {{ row.completion_percent }}%</p>
            </article>
            <article v-for="row in milestones" :key="row.ulid" class="rounded-xl bg-white p-4 text-sm shadow-sm">
                <h2 class="font-semibold">{{ row.name }} <Badge v-if="row.billing_milestone">Billing</Badge></h2>
                <p>{{ row.planned_on || '—' }} · {{ money(row.planned_amount_cents) }} · {{ row.status }} · {{ row.completion_percent }}%</p>
            </article>
            <form v-if="abilities.update" class="max-w-xl space-y-3" @submit.prevent="phase.post(`${base}/phases`)">
                <h2 class="font-semibold">Add a phase</h2>
                <FormErrors :errors="phase.errors" />
                <Input id="phase_name" v-model="phase.name" label="Name" :error="phase.errors.name" />
                <Input id="phase_sequence" v-model.number="phase.sequence" type="number" label="Sequence" :error="phase.errors.sequence" />
                <Input id="phase_start" v-model="phase.planned_start" type="date" label="Planned start" :error="phase.errors.planned_start" />
                <Input id="phase_end" v-model="phase.planned_end" type="date" label="Planned end" :error="phase.errors.planned_end" />
                <Input id="phase_amount" v-model="phase.amount" label="Planned amount" :error="phase.errors.amount" />
                <Select id="phase_status" v-model="phase.status" label="Status" :options="[{ value: 'planned', label: 'Planned' }, { value: 'in_progress', label: 'In progress' }, { value: 'completed', label: 'Completed' }]" :error="phase.errors.status" />
                <Input id="phase_percent" v-model.number="phase.completion_percent" type="number" label="Completion percent" :error="phase.errors.completion_percent" />
                <Button type="submit" :disabled="phase.processing">Add phase</Button>
            </form>
            <form v-if="abilities.update" class="max-w-xl space-y-3" @submit.prevent="milestone.post(`${base}/milestones`)">
                <h2 class="font-semibold">Add a milestone</h2>
                <FormErrors :errors="milestone.errors" />
                <Input id="milestone_name" v-model="milestone.name" label="Name" :error="milestone.errors.name" />
                <Select id="milestone_phase" v-model="milestone.phase_ulid" label="Phase" :options="phaseOptions" :error="milestone.errors.phase_ulid" />
                <Input id="milestone_sequence" v-model.number="milestone.sequence" type="number" label="Sequence" :error="milestone.errors.sequence" />
                <Input id="milestone_on" v-model="milestone.planned_on" type="date" label="Planned date" :error="milestone.errors.planned_on" />
                <Input id="milestone_amount" v-model="milestone.amount" label="Planned amount" :error="milestone.errors.amount" />
                <Select id="milestone_status" v-model="milestone.status" label="Status" :options="[{ value: 'planned', label: 'Planned' }, { value: 'in_progress', label: 'In progress' }, { value: 'completed', label: 'Completed' }]" :error="milestone.errors.status" />
                <Input id="milestone_percent" v-model.number="milestone.completion_percent" type="number" label="Completion percent" :error="milestone.errors.completion_percent" />
                <label class="flex items-center gap-2 text-sm"><input v-model="milestone.billing_milestone" type="checkbox"> Billing milestone</label>
                <Button type="submit" :disabled="milestone.processing">Add milestone</Button>
            </form>
        </div>

        <div v-else-if="tab === 'costs'" class="space-y-6">
            <article v-for="row in costs" :key="row.ulid" class="rounded-xl bg-white p-4 text-sm shadow-sm">
                <h2 class="font-semibold">{{ row.description }}</h2>
                <p>{{ row.category }} · {{ row.quantity }} × {{ money(row.unit_cost_cents) }} · {{ money(row.total_cents) }} · {{ row.phase || 'No phase' }} · {{ row.spent_on }}</p>
            </article>
            <form v-if="abilities.cost && abilities.linked_job" @submit.prevent="router.post(`${base}/costs/import`)"><Button type="submit">Pull job costs</Button></form>
            <form v-if="abilities.cost" class="max-w-xl space-y-3" @submit.prevent="cost.post(`${base}/costs`)">
                <h2 class="font-semibold">Add a cost</h2>
                <FormErrors :errors="cost.errors" />
                <Select id="cost_category" v-model="cost.category" label="Category" :options="categoryOptions" :error="cost.errors.category" />
                <Input id="cost_description" v-model="cost.description" label="Description" :error="cost.errors.description" />
                <Input id="cost_quantity" v-model="cost.quantity" label="Quantity" :error="cost.errors.quantity" />
                <Input id="cost_unit" v-model="cost.unit_cost" label="Unit cost" :error="cost.errors.unit_cost" />
                <Input id="cost_spent" v-model="cost.spent_on" type="date" label="Spent on" :error="cost.errors.spent_on" />
                <Select id="cost_phase" v-model="cost.phase_ulid" label="Phase" :options="phaseOptions" :error="cost.errors.phase_ulid" />
                <Button type="submit" :disabled="cost.processing">Add cost</Button>
            </form>
        </div>

        <div v-else-if="tab === 'changes'" class="space-y-6">
            <p class="text-sm text-slate-500">Approval writes an adjustment. The baseline stays as it was.</p>
            <article v-for="row in change_orders" :key="row.ulid" class="rounded-xl bg-white p-4 text-sm shadow-sm">
                <h2 class="font-semibold">{{ row.number }} · {{ row.status }}</h2>
                <p>{{ row.description }} · {{ money(row.amount_delta_cents) }}</p>
                <p v-if="row.approved_by_name">Approved by {{ row.approved_by_name }}</p>
                <div class="mt-2 flex flex-wrap gap-2">
                    <form v-if="abilities.change && row.status === 'draft'" @submit.prevent="router.post(`${base}/change-orders/${row.ulid}/submit`)"><Button type="submit">Submit</Button></form>
                    <form v-if="abilities.approve_change && (row.status === 'draft' || row.status === 'submitted')" class="flex flex-wrap items-end gap-2" @submit.prevent="changeApproval.post(`${base}/change-orders/${row.ulid}/approve`)">
                        <Input id="change_approved_by" v-model="changeApproval.approved_by_name" label="Approved by" :error="changeApproval.errors.approved_by_name" />
                        <Button type="submit" :disabled="changeApproval.processing">Approve</Button>
                    </form>
                    <form v-if="abilities.approve_change && (row.status === 'draft' || row.status === 'submitted')" @submit.prevent="router.post(`${base}/change-orders/${row.ulid}/reject`)"><Button type="submit" variant="danger">Reject</Button></form>
                </div>
            </article>
            <article v-for="row in adjustments" :key="row.reason" class="text-sm">Adjustment {{ row.reason }}: {{ money(row.amount_delta_cents) }} · budget {{ money(row.budget_after_cents) }}</article>
            <form v-if="abilities.change" class="max-w-xl space-y-3" @submit.prevent="change.post(`${base}/change-orders`)">
                <h2 class="font-semibold">Draft a change order</h2>
                <FormErrors :errors="change.errors" />
                <Textarea id="change_description" v-model="change.description" label="Description" :error="change.errors.description" />
                <Input id="change_amount" v-model="change.amount" label="Amount" :error="change.errors.amount" />
                <Button type="submit" :disabled="change.processing">Save draft</Button>
            </form>
        </div>

        <div v-else-if="tab === 'deposits'" class="space-y-6">
            <p class="text-sm">Available to apply: {{ money(deposit_balance_cents) }}</p>
            <article v-for="row in deposits" :key="row.ulid" class="rounded-xl bg-white p-4 text-sm shadow-sm">
                <h2 class="font-semibold">{{ money(row.amount_cents) }} · {{ row.status }}</h2>
                <p>{{ row.refundable ? 'Refundable' : 'Not refundable' }}<span v-if="row.method"> · {{ row.method }}</span><span v-if="row.reference"> · {{ row.reference }}</span><span v-if="row.applied"> · Applied</span></p>
                <form v-if="abilities.deposit && row.status === 'requested'" class="mt-2 flex flex-wrap items-end gap-2" @submit.prevent="receipt.post(`${base}/deposits/${row.ulid}/receive`)">
                    <Select id="deposit_method" v-model="receipt.method" label="Method" :options="[{ value: 'cash', label: 'Cash' }, { value: 'check', label: 'Check' }, { value: 'card', label: 'Card' }, { value: 'transfer', label: 'Transfer' }, { value: 'other', label: 'Other' }]" :error="receipt.errors.method" />
                    <Input id="deposit_reference" v-model="receipt.reference" label="Reference" :error="receipt.errors.reference" />
                    <Button type="submit" :disabled="receipt.processing">Mark received</Button>
                </form>
            </article>
            <form v-if="abilities.deposit" class="max-w-xl space-y-3" @submit.prevent="deposit.post(`${base}/deposits`)">
                <h2 class="font-semibold">Request a deposit</h2>
                <FormErrors :errors="deposit.errors" />
                <Input id="deposit_amount" v-model="deposit.amount" label="Amount" :error="deposit.errors.amount" />
                <label class="flex items-center gap-2 text-sm"><input v-model="deposit.refundable" type="checkbox"> Refundable</label>
                <Button type="submit" :disabled="deposit.processing">Request deposit</Button>
            </form>
        </div>

        <div v-else-if="tab === 'invoices'" class="space-y-6">
            <p class="text-sm">Billed so far {{ money(project.billed_cents) }} of {{ money(project.current_budget_cents) }}. Retainage is {{ defaults.retainage_bps }} basis points. Received deposits are applied as credits. The PDF uses the invoice page.</p>
            <article v-for="row in invoices" :key="row.ulid" class="rounded-xl bg-white p-4 text-sm shadow-sm">
                <h2 class="font-semibold">{{ row.number }} · {{ row.type }} · {{ row.status }}</h2>
                <p>{{ money(row.total_cents) }}</p>
                <div class="mt-2 flex gap-3">
                    <Link class="font-semibold text-brand" :href="`/app/invoices/${row.ulid}`">Open</Link>
                    <Link class="font-semibold text-brand" :href="`/app/invoices/${row.ulid}/pdf`">PDF</Link>
                    <form v-if="abilities.send && row.status === 'draft'" @submit.prevent="router.post(`${base}/invoices/${row.ulid}/send`)"><Button type="submit">Send</Button></form>
                </div>
            </article>
            <form v-if="abilities.invoice" class="max-w-xl space-y-3" @submit.prevent="invoice.post(`${base}/invoices`)">
                <h2 class="font-semibold">Bill progress</h2>
                <FormErrors :errors="invoice.errors" />
                <Select id="invoice_type" v-model="invoice.type" label="Type" :options="[{ value: 'deposit', label: 'Deposit' }, { value: 'progress', label: 'Progress' }, { value: 'final', label: 'Final' }]" :error="invoice.errors.type" />
                <Select id="invoice_milestone" v-model="invoice.milestone_ulid" label="Milestone" :options="milestoneOptions" :error="invoice.errors.milestone_ulid" />
                <Input id="invoice_amount" v-model="invoice.amount" label="Amount" :error="invoice.errors.amount" />
                <Button type="submit" :disabled="invoice.processing">Create invoice</Button>
            </form>
        </div>

        <div v-else-if="tab === 'profit' && profitability" class="space-y-4">
            <dl class="grid gap-3 text-sm sm:grid-cols-4">
                <div><dt class="text-slate-500">Contract or billed</dt><dd>{{ money(profitability.value_cents) }}</dd></div>
                <div><dt class="text-slate-500">Actual cost</dt><dd>{{ money(profitability.cost_cents) }}</dd></div>
                <div><dt class="text-slate-500">Margin</dt><dd>{{ percent(profitability.margin_percent) }}</dd></div>
                <div><dt class="text-slate-500">Over budget</dt><dd>{{ profitability.over_budget ? 'Yes' : 'No' }}</dd></div>
            </dl>
            <p class="text-sm text-slate-500">Margin uses the contract or billed amount. Over budget compares actual cost with the current budget of {{ money(project.current_budget_cents) }} plus {{ defaults.over_budget_percent }} percent. Cost that lands exactly on that line is not over.</p>
            <article v-for="row in phases_profit" :key="row.ulid" class="rounded-xl bg-white p-4 text-sm shadow-sm">
                <h2 class="font-semibold">{{ row.name }}</h2>
                <p>Planned {{ money(row.planned_cents) }} · Actual {{ money(row.cost_cents) }} · Margin {{ percent(row.margin_percent) }}</p>
            </article>
        </div>

        <div v-else class="space-y-3">
            <p v-if="history.length === 0" class="text-sm text-slate-500">No history yet.</p>
            <article v-for="row in history" :key="`${row.at}-${row.description}`" class="text-sm">
                <p>{{ row.description }}</p>
                <p class="text-slate-500">{{ row.at }}</p>
            </article>
        </div>
    </SectionError>
</template>
