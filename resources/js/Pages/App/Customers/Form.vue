<script lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue';

export default { layout: AppLayout };
</script>

<script setup lang="ts">
import Button from '@/Components/ui/Button.vue';
import FormErrors from '@/Components/ui/FormErrors.vue';
import Input from '@/Components/ui/Input.vue';
import Select from '@/Components/ui/Select.vue';
import Textarea from '@/Components/ui/Textarea.vue';
import { Head, useForm } from '@inertiajs/vue3';

const props = defineProps<{
    customer: {
        ulid: string;
        type: string;
        name: string;
        company_name: string | null;
        email: string | null;
        phone: string | null;
        billing_address_line_1: string | null;
        billing_address_line_2: string | null;
        billing_city: string | null;
        billing_region: string | null;
        billing_postal_code: string | null;
        billing_country: string | null;
        notes: string | null;
    } | null;
}>();

const form = useForm({
    type: props.customer?.type ?? 'residential',
    name: props.customer?.name ?? '',
    company_name: props.customer?.company_name ?? '',
    email: props.customer?.email ?? '',
    phone: props.customer?.phone ?? '',
    billing_address_line_1: props.customer?.billing_address_line_1 ?? '',
    billing_address_line_2: props.customer?.billing_address_line_2 ?? '',
    billing_city: props.customer?.billing_city ?? '',
    billing_region: props.customer?.billing_region ?? '',
    billing_postal_code: props.customer?.billing_postal_code ?? '',
    billing_country: props.customer?.billing_country ?? 'US',
    notes: props.customer?.notes ?? '',
});

function submit(): void {
    if (props.customer) {
        form.put(`/app/customers/${props.customer.ulid}`);
        return;
    }

    form.post('/app/customers');
}
</script>

<template>
    <Head :title="customer ? 'Edit customer' : 'New customer'" />
    <h1 class="text-2xl font-semibold text-ink">{{ customer ? 'Edit customer' : 'New customer' }}</h1>
    <form class="mt-6 grid gap-4 sm:grid-cols-2" @submit.prevent="submit">
        <FormErrors class="sm:col-span-2" :errors="form.errors" />
        <Select id="type" v-model="form.type" label="Type" :error="form.errors.type" :options="[{ value: 'residential', label: 'Residential' }, { value: 'commercial', label: 'Commercial' }]" />
        <Input id="name" v-model="form.name" label="Name" :error="form.errors.name" />
        <Input id="company_name" v-model="form.company_name" label="Company name" :error="form.errors.company_name" />
        <Input id="email" v-model="form.email" label="Email" type="email" :error="form.errors.email" />
        <Input id="phone" v-model="form.phone" label="Phone" :error="form.errors.phone" />
        <Input id="billing_address_line_1" v-model="form.billing_address_line_1" label="Billing address" :error="form.errors.billing_address_line_1" />
        <Input id="billing_city" v-model="form.billing_city" label="City" :error="form.errors.billing_city" />
        <Input id="billing_region" v-model="form.billing_region" label="Region" :error="form.errors.billing_region" />
        <Input id="billing_postal_code" v-model="form.billing_postal_code" label="Postal code" :error="form.errors.billing_postal_code" />
        <Input id="billing_country" v-model="form.billing_country" label="Country" :error="form.errors.billing_country" />
        <div class="sm:col-span-2">
            <Textarea id="notes" v-model="form.notes" label="Notes" :error="form.errors.notes" />
        </div>
        <Button type="submit" :disabled="form.processing">{{ form.processing ? 'Saving…' : 'Save customer' }}</Button>
    </form>
</template>
