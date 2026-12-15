<script lang="ts">
import AuthLayout from '@/Layouts/AuthLayout.vue';

export default { layout: AuthLayout };
</script>

<script setup lang="ts">
import Button from '@/Components/ui/Button.vue';
import Input from '@/Components/ui/Input.vue';
import { Head, useForm } from '@inertiajs/vue3';

const props = defineProps<{
    token: string;
    expired: boolean;
    quote: {
        number: string;
        company: string;
        total_cents: number;
        currency: string;
        valid_until: string | null;
        items: { description: string; quantity: string; line_total_cents: number }[];
    };
}>();

const form = useForm({ name: '', decision: 'accepted' });

function money(cents: number): string {
    const abs = Math.abs(cents);
    return `$${Math.floor(abs / 100)}.${String(abs % 100).padStart(2, '0')}`;
}

function choose(decision: 'accepted' | 'declined'): void {
    form.decision = decision;
    form.post(`/quote/${props.token}`);
}
</script>

<template>
    <Head :title="`Quote ${quote.number}`" />
    <h1 class="text-2xl font-semibold text-ink">{{ quote.company }}</h1>
    <p class="mt-1 text-slate">Quote {{ quote.number }}<span v-if="quote.valid_until"> · valid until {{ quote.valid_until }}</span></p>
    <ul class="mt-4 space-y-1 text-sm">
        <li v-for="item in quote.items" :key="item.description">{{ item.description }} · {{ item.quantity }} · {{ money(item.line_total_cents) }} {{ quote.currency }}</li>
    </ul>
    <p class="mt-3 font-semibold">Total {{ money(quote.total_cents) }} {{ quote.currency }}</p>
    <p v-if="expired" class="mt-6 text-sm font-semibold text-ink">This quote has expired.</p>
    <form v-else class="mt-6 space-y-3" @submit.prevent="choose('accepted')">
        <Input id="name" v-model="form.name" label="Your name" :error="form.errors.name" />
        <div class="flex gap-2">
            <Button type="submit" :disabled="form.processing">Accept</Button>
            <Button type="button" variant="ghost" :disabled="form.processing" @click="choose('declined')">Decline</Button>
        </div>
    </form>
</template>
