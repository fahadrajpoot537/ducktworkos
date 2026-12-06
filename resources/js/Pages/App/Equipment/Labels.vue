<script lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue';

export default { layout: AppLayout };
</script>

<script setup lang="ts">
import { Head } from '@inertiajs/vue3';

function printLabels(): void {
    window.print();
}

defineProps<{
    labels: Array<{
        ulid: string;
        unit_tag: string | null;
        manufacturer: string;
        model: string | null;
        customer: string | null;
        location: string | null;
        code: string;
    }>;
}>();
</script>

<template>
    <Head title="QR labels" />
    <div class="mb-4 flex items-center justify-between print:hidden">
        <h1 class="text-2xl font-semibold text-ink">QR labels</h1>
        <button type="button" class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white" @click="printLabels">Print</button>
    </div>
    <p v-if="labels.length === 0" class="text-sm text-muted">Choose units from the equipment list.</p>
    <div class="grid gap-4 sm:grid-cols-2">
        <article v-for="label in labels" :key="label.ulid" class="flex gap-3 rounded-xl bg-white p-4 text-black ring-1 ring-line">
            <img :src="`/app/equipment/${label.ulid}/qr`" alt="" class="h-24 w-24" width="96" height="96">
            <div>
                <p class="text-lg font-semibold">{{ label.unit_tag || label.manufacturer }}</p>
                <p class="text-sm">{{ label.customer }}</p>
                <p class="text-sm">{{ label.location }}</p>
                <p class="font-mono text-xs">{{ label.code }}</p>
            </div>
        </article>
    </div>
</template>

<style>
@media print {
    aside, header, .print\:hidden { display: none !important; }
    main { overflow: visible !important; }
}
</style>
