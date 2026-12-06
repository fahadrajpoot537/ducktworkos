<script lang="ts">
import AdminLayout from '@/Layouts/AdminLayout.vue';

export default { layout: AdminLayout };
</script>

<script setup lang="ts">
import Button from '@/Components/ui/Button.vue';
import Input from '@/Components/ui/Input.vue';
import { Head, router } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import type { Paginated } from '@/types';

const props = defineProps<{
    entries: Paginated<{ event: string | null; description: string; created_at: string | null }>;
    filters: { event: string; from: string; to: string };
}>();

const event = ref(props.filters.event);
const from = ref(props.filters.from);
const to = ref(props.filters.to);
let timer = 0;

watch([event, from, to], () => {
    window.clearTimeout(timer);
    timer = window.setTimeout(() => {
        router.get('/admin/audit', { event: event.value, from: from.value, to: to.value }, {
            preserveState: true,
            replace: true,
            only: ['entries', 'filters'],
        });
    }, 250);
});
</script>

<template>
    <Head title="Audit log" />
    <h1 class="text-2xl font-semibold text-ink">Audit log</h1>
    <p class="mt-1 max-w-2xl text-sm text-muted">Platform and company actions, newest first.</p>
    <div class="mt-6 grid gap-4 sm:grid-cols-3">
        <Input id="event" v-model="event" label="Action" />
        <Input id="from" v-model="from" label="From" type="date" />
        <Input id="to" v-model="to" label="To" type="date" />
    </div>
    <ul class="mt-6 divide-y divide-line rounded-xl bg-surface ring-1 ring-line">
        <li v-if="entries.data.length === 0" class="px-4 py-8 text-sm text-muted">No matching activity.</li>
        <li v-for="(entry, index) in entries.data" :key="index" class="px-4 py-3 text-sm">
            <p class="break-words font-medium text-ink">{{ entry.description }}</p>
            <p class="break-words text-muted">{{ entry.event }} · {{ entry.created_at }}</p>
        </li>
    </ul>
    <div class="mt-4 flex gap-2">
        <Button v-if="entries.prev_page_url" variant="ghost" @click="router.get(entries.prev_page_url, {}, { only: ['entries', 'filters'] })">Previous</Button>
        <Button v-if="entries.next_page_url" variant="ghost" @click="router.get(entries.next_page_url, {}, { only: ['entries', 'filters'] })">Next</Button>
    </div>
</template>
