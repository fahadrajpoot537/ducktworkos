<script lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue';

export default { layout: AppLayout };
</script>

<script setup lang="ts">
import Button from '@/Components/ui/Button.vue';
import StatusBadge from '@/Components/ui/StatusBadge.vue';
import Input from '@/Components/ui/Input.vue';
import SectionError from '@/Components/ui/SectionError.vue';
import Select from '@/Components/ui/Select.vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps<{
    quote: {
        ulid: string;
        number: string;
        status: string;
        customer: string | null;
        subtotal_cents: number;
        tax_cents: number;
        total_cents: number;
        currency: string;
        valid_until: string | null;
        accepted_by_name: string | null;
        has_location: boolean;
        items: { description: string; quantity: string; unit_price_cents: number; line_total_cents: number }[];
    };
    types: { ulid: string; name: string }[];
    priorities: { ulid: string; name: string }[];
    locations: { ulid: string; name: string }[];
}>();

const can = computed(() => usePage().props.auth.can);
const editor = useForm({
    valid_until: props.quote.valid_until ?? '',
    lines: props.quote.items.map((item) => ({ description: item.description, quantity: item.quantity, unit_price_cents: item.unit_price_cents })),
});
const convert = useForm({ type_ulid: '', priority_ulid: '', location_ulid: '' });
const sendKey = ref(crypto.randomUUID());

function sendQuote(): void {
    router.post(`/app/quotes/${props.quote.ulid}/send`, { client_uuid: sendKey.value }, {
        onSuccess: () => {
            sendKey.value = crypto.randomUUID();
        },
    });
}

function money(cents: number): string {
    const abs = Math.abs(cents);
    return `$${Math.floor(abs / 100)}.${String(abs % 100).padStart(2, '0')}`;
}
</script>

<template>
    <Head :title="quote.number" />
    <Link class="text-sm font-semibold text-brand" href="/app/quotes">Quotes</Link>
    <h1 class="text-2xl font-semibold text-ink">{{ quote.number }}</h1>
    <p class="mt-2 flex flex-wrap items-center gap-2 text-slate">{{ quote.customer }} <StatusBadge :status="quote.status" /></p>
    <SectionError class="mt-6 space-y-6">
        <ul class="rounded-xl bg-white p-4 text-sm ring-1 ring-line">
            <li v-for="item in quote.items" :key="item.description">{{ item.description }} · {{ item.quantity }} · {{ money(item.line_total_cents) }}</li>
            <li class="mt-2 font-semibold">Total {{ money(quote.total_cents) }}</li>
            <li v-if="quote.accepted_by_name">Accepted by {{ quote.accepted_by_name }}</li>
        </ul>
        <form v-if="quote.status === 'draft' && can.includes('quotes.manage')" class="space-y-3" @submit.prevent="editor.put(`/app/quotes/${quote.ulid}`)">
            <div v-for="(line, index) in editor.lines" :key="index" class="grid gap-3 sm:grid-cols-3">
                <Input :id="`edit_description_${index}`" v-model="line.description" label="Description" :error="editor.errors[`lines.${index}.description`]" />
                <Input :id="`edit_quantity_${index}`" v-model="line.quantity" label="Quantity" :error="editor.errors[`lines.${index}.quantity`]" />
                <Input :id="`edit_price_${index}`" v-model.number="line.unit_price_cents" type="number" label="Unit price (cents)" :error="editor.errors[`lines.${index}.unit_price_cents`]" />
            </div>
            <Button type="submit" :disabled="editor.processing">Save draft</Button>
        </form>
        <Button v-if="(quote.status === 'draft' || quote.status === 'sent') && can.includes('quotes.send')" type="button" @click="sendQuote">{{ quote.status === 'sent' ? 'Send a new link' : 'Send quote' }}</Button>
        <Button v-if="can.includes('quotes.create')" type="button" variant="ghost" @click="router.post(`/app/quotes/${quote.ulid}/duplicate`)">Duplicate as draft</Button>
        <form v-if="quote.status === 'accepted' && can.includes('work-orders.create')" class="grid gap-3 sm:grid-cols-3" @submit.prevent="convert.post(`/app/quotes/${quote.ulid}/work-order`)">
            <Select id="type_ulid" v-model="convert.type_ulid" label="Job type" :options="[{ value: '', label: 'Choose' }, ...types.map((row) => ({ value: row.ulid, label: row.name }))]" :error="convert.errors.type_ulid" />
            <Select id="priority_ulid" v-model="convert.priority_ulid" label="Priority" :options="[{ value: '', label: 'Choose' }, ...priorities.map((row) => ({ value: row.ulid, label: row.name }))]" :error="convert.errors.priority_ulid" />
            <Select v-if="!quote.has_location" id="convert_location" v-model="convert.location_ulid" label="Location" :options="[{ value: '', label: 'Choose' }, ...locations.map((row) => ({ value: row.ulid, label: row.name }))]" :error="convert.errors.location_ulid" />
            <div class="sm:col-span-3"><Button type="submit" :disabled="convert.processing">Create job</Button></div>
        </form>
    </SectionError>
</template>
