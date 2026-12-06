<script lang="ts">
import AdminLayout from '@/Layouts/AdminLayout.vue';

export default { layout: AdminLayout };
</script>

<script setup lang="ts">
import Button from '@/Components/ui/Button.vue';
import Input from '@/Components/ui/Input.vue';
import Textarea from '@/Components/ui/Textarea.vue';
import { Head, useForm } from '@inertiajs/vue3';

const props = defineProps<{
    plan: {
        ulid: string;
        name: string;
        slug: string;
        description: string | null;
        currency: string;
        price_per_seat_cents: number;
        price: string;
        billing_interval: string;
        min_seats: number;
        max_seats: number | null;
        trial_days: number;
        grace_days: number;
        is_active: boolean;
        is_public: boolean;
        sort_order: number;
        features: string[];
    } | null;
}>();

const form = useForm({
    name: props.plan?.name ?? '',
    slug: props.plan?.slug ?? '',
    description: props.plan?.description ?? '',
    currency: props.plan?.currency ?? 'USD',
    price_per_seat_cents: props.plan?.price_per_seat_cents ?? 0,
    billing_interval: props.plan?.billing_interval ?? 'monthly',
    min_seats: props.plan?.min_seats ?? 1,
    max_seats: props.plan?.max_seats,
    trial_days: props.plan?.trial_days ?? 14,
    grace_days: props.plan?.grace_days ?? 7,
    is_active: props.plan?.is_active ?? true,
    is_public: props.plan?.is_public ?? true,
    sort_order: props.plan?.sort_order ?? 0,
    features: props.plan?.features ?? [],
});

function submit(): void {
    if (props.plan) {
        form.put(`/admin/plans/${props.plan.ulid}`);
        return;
    }

    form.post('/admin/plans');
}
</script>

<template>
    <Head :title="plan ? 'Edit plan' : 'New plan'" />
    <h1 class="text-2xl font-semibold">{{ plan ? 'Edit plan' : 'New plan' }}</h1>
    <form class="mt-6 grid max-w-xl gap-4" @submit.prevent="submit">
        <Input id="name" v-model="form.name" label="Name" :error="form.errors.name" />
        <Input id="slug" v-model="form.slug" label="Slug" :error="form.errors.slug" />
        <Textarea id="description" v-model="form.description" label="Description" :error="form.errors.description" />
        <Input id="currency" v-model="form.currency" label="Currency" :error="form.errors.currency" />
        <Input id="price_per_seat_cents" v-model="form.price_per_seat_cents" type="number" label="Price per seat (cents)" :error="form.errors.price_per_seat_cents" />
        <p class="text-xs text-muted">Stored in cents. 4900 is USD 49.00<span v-if="plan">. Companies see {{ plan.price }}.</span></p>
        <label class="block text-sm">
            <span class="font-medium">Interval</span>
            <select v-model="form.billing_interval" class="mt-1 w-full rounded-lg border border-line bg-surface px-3 py-2">
                <option value="monthly">Monthly</option>
                <option value="yearly">Yearly</option>
            </select>
        </label>
        <Input id="min_seats" v-model="form.min_seats" type="number" label="Minimum seats" :error="form.errors.min_seats" />
        <Input id="max_seats" v-model="form.max_seats" type="number" label="Maximum seats" :error="form.errors.max_seats" />
        <Input id="trial_days" v-model="form.trial_days" type="number" label="Trial days" :error="form.errors.trial_days" />
        <Input id="grace_days" v-model="form.grace_days" type="number" label="Grace days" :error="form.errors.grace_days" />
        <Input id="sort_order" v-model="form.sort_order" type="number" label="Sort order" :error="form.errors.sort_order" />
        <label class="flex items-center gap-2 text-sm"><input v-model="form.is_active" type="checkbox"> Active</label>
        <label class="flex items-center gap-2 text-sm"><input v-model="form.is_public" type="checkbox"> Public</label>
        <Button type="submit" :disabled="form.processing">Save plan</Button>
    </form>
</template>
