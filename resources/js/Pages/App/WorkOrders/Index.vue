<script lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue';

export default { layout: AppLayout };
</script>

<script setup lang="ts">
import Button from '@/Components/ui/Button.vue';
import Input from '@/Components/ui/Input.vue';
import SectionError from '@/Components/ui/SectionError.vue';
import Select from '@/Components/ui/Select.vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import type { Paginated } from '@/types';

const props = defineProps<{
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
    filters: {
        search: string;
        status: string;
        customer: string;
        technician: string;
        type: string;
        priority: string;
        date_from: string;
        date_to: string;
        sort: string;
        direction: string;
    };
    statuses: string[];
    customers: { ulid: string; name: string }[];
    technicians: { ulid: string; name: string }[];
    types: { ulid: string; name: string }[];
    priorities: { ulid: string; name: string }[];
}>();

const can = computed(() => usePage().props.auth.can);
const loading = ref(false);
const filters = ref({ ...props.filters });

function apply(): void {
    loading.value = true;
    router.get('/app/work-orders', filters.value, {
        preserveState: true,
        replace: true,
        onFinish: () => {
            loading.value = false;
        },
    });
}

function label(status: string): string {
    return status.replaceAll('_', ' ').replace(/\b\w/g, (letter) => letter.toUpperCase());
}

function when(value: string | null): string {
    if (value === null || value === '') {
        return 'Unscheduled';
    }

    const date = new Date(value);

    if (Number.isNaN(date.getTime())) {
        return value;
    }

    return date.toLocaleString([], { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' });
}

function sort(column: string): void {
    filters.value.sort = column;
    filters.value.direction = filters.value.sort === column && filters.value.direction === 'asc' ? 'desc' : 'asc';
    apply();
}
</script>

<template>
    <Head title="Work orders" />
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-2xl font-semibold text-ink">Work orders</h1>
        <Link v-if="can.includes('work-orders.create')" href="/app/work-orders/create"><Button>New job</Button></Link>
    </div>
    <form class="mt-6 mb-16 grid gap-3 rounded-2xl bg-white p-4 shadow-sm sm:grid-cols-2 lg:grid-cols-4" @submit.prevent="apply">
        <Input id="search" v-model="filters.search" label="Search" />
        <Select id="filter_status" v-model="filters.status" label="Status" :options="[{ value: '', label: 'Any status' }, ...statuses.map((status) => ({ value: status, label: status.replaceAll('_', ' ') }))]" />
        <Select id="filter_technician" v-model="filters.technician" label="Technician" :options="[{ value: '', label: 'Any technician' }, ...technicians.map((row) => ({ value: row.ulid, label: row.name }))]" />
        <Select id="filter_customer" v-model="filters.customer" label="Customer" :options="[{ value: '', label: 'Any customer' }, ...customers.map((row) => ({ value: row.ulid, label: row.name }))]" />
        <Select id="filter_priority" v-model="filters.priority" label="Priority" :options="[{ value: '', label: 'Any priority' }, ...priorities.map((row) => ({ value: row.ulid, label: row.name }))]" />
        <Select id="filter_type" v-model="filters.type" label="Type" :options="[{ value: '', label: 'Any type' }, ...types.map((row) => ({ value: row.ulid, label: row.name }))]" />
        <Input id="date_from" v-model="filters.date_from" type="date" label="From" />
        <Input id="date_to" v-model="filters.date_to" type="date" label="To" />
        <div class="sm:col-span-2 lg:col-span-4"><Button type="submit" :disabled="loading">{{ loading ? 'Loading…' : 'Apply filters' }}</Button></div>
    </form>
    <SectionError class="mt-6">
        <div class="overflow-x-auto rounded-xl bg-white ring-1 ring-line">
            <table class="min-w-full text-sm">
                <thead>
                    <tr class="text-left text-slate">
                        <th class="px-4 py-3"><button type="button" @click="sort('number')">Number</button></th>
                        <th class="px-4 py-3"><button type="button" @click="sort('title')">Title</button></th>
                        <th class="px-4 py-3">Customer</th>
                        <th class="px-4 py-3"><button type="button" @click="sort('status')">Status</button></th>
                        <th class="px-4 py-3"><button type="button" @click="sort('scheduled_start_at')">Scheduled</button></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="order in orders.data" :key="order.ulid" class="border-t border-line">
                        <td class="px-4 py-3"><Link class="font-semibold text-brand" :href="`/app/work-orders/${order.ulid}`">{{ order.number }}</Link></td>
                        <td class="px-4 py-3">{{ order.title }}<p class="text-slate">{{ order.type }} · {{ order.priority }}</p></td>
                        <td class="px-4 py-3">{{ order.customer }}</td>
                        <td class="px-4 py-3">{{ label(order.status) }}</td>
                        <td class="px-4 py-3">{{ when(order.scheduled_start_at) }}</td>
                    </tr>
                    <tr v-if="orders.data.length === 0">
                        <td class="px-4 py-8 text-slate" colspan="5">No jobs match these filters.</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <div v-if="orders.last_page > 1" class="mt-4 flex gap-3 text-sm">
            <Link v-if="orders.prev_page_url" class="font-semibold text-brand" :href="orders.prev_page_url">Previous</Link>
            <span>Page {{ orders.current_page }} of {{ orders.last_page }}</span>
            <Link v-if="orders.next_page_url" class="font-semibold text-brand" :href="orders.next_page_url">Next</Link>
        </div>
    </SectionError>
</template>
