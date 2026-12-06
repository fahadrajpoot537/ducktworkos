<script lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue';

export default { layout: AppLayout };
</script>

<script setup lang="ts">
import Button from '@/Components/ui/Button.vue';
import { Deferred, Head, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps<{
    subscription: {
        status: string;
        plan: string | null;
        currency: string;
        interval: string;
        price_per_seat_cents: number;
        amount: string;
        trial_ends_at: string | null;
        trial_ends_on: string;
        period_end: string | null;
        renews_on: string;
        grace_ends_at: string | null;
        grace_ends_on: string;
        seats: { active: number; billable: number; total_cents: number; cap: number | null } | null;
    } | null;
    plans: Array<{ ulid: string; name: string; price_per_seat_cents: number; price: string; currency: string; interval: string; min_seats: number }>;
    invoices?: Array<{ ulid: string; number: string; status: string; total_cents: number; total: string; seats_billed: number; period_start: string; period_end: string; period_start_on: string; period_end_on: string; due_at: string | null; due_on: string }>;
    suspended: boolean;
    suspension_message?: string | null;
    support_email: string | null;
    amount_due_cents: number;
    amount_due: string;
    overdue_invoices: Array<{ ulid: string; number: string; status: string; total_cents: number; total: string; due_at: string | null; due_on: string }>;
}>();

const can = computed(() => usePage().props.auth.can);
const request = useForm({ plan_ulid: props.plans[0]?.ulid ?? '', note: '' });
const used = computed(() => props.subscription?.seats?.active ?? 0);
const cap = computed(() => props.subscription?.seats?.cap);
const ratio = computed(() => {
    if (cap.value === null || cap.value === undefined || cap.value === 0) {
        return used.value > 0 ? 100 : 0;
    }

    return Math.min(100, Math.round((used.value / cap.value) * 100));
});
</script>

<template>
    <Head title="Billing" />
    <h1 class="text-2xl font-semibold text-[#0b1b4a]">Billing</h1>
    <span class="mt-1 block h-1 w-10 rounded-full bg-[#FCCA14]" />
    <section v-if="suspended" class="mt-5 rounded-2xl bg-red-700 p-5 text-white">
        <p class="text-lg font-semibold">{{ suspension_message || 'Your account is suspended due to billing' }}</p>
        <p class="mt-2 text-sm">Amount due: {{ amount_due }}</p>
        <ul v-if="overdue_invoices.length" class="mt-3 space-y-1 text-sm">
            <li v-for="invoice in overdue_invoices" :key="invoice.ulid">{{ invoice.number }} · {{ invoice.status }} · {{ invoice.total }} · due {{ invoice.due_on }}</li>
        </ul>
        <p v-else class="mt-3 text-sm">No open invoices are on file.</p>
        <p class="mt-4 text-sm">Contact support<span v-if="support_email"> at {{ support_email }}</span>.</p>
    </section>
    <div class="mt-5 grid gap-4 lg:grid-cols-[minmax(0,1.4fr)_minmax(16rem,1fr)]">
        <section v-if="subscription" class="rounded-2xl bg-[#011441] p-5 text-white sm:p-6">
            <p class="text-sm text-white/70">{{ subscription.plan }} · {{ subscription.status }} · {{ subscription.interval }}</p>
            <p class="mt-3 text-2xl font-semibold sm:text-3xl">{{ subscription.amount }} this period</p>
            <p v-if="subscription.status === 'trialing'" class="mt-2 text-sm text-white/70">Trial ends {{ subscription.trial_ends_on }}</p>
            <p v-else-if="subscription.status === 'grace'" class="mt-2 text-sm text-white/70">Grace ends {{ subscription.grace_ends_on }}</p>
            <p v-else class="mt-2 text-sm text-white/70">Renews {{ subscription.renews_on }}</p>
            <div class="mt-6">
                <div class="flex justify-between text-xs text-white/80">
                    <span>{{ used }} active seats</span>
                    <span>{{ cap === null || cap === undefined ? 'No cap' : `${used} / ${cap}` }}</span>
                </div>
                <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-white/20">
                    <div class="h-full bg-white" :class="ratio >= 90 ? 'bg-[#FCCA14]' : ''" :style="{ width: `${ratio}%` }" />
                </div>
                <p v-if="!suspended && cap !== null && cap !== undefined && used >= cap - 1" class="mt-2 text-sm text-[#FCCA14]">You are close to the seat limit. Request a higher plan before adding another technician.</p>
            </div>
        </section>
        <p v-else class="rounded-2xl bg-white p-5 text-sm shadow-sm ring-1 ring-slate-100">This workspace does not have a subscription yet.</p>
        <form v-if="!suspended && can.includes('subscription.manage-billing')" class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-100" @submit.prevent="request.post('/app/settings/billing/plan')">
            <h2 class="text-lg font-semibold text-[#0b1b4a]">Request a plan</h2>
            <select v-model="request.plan_ulid" class="mt-4 w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm">
                <option v-for="plan in plans" :key="plan.ulid" :value="plan.ulid">{{ plan.name }} · {{ plan.price }} / seat</option>
            </select>
            <Button class="mt-4 w-full rounded-xl" type="submit" :disabled="request.processing">Request change</Button>
        </form>
    </div>
    <Deferred data="invoices">
        <template #fallback><p class="mt-8 text-sm text-slate-500">Loading invoices…</p></template>
        <div class="mt-8">
            <h2 class="font-semibold text-[#0b1b4a]">Invoices</h2>
            <p v-if="!invoices?.length" class="mt-3 rounded-2xl bg-white px-4 py-6 text-sm text-slate-500 shadow-sm ring-1 ring-slate-100">No invoices yet.</p>
            <ul v-else class="mt-3 divide-y divide-slate-100 overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-100">
                <li v-for="invoice in invoices" :key="invoice.ulid" class="flex flex-col gap-1 px-4 py-3 text-sm sm:flex-row sm:items-center sm:justify-between">
                    <span>{{ invoice.number }} · {{ invoice.seats_billed }} seats · {{ invoice.period_start_on }} to {{ invoice.period_end_on }}</span>
                    <span class="font-medium">{{ invoice.status }} · {{ invoice.total }}</span>
                </li>
            </ul>
        </div>
    </Deferred>
</template>
