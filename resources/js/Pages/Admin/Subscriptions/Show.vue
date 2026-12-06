<script lang="ts">
import AdminLayout from '@/Layouts/AdminLayout.vue';

export default { layout: AdminLayout };
</script>

<script setup lang="ts">
import Button from '@/Components/ui/Button.vue';
import Input from '@/Components/ui/Input.vue';
import { Deferred, Head, useForm } from '@inertiajs/vue3';

const props = defineProps<{
    company: { ulid: string; name: string };
    subscription: {
        ulid: string;
        status: string;
        plan: string | null;
        price_per_seat_cents: number;
        price: string;
        currency: string;
        interval: string;
        seat_limit: number | null;
        trial_ends_at: string | null;
        trial_ends_on: string;
        period_end: string | null;
        renews_on: string;
        grace_ends_at: string | null;
        grace_ends_on: string;
    } | null;
    invoices?: Array<{ ulid: string; number: string; status: string; total_cents: number; total: string; due_at: string | null; due_on: string }>;
    plans: Array<{ ulid: string; name: string }>;
    allowed_statuses: Array<{ value: string; label: string }>;
}>();

const plan = useForm({ plan_ulid: props.plans[0]?.ulid ?? '', reason: '' });
const trial = useForm({ days: 7, reason: '' });
const status = useForm({
    status: '',
    reason: '',
    trial_ends_at: '',
});

const reactivate = useForm({ status: 'active', reason: '', trial_ends_at: '' });
const seats = useForm({ seat_limit: props.subscription?.seat_limit, reason: '' });
const payment = useForm({ invoice_ulid: '', amount: '', method: 'check', reference: '', reason: '' });
const voidForm = useForm({ invoice_ulid: '', reason: '' });
</script>

<template>
    <Head :title="company.name" />
    <h1 class="text-2xl font-semibold">{{ company.name }}</h1>
    <p v-if="subscription" class="mt-2 break-words text-sm text-muted">
        {{ subscription.plan }} · {{ subscription.status }} · {{ subscription.price }} / seat · {{ subscription.interval }}
        <span v-if="subscription.renews_on !== 'n/a'"> · renews {{ subscription.renews_on }}</span>
    </p>
    <p v-else class="mt-2 text-sm">No subscription yet.</p>
    <div v-if="subscription" class="mt-6 grid gap-6 lg:grid-cols-2">
        <form class="space-y-3 rounded-xl bg-surface p-4 ring-1 ring-line" @submit.prevent="plan.post(`/admin/subscriptions/${company.ulid}/plan`)">
            <h2 class="font-semibold">Change plan</h2>
            <select v-model="plan.plan_ulid" class="w-full rounded-lg border border-line px-3 py-2 text-sm">
                <option v-for="item in plans" :key="item.ulid" :value="item.ulid">{{ item.name }}</option>
            </select>
            <Input id="plan_reason" v-model="plan.reason" label="Reason" :error="plan.errors.reason" />
            <Button type="submit" :disabled="plan.processing">Save plan</Button>
        </form>
        <form class="space-y-3 rounded-xl bg-surface p-4 ring-1 ring-line" @submit.prevent="trial.post(`/admin/subscriptions/${company.ulid}/trial`)">
            <h2 class="font-semibold">Extend trial</h2>
            <Input id="trial_days" v-model="trial.days" type="number" label="Days" :error="trial.errors.days" />
            <Input id="trial_reason" v-model="trial.reason" label="Reason" :error="trial.errors.reason" />
            <Button type="submit" :disabled="trial.processing">Extend</Button>
        </form>
        <form class="space-y-3 rounded-xl bg-surface p-4 ring-1 ring-line" @submit.prevent="status.post(`/admin/subscriptions/${company.ulid}/status`)">
            <h2 class="font-semibold">Status</h2>
            <p class="text-sm text-muted">Current status: {{ subscription.status }}</p>
            <select v-model="status.status" class="w-full rounded-lg border border-line px-3 py-2 text-sm" :disabled="allowed_statuses.length === 0">
                <option value="">Select a new status</option>
                <option v-for="item in allowed_statuses" :key="item.value" :value="item.value">{{ item.label }}</option>
            </select>
            <p v-if="allowed_statuses.length === 0" class="text-sm text-muted">No further status changes are available from this status. A canceled subscription uses Reactivate.</p>
            <Input v-if="status.status === 'trialing'" id="status_trial_ends_at" v-model="status.trial_ends_at" type="date" label="Trial ends" :error="status.errors.trial_ends_at" />
            <p v-if="status.errors.status" class="text-sm text-red-700">{{ status.errors.status }}</p>
            <Input id="status_reason" v-model="status.reason" label="Reason" :error="status.errors.reason" />
            <Button type="submit" :disabled="status.processing || status.status === ''">Update status</Button>
        </form>
        <form v-if="subscription.status === 'canceled'" class="space-y-3 rounded-xl bg-surface p-4 ring-1 ring-line" @submit.prevent="reactivate.post(`/admin/subscriptions/${company.ulid}/reactivate`)">
            <h2 class="font-semibold">Reactivate</h2>
            <select v-model="reactivate.status" class="w-full rounded-lg border border-line px-3 py-2 text-sm">
                <option value="active">active</option>
                <option value="trialing">trialing</option>
            </select>
            <Input v-if="reactivate.status === 'trialing'" id="reactivate_trial_ends_at" v-model="reactivate.trial_ends_at" type="date" label="Trial ends" :error="reactivate.errors.trial_ends_at" />
            <p v-if="reactivate.errors.status" class="text-sm text-red-700">{{ reactivate.errors.status }}</p>
            <Input id="reactivate_reason" v-model="reactivate.reason" label="Reason" :error="reactivate.errors.reason" />
            <Button type="submit" :disabled="reactivate.processing">Reactivate</Button>
        </form>
        <form class="space-y-3 rounded-xl bg-surface p-4 ring-1 ring-line" @submit.prevent="seats.post(`/admin/subscriptions/${company.ulid}/seats`)">
            <h2 class="font-semibold">Seat limit override</h2>
            <Input id="seat_limit" v-model="seats.seat_limit" type="number" label="Seat limit" :error="seats.errors.seat_limit" />
            <Input id="seat_reason" v-model="seats.reason" label="Reason" :error="seats.errors.reason" />
            <Button type="submit" :disabled="seats.processing">Save limit</Button>
        </form>
    </div>
    <Deferred data="invoices">
        <template #fallback>
            <p class="mt-8 text-sm text-muted">Loading invoices…</p>
        </template>
        <div class="mt-8">
            <h2 class="font-semibold">Invoices</h2>
            <p v-if="!invoices?.length" class="mt-2 text-sm text-muted">No invoices yet.</p>
            <form v-for="invoice in invoices" :key="invoice.ulid" class="mt-3 flex flex-wrap items-end gap-3 rounded-lg bg-surface p-3 ring-1 ring-line" @submit.prevent="payment.invoice_ulid = invoice.ulid; payment.post(`/admin/subscriptions/${company.ulid}/payments`)">
                <div>
                    <p class="font-semibold">{{ invoice.number }}</p>
                    <p class="text-xs text-muted">{{ invoice.status }} · {{ invoice.total }} · due {{ invoice.due_on }}</p>
                </div>
                <Input id="amount" v-model="payment.amount" :label="`Amount (${(subscription?.currency ?? 'USD').toUpperCase()})`" placeholder="49.00" :error="payment.errors.amount" />
                <Input id="method" v-model="payment.method" label="Method" :error="payment.errors.method" />
                <Input id="reference" v-model="payment.reference" label="Reference" :error="payment.errors.reference" />
                <Input id="payment_reason" v-model="payment.reason" label="Reason" :error="payment.errors.reason" />
                <Button type="submit" :disabled="payment.processing">Record payment</Button>
                <Button type="button" variant="danger" :disabled="voidForm.processing" @click="voidForm.invoice_ulid = invoice.ulid; voidForm.reason = payment.reason; voidForm.post(`/admin/subscriptions/${company.ulid}/void`)">Void</Button>
            </form>
        </div>
    </Deferred>
</template>
