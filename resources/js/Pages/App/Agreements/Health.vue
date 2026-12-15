<script lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue';

export default { layout: AppLayout };
</script>

<script setup lang="ts">
import SectionError from '@/Components/ui/SectionError.vue';
import { Head } from '@inertiajs/vue3';

defineProps<{
    health: { scheduled: number; completed: number; completion_percent: number | null; contract_margin_percent: number | null; at_risk: number; value_cents: number; cost_cents: number };
}>();

function money(cents: number): string {
    return `$${Math.floor(cents / 100)}.${String(Math.abs(cents) % 100).padStart(2, '0')}`;
}
</script>

<template>
    <Head title="Agreement health" />
    <h1 class="text-2xl font-semibold text-ink">Agreement health</h1>
    <SectionError class="mt-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
        <div class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-100"><p class="text-sm text-slate">Scheduled visits</p><p class="text-2xl font-semibold">{{ health.scheduled }}</p></div>
        <div class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-100"><p class="text-sm text-slate">Completed visits</p><p class="text-2xl font-semibold">{{ health.completed }}</p></div>
        <div class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-100"><p class="text-sm text-slate">Completion</p><p class="text-2xl font-semibold">{{ health.completion_percent === null ? 'No visits' : `${health.completion_percent}%` }}</p></div>
        <div class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-100"><p class="text-sm text-slate">Contract margin</p><p class="text-2xl font-semibold">{{ health.contract_margin_percent === null ? 'No contract value' : `${health.contract_margin_percent.toFixed(1)}%` }}</p></div>
        <div class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-100"><p class="text-sm text-slate">At-risk renewals</p><p class="text-2xl font-semibold">{{ health.at_risk }}</p></div>
        <div class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-100"><p class="text-sm text-slate">Active contract value / cost</p><p class="text-2xl font-semibold">{{ money(health.value_cents) }} / {{ money(health.cost_cents) }}</p></div>
    </SectionError>
</template>
