<script lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue';

export default { layout: AppLayout };
</script>

<script setup lang="ts">
import Button from '@/Components/ui/Button.vue';
import Input from '@/Components/ui/Input.vue';
import SectionError from '@/Components/ui/SectionError.vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps<{
    invoice: {
        ulid: string;
        number: string;
        status: string;
        customer: string | null;
        subtotal_cents: number;
        tax_cents: number;
        total_cents: number;
        amount_paid_cents: number;
        currency: string;
        void_reason: string | null;
        issued_at: string | null;
        items: { description: string; quantity: string; unit_price_cents: number; line_total_cents: number }[];
        payments: { amount_cents: number; method: string; reference: string | null }[];
    };
}>();

const can = computed(() => usePage().props.auth.can);
const draft = computed(() => props.invoice.status === 'draft');
const open = computed(() => props.invoice.status !== 'void' && props.invoice.status !== 'paid');
const editor = useForm({
    lines: props.invoice.items.map((item) => ({
        description: item.description,
        quantity: item.quantity,
        unit_price_cents: item.unit_price_cents,
    })),
});
const payment = useForm({ amount_cents: '', method: 'cash', reference: '', invoice: '' });
const voidForm = useForm({ reason: '' });

function money(cents: number): string {
    const abs = Math.abs(cents);
    return `$${Math.floor(abs / 100)}.${String(abs % 100).padStart(2, '0')}`;
}

function saveLines(): void {
    editor.put(`/app/invoices/${props.invoice.ulid}`);
}

function send(): void {
    router.post(`/app/invoices/${props.invoice.ulid}/send`);
}

function recordPayment(): void {
    payment.post(`/app/invoices/${props.invoice.ulid}/payments`);
}

function voidInvoice(): void {
    voidForm.post(`/app/invoices/${props.invoice.ulid}/void`);
}
</script>

<template>
    <Head :title="invoice.number" />
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <Link class="text-sm font-semibold text-brand" href="/app/invoices">Invoices</Link>
            <h1 class="text-2xl font-semibold text-ink">{{ invoice.number }}</h1>
            <p class="text-slate">{{ invoice.customer }} · {{ invoice.status.replaceAll('_', ' ') }}</p>
        </div>
        <a v-if="can.includes('service-invoices.view')" class="inline-flex" :href="`/app/invoices/${invoice.ulid}/pdf`"><Button type="button">Download PDF</Button></a>
    </div>
    <SectionError class="mt-6 space-y-6">
        <div class="overflow-x-auto rounded-xl bg-white ring-1 ring-line">
            <table class="min-w-full text-sm">
                <thead>
                    <tr class="text-left text-slate">
                        <th class="px-4 py-3">Description</th>
                        <th class="px-4 py-3">Qty</th>
                        <th class="px-4 py-3">Price</th>
                        <th class="px-4 py-3">Amount</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="item in invoice.items" :key="item.description" class="border-t border-line">
                        <td class="px-4 py-3">{{ item.description }}</td>
                        <td class="px-4 py-3">{{ item.quantity }}</td>
                        <td class="px-4 py-3">{{ money(item.unit_price_cents) }}</td>
                        <td class="px-4 py-3">{{ money(item.line_total_cents) }}</td>
                    </tr>
                </tbody>
            </table>
            <div class="space-y-1 px-4 py-3 text-right text-sm">
                <p>Subtotal {{ money(invoice.subtotal_cents) }}</p>
                <p>Tax {{ money(invoice.tax_cents) }}</p>
                <p class="font-semibold">Total {{ money(invoice.total_cents) }}</p>
                <p>Paid {{ money(invoice.amount_paid_cents) }}</p>
            </div>
        </div>
        <form v-if="draft && can.includes('service-invoices.create')" class="space-y-3 rounded-xl bg-white p-4 ring-1 ring-line" @submit.prevent="saveLines">
            <h2 class="font-semibold text-ink">Edit draft</h2>
            <div v-for="(line, index) in editor.lines" :key="index" class="grid gap-3 sm:grid-cols-3">
                <Input :id="`line_description_${index}`" v-model="line.description" label="Description" :error="editor.errors[`lines.${index}.description`]" />
                <Input :id="`line_quantity_${index}`" v-model="line.quantity" label="Quantity" :error="editor.errors[`lines.${index}.quantity`]" />
                <Input :id="`line_price_${index}`" v-model.number="line.unit_price_cents" type="number" label="Unit price (cents)" :error="editor.errors[`lines.${index}.unit_price_cents`]" />
            </div>
            <Button type="submit" :disabled="editor.processing">Save draft</Button>
        </form>
        <div v-if="draft && can.includes('service-invoices.send')">
            <Button type="button" @click="send">Send invoice</Button>
        </div>
        <form v-if="open && can.includes('service-invoices.record-payment')" class="grid gap-3 rounded-xl bg-white p-4 ring-1 ring-line sm:grid-cols-3" @submit.prevent="recordPayment">
            <Input id="amount_cents" v-model="payment.amount_cents" type="number" label="Amount (cents)" :error="payment.errors.amount_cents" />
            <Input id="method" v-model="payment.method" label="Method" :error="payment.errors.method" />
            <Input id="reference" v-model="payment.reference" label="Reference" :error="payment.errors.reference" />
            <p v-if="payment.errors.invoice" class="text-sm text-red-700 sm:col-span-3">{{ payment.errors.invoice }}</p>
            <div class="sm:col-span-3"><Button type="submit" :disabled="payment.processing">Record payment</Button></div>
        </form>
        <ul v-if="invoice.payments.length > 0" class="text-sm">
            <li v-for="(row, index) in invoice.payments" :key="index">{{ money(row.amount_cents) }} · {{ row.method }}<span v-if="row.reference"> · {{ row.reference }}</span></li>
        </ul>
        <form v-if="invoice.status !== 'void' && can.includes('service-invoices.void')" class="grid gap-3 rounded-xl bg-white p-4 ring-1 ring-line" @submit.prevent="voidInvoice">
            <Input id="void_reason" v-model="voidForm.reason" label="Void reason" :error="voidForm.errors.reason" />
            <Button type="submit" :disabled="voidForm.processing">Void invoice</Button>
        </form>
        <p v-if="invoice.void_reason" class="text-sm text-slate">Voided: {{ invoice.void_reason }}</p>
    </SectionError>
</template>
