<script lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue';

export default { layout: AppLayout };
</script>

<script setup lang="ts">
import Button from '@/Components/ui/Button.vue';
import StatusBadge from '@/Components/ui/StatusBadge.vue';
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
        customer_email: string | null;
        billing: string[];
        work_order: { ulid: string; number: string; title: string } | null;
        subtotal_cents: number;
        tax_cents: number;
        total_cents: number;
        amount_paid_cents: number;
        balance_cents: number;
        currency: string;
        void_reason: string | null;
        issued_at: string | null;
        due_at: string | null;
        overdue: boolean;
        items: { description: string; quantity: string; unit_price_cents: number; line_total_cents: number }[];
        payments: { ulid: string; amount_cents: number; method: string; reference: string | null; reversed: boolean }[];
    };
}>();

const page = usePage();
const can = computed(() => page.props.auth.can);
const company = computed(() => page.props.auth.user?.company_name ?? 'Company');
const mark = computed(() => company.value.split(' ').filter((part) => part !== '').slice(0, 2).map((part) => part.slice(0, 1).toUpperCase()).join(''));
const draft = computed(() => props.invoice.status === 'draft');
const payable = computed(() => props.invoice.status === 'sent' || props.invoice.status === 'partially_paid');
const editor = useForm({
    lines: props.invoice.items.map((item) => ({
        description: item.description,
        quantity: item.quantity,
        unit_price_cents: item.unit_price_cents,
    })),
});
const payment = useForm({ amount_cents: '', method: 'cash', reference: '', invoice: '' });
const voidForm = useForm({ reason: '' });
const reverse = useForm({ reason: '' });

function money(cents: number): string {
    const abs = Math.abs(cents);

    return `$${Math.floor(abs / 100).toLocaleString('en-US')}.${String(abs % 100).padStart(2, '0')}`;
}

function saveLines(): void {
    editor.put(`/app/invoices/${props.invoice.ulid}`);
}

function send(): void {
    router.post(`/app/invoices/${props.invoice.ulid}/send`, draft.value ? {} : { client_uuid: crypto.randomUUID() });
}

function recordPayment(): void {
    payment.post(`/app/invoices/${props.invoice.ulid}/payments`);
}

function voidInvoice(): void {
    voidForm.post(`/app/invoices/${props.invoice.ulid}/void`);
}

function discard(): void {
    router.post(`/app/invoices/${props.invoice.ulid}/discard`);
}

function duplicate(): void {
    router.post(`/app/invoices/${props.invoice.ulid}/duplicate`);
}

function reversePayment(ulid: string): void {
    reverse.post(`/app/invoices/${props.invoice.ulid}/payments/${ulid}/reverse`);
}

function statusLabel(status: string, overdue: boolean): string {
    return overdue ? 'overdue' : status.replaceAll('_', ' ');
}

</script>

<template>
    <Head :title="invoice.number" />
    <div class="mx-auto flex max-w-[1440px] flex-col gap-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <Link class="block text-[11px] font-semibold text-brand underline" href="/app/invoices">Invoices</Link>
                <h1 class="mt-1 inline-block border-b-4 border-accent pb-0.5 text-2xl font-bold text-brand">{{ invoice.number }}</h1>
                <p class="mt-1.5 text-xs text-brand/70">{{ invoice.customer }} · <span class="capitalize">{{ statusLabel(invoice.status, invoice.overdue) }}</span></p>
                <p v-if="invoice.customer_email" class="mt-1 text-xs text-brand">The email goes to <span class="font-semibold">{{ invoice.customer_email }}</span>. The PDF is attached.</p>
                <p v-else class="mt-1 text-xs text-danger">This customer has no email, so Send cannot mail this invoice.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a v-if="can.includes('service-invoices.view')" :href="`/app/invoices/${invoice.ulid}/pdf`"><Button type="button" variant="ghost">Download PDF</Button></a>
                <Button v-if="draft && can.includes('service-invoices.send')" type="button" @click="send">Send</Button>
                <Button v-if="payable && can.includes('service-invoices.send')" type="button" variant="ghost" @click="send">Resend</Button>
                <Button v-if="draft && can.includes('service-invoices.create')" type="button" variant="danger" @click="discard">Discard draft</Button>
                <Button v-if="can.includes('service-invoices.create')" type="button" variant="ghost" @click="duplicate">Duplicate as draft</Button>
            </div>
        </div>

        <SectionError>
            <div class="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_20rem]">
                <article class="rounded-xl bg-white p-5 shadow-sm">
                    <div class="border-b border-brand/10 pb-4">
                        <h2 class="text-sm font-bold text-brand">Invoice preview</h2>
                        <p class="text-[11px] text-brand/60">{{ invoice.number }}</p>
                    </div>
                    <div class="mt-4 rounded-xl border border-brand/15 p-6">
                        <div class="flex flex-wrap items-start justify-between gap-4">
                            <div class="flex items-center gap-3">
                                <span class="grid size-9 place-items-center rounded-lg bg-accent text-xs font-bold text-brand">{{ mark }}</span>
                                <div>
                                    <p class="text-sm font-bold text-brand">{{ company }}</p>
                                    <p class="text-[10px] text-brand/60">Service invoice</p>
                                </div>
                            </div>
                            <div class="text-right">
                                <p class="text-lg font-bold tracking-wide text-brand">INVOICE</p>
                                <p class="text-[11px] font-medium text-brand/70">{{ invoice.number }}</p>
                            </div>
                        </div>
                        <div class="mt-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                            <div>
                                <p class="text-[11px] font-semibold text-brand">Bill to</p>
                                <p class="mt-1 text-[11px] text-brand/80">{{ invoice.customer ?? 'Customer' }}</p>
                                <p v-for="line in invoice.billing" :key="line" class="text-[11px] text-brand/60">{{ line }}</p>
                                <p v-if="invoice.customer_email" class="text-[11px] text-brand/60">{{ invoice.customer_email }}</p>
                            </div>
                            <div>
                                <p class="text-[11px] font-semibold text-brand">Work order</p>
                                <Link v-if="invoice.work_order" class="mt-1 block text-[11px] text-brand/80 underline" :href="`/app/work-orders/${invoice.work_order.ulid}`">{{ invoice.work_order.number }}</Link>
                                <p v-else class="mt-1 text-[11px] text-brand/60">—</p>
                                <p v-if="invoice.work_order" class="text-[11px] text-brand/60">{{ invoice.work_order.title }}</p>
                            </div>
                            <div>
                                <p class="text-[11px] font-semibold text-brand">Issued</p>
                                <p class="mt-1 text-[11px] text-brand/80">{{ invoice.issued_at ?? 'Not issued' }}</p>
                            </div>
                            <div>
                                <p class="text-[11px] font-semibold text-brand">Due</p>
                                <p class="mt-1 text-[11px] text-brand/80">{{ invoice.due_at ?? '—' }}</p>
                            </div>
                        </div>
                        <div class="mt-4 overflow-x-auto">
                            <table class="min-w-full text-left text-xs">
                                <thead>
                                    <tr class="bg-brand text-[10px] font-bold tracking-[0.5px] text-white uppercase">
                                        <th class="rounded-l px-3 py-2">Description</th>
                                        <th class="px-3 py-2 text-right">Qty</th>
                                        <th class="px-3 py-2 text-right">Rate</th>
                                        <th class="rounded-r px-3 py-2 text-right">Amount</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="item in invoice.items" :key="item.description" class="border-t border-brand/10">
                                        <td class="px-3 py-2.5 text-brand">{{ item.description }}</td>
                                        <td class="px-3 py-2.5 text-right text-brand/80">{{ item.quantity }}</td>
                                        <td class="px-3 py-2.5 text-right text-brand/80">{{ money(item.unit_price_cents) }}</td>
                                        <td class="px-3 py-2.5 text-right font-medium text-brand">{{ money(item.line_total_cents) }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <div class="mt-4 ml-auto w-full max-w-60 space-y-1.5 text-xs">
                            <p class="flex justify-between text-brand/70"><span>Subtotal</span><span>{{ money(invoice.subtotal_cents) }}</span></p>
                            <p class="flex justify-between text-brand/70"><span>Tax</span><span>{{ money(invoice.tax_cents) }}</span></p>
                            <p class="flex justify-between text-brand/70"><span>Paid</span><span>{{ money(invoice.amount_paid_cents) }}</span></p>
                            <p class="flex justify-between rounded-lg bg-accent px-3 py-1.5 font-bold text-brand"><span>Balance due</span><span>{{ money(invoice.balance_cents) }}</span></p>
                        </div>
                        <p v-if="invoice.void_reason" class="mt-4 rounded-lg bg-canvas px-3 py-3 text-[11px] font-semibold text-brand">Voided: {{ invoice.void_reason }}</p>
                    </div>
                </article>

                <div class="space-y-5">
                    <section class="rounded-xl bg-white p-5 shadow-sm">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <h2 class="text-sm font-bold text-brand">{{ invoice.number }}</h2>
                                <p class="text-[11px] text-brand/60">{{ invoice.customer }}</p>
                            </div>
                            <StatusBadge :status="invoice.overdue ? 'overdue' : invoice.status" :label="statusLabel(invoice.status, invoice.overdue)" />
                        </div>
                        <div class="mt-4 grid grid-cols-3 gap-2">
                            <div class="rounded-lg bg-canvas px-2.5 py-2">
                                <p class="text-[9px] font-semibold tracking-wide text-brand/60 uppercase">Balance</p>
                                <p class="text-sm font-bold text-brand">{{ money(invoice.balance_cents) }}</p>
                            </div>
                            <div class="rounded-lg bg-canvas px-2.5 py-2">
                                <p class="text-[9px] font-semibold tracking-wide text-brand/60 uppercase">Paid</p>
                                <p class="text-sm font-bold text-brand">{{ money(invoice.amount_paid_cents) }}</p>
                            </div>
                            <div class="rounded-lg bg-canvas px-2.5 py-2">
                                <p class="text-[9px] font-semibold tracking-wide text-brand/60 uppercase">Total</p>
                                <p class="text-sm font-bold text-brand">{{ money(invoice.total_cents) }}</p>
                            </div>
                        </div>
                    </section>

                    <form v-if="draft && can.includes('service-invoices.create')" class="space-y-3 rounded-xl bg-white p-5 shadow-sm" @submit.prevent="saveLines">
                        <h2 class="text-sm font-bold text-brand">Edit draft</h2>
                        <div v-for="(line, index) in editor.lines" :key="index" class="grid gap-3">
                            <Input :id="`line_description_${index}`" v-model="line.description" label="Description" :error="editor.errors[`lines.${index}.description`]" />
                            <Input :id="`line_quantity_${index}`" v-model="line.quantity" label="Quantity" :error="editor.errors[`lines.${index}.quantity`]" />
                            <Input :id="`line_price_${index}`" v-model.number="line.unit_price_cents" type="number" label="Unit price (cents)" :error="editor.errors[`lines.${index}.unit_price_cents`]" />
                        </div>
                        <Button type="submit" :disabled="editor.processing">Save draft</Button>
                    </form>

                    <form v-if="payable && can.includes('service-invoices.record-payment')" class="space-y-3 rounded-xl bg-white p-5 shadow-sm" @submit.prevent="recordPayment">
                        <h2 class="border-b border-brand/10 pb-3 text-sm font-bold text-brand">Payment</h2>
                        <p class="text-[10px] font-semibold tracking-wide text-brand/50 uppercase">Balance due</p>
                        <p class="text-2xl font-bold text-brand">{{ money(invoice.balance_cents) }}</p>
                        <Input id="amount_cents" v-model="payment.amount_cents" type="number" label="Amount (cents)" :error="payment.errors.amount_cents" />
                        <Input id="method" v-model="payment.method" label="Method" :error="payment.errors.method" />
                        <Input id="reference" v-model="payment.reference" label="Reference" :error="payment.errors.reference" />
                        <p v-if="payment.errors.invoice" class="text-sm text-red-700">{{ payment.errors.invoice }}</p>
                        <Button type="submit" :disabled="payment.processing">Record payment</Button>
                    </form>

                    <section v-if="invoice.payments.length > 0" class="rounded-xl bg-white p-5 shadow-sm">
                        <h2 class="border-b border-brand/10 pb-3 text-sm font-bold text-brand">Payments</h2>
                        <ul class="mt-3 space-y-2 text-xs">
                            <li v-for="row in invoice.payments" :key="row.ulid" class="flex flex-wrap items-center justify-between gap-3 text-brand">
                                <span class="capitalize">{{ row.method }}<span v-if="row.reference"> · {{ row.reference }}</span><span v-if="row.reversed"> · reversed</span></span>
                                <span class="font-bold">{{ money(row.amount_cents) }}</span>
                                <Button v-if="!row.reversed && can.includes('service-invoices.record-payment')" type="button" variant="ghost" :disabled="reverse.processing" @click="reversePayment(row.ulid)">Reverse</Button>
                            </li>
                        </ul>
                        <form v-if="can.includes('service-invoices.record-payment')" class="mt-3 space-y-3" @submit.prevent>
                            <Input id="reverse_reason" v-model="reverse.reason" label="Reason for reversing a payment" :error="reverse.errors.reason" />
                        </form>
                    </section>

                    <form v-if="invoice.status !== 'void' && can.includes('service-invoices.void')" class="space-y-3 rounded-xl bg-white p-5 shadow-sm" @submit.prevent="voidInvoice">
                        <h2 class="text-sm font-bold text-brand">Void</h2>
                        <Input id="void_reason" v-model="voidForm.reason" label="Reason" :error="voidForm.errors.reason" />
                        <Button type="submit" variant="danger" :disabled="voidForm.processing">Void invoice</Button>
                    </form>
                </div>
            </div>
        </SectionError>
    </div>
</template>
