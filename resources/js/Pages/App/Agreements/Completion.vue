<script lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue';

export default { layout: AppLayout };
</script>

<script setup lang="ts">
import Button from '@/Components/ui/Button.vue';
import SectionError from '@/Components/ui/SectionError.vue';
import { Head, Link } from '@inertiajs/vue3';

const props = defineProps<{
    record: {
        agreement: string; due_date: string; unit: string; status_label: string; summary: string | null;
        checklist: Array<{ label: string; result: string }>;
        photos: Array<{ name: string; image: string | null }>;
        signature: { name: string; image: string | null } | null;
        pdf_url: string;
    };
}>();
</script>

<template>
    <Head :title="`Visit ${record.due_date}`" />
    <div class="no-print flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-slate"><Link class="font-semibold text-brand" href="/app/agreements">Agreements</Link></p>
        <a v-if="record.summary" :href="record.pdf_url"><Button>Print PDF</Button></a>
    </div>
    <SectionError class="completion-record mt-4 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-100">
        <h1 class="text-2xl font-semibold text-ink">Visit completion</h1>
        <p class="mt-2 text-sm">Agreement {{ record.agreement }} · Due {{ record.due_date }} · {{ record.unit }} · {{ record.status_label }}</p>
        <p v-if="record.summary === null" class="mt-4 text-sm text-slate">This visit has no completion record yet.</p>
        <template v-else>
            <h2 class="mt-4 text-lg font-semibold">Summary</h2>
            <p class="mt-1 text-sm">{{ record.summary }}</p>
            <h2 class="mt-4 text-lg font-semibold">Checklist</h2>
            <p v-if="record.checklist.length === 0" class="text-sm text-slate">No checklist answers.</p>
            <ul v-else class="mt-1 text-sm">
                <li v-for="item in record.checklist" :key="item.label">{{ item.label }}: {{ item.result }}</li>
            </ul>
            <h2 class="mt-4 text-lg font-semibold">Photos</h2>
            <p v-if="record.photos.length === 0" class="text-sm text-slate">No photos.</p>
            <ul v-else class="text-sm"><li v-for="photo in record.photos" :key="photo.name">{{ photo.name }}</li></ul>
            <h2 class="mt-4 text-lg font-semibold">Signature</h2>
            <p class="text-sm">{{ record.signature?.name ?? 'No signature.' }}</p>
        </template>
    </SectionError>
</template>

<style>
@media print {
    aside, nav, header, .no-print { display: none !important; }
    .completion-record { box-shadow: none !important; }
}
</style>
