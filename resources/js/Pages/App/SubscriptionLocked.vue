<script lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue';

export default { layout: AppLayout };
</script>

<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const page = usePage();
const lock = computed(() => page.props.subscription_lock);
const canRenew = computed(() => page.props.auth.can.includes('subscription.view') || page.props.auth.can.includes('subscription.manage-billing'));
const showBilling = computed(() => canRenew.value && lock.value.allowed_routes.includes('app.billing.show'));
</script>

<template>
    <Head title="Subscription" />
    <section class="rounded-xl bg-surface p-6 ring-1 ring-line">
        <h1 class="text-xl font-semibold">{{ lock.message }}</h1>
        <Link v-if="showBilling" href="/app/settings/billing" class="mt-4 inline-flex rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white">Open Billing</Link>
    </section>
</template>
