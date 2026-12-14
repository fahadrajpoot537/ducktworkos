<script lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue';

export default { layout: AppLayout };
</script>

<script setup lang="ts">
import Button from '@/Components/ui/Button.vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import type { Paginated } from '@/types';

defineProps<{
    orders: Paginated<{
        ulid: string;
        number: string;
        title: string;
        status: string;
        scheduled_start_at: string | null;
        customer: string | null;
        type: string | null;
        priority: string | null;
    }>;
    filters: { search: string; status: string; customer: string; sort: string; direction: string };
}>();

const can = computed(() => usePage().props.auth.can);
</script>

<template>
    <Head title="Jobs" />
    <div class="flex items-center justify-between">
        <h1 class="text-2xl font-semibold text-ink">Jobs</h1>
        <Link v-if="can.includes('work-orders.create')" href="/app/work-orders/create"><Button>New job</Button></Link>
    </div>
    <ul class="mt-6 divide-y divide-line rounded-xl bg-white ring-1 ring-line">
        <li v-for="order in orders.data" :key="order.ulid" class="flex items-center justify-between px-4 py-3">
            <div>
                <Link class="font-semibold text-brand" :href="`/app/work-orders/${order.ulid}`">{{ order.number }}</Link>
                <p class="text-sm text-slate">{{ order.title }} · {{ order.customer }}</p>
            </div>
            <span class="text-sm text-slate">{{ order.status }}</span>
        </li>
        <li v-if="orders.data.length === 0" class="px-4 py-6 text-sm text-slate">No jobs yet.</li>
    </ul>
</template>
