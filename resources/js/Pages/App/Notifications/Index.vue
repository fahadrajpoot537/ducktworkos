<script lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue';

export default { layout: AppLayout };
</script>

<script setup lang="ts">
import SectionError from '@/Components/ui/SectionError.vue';
import { Head, Link } from '@inertiajs/vue3';
import type { Paginated } from '@/types';

defineProps<{
    notifications: Paginated<{ kind: string; recipient: string | null; status: string; error: string | null; at: string | null }>;
    filters: { status: string };
}>();
</script>

<template>
    <Head title="Notifications" />
    <h1 class="inline-block border-b-4 border-accent pb-0.5 text-2xl font-bold text-brand">Notifications</h1>
    <p class="mt-1.5 text-xs text-brand/70">Job, quote, invoice, and agreement emails. Each row is one send.</p>
    <div class="mt-4 flex flex-wrap gap-1.5">
        <Link v-for="pill in ['all', 'sent', 'failed']" :key="pill" class="rounded-full px-2.5 py-1 text-[11px] capitalize" :class="filters.status === pill ? 'bg-brand font-semibold text-white' : 'border border-brand/15 font-medium text-brand'" :href="`/app/notifications?status=${pill}`">{{ pill }}</Link>
    </div>
    <SectionError class="mt-6">
        <div class="overflow-x-auto rounded-xl bg-white ring-1 ring-line">
            <table class="min-w-full text-sm">
                <thead>
                    <tr class="text-left text-slate">
                        <th class="px-4 py-3">Kind</th>
                        <th class="px-4 py-3">Recipient</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Error</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="row in notifications.data" :key="`${row.kind}-${row.at}`" class="border-t border-line">
                        <td class="px-4 py-3">{{ row.kind.replaceAll('_', ' ') }}</td>
                        <td class="px-4 py-3">{{ row.recipient ?? 'None' }}</td>
                        <td class="px-4 py-3">{{ row.status }}</td>
                        <td class="px-4 py-3">{{ row.error }}</td>
                    </tr>
                    <tr v-if="notifications.data.length === 0">
                        <td class="px-4 py-8 text-slate" colspan="4">No messages in this view.</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <div v-if="notifications.last_page > 1" class="mt-4 flex gap-3 text-sm">
            <Link v-if="notifications.prev_page_url" class="font-semibold text-brand" :href="notifications.prev_page_url">Previous</Link>
            <Link v-if="notifications.next_page_url" class="font-semibold text-brand" :href="notifications.next_page_url">Next</Link>
        </div>
    </SectionError>
</template>
