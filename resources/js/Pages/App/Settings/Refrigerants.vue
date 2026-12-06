<script lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue';

export default { layout: AppLayout };
</script>

<script setup lang="ts">
import Button from '@/Components/ui/Button.vue';
import FormErrors from '@/Components/ui/FormErrors.vue';
import Input from '@/Components/ui/Input.vue';
import { Head, useForm } from '@inertiajs/vue3';

defineProps<{
    types: Array<{ ulid: string; name: string; slug: string; is_phased_out: boolean; is_active: boolean }>;
}>();

const form = useForm({ name: '', slug: '', is_phased_out: false, is_active: true });
</script>

<template>
    <Head title="Refrigerants" />
    <h1 class="text-2xl font-semibold text-ink">Refrigerant types</h1>
    <form class="mt-6 grid max-w-xl gap-3" @submit.prevent="form.post('/app/settings/refrigerants')">
        <FormErrors :errors="form.errors" />
        <Input id="name" v-model="form.name" label="Name" :error="form.errors.name" />
        <Input id="slug" v-model="form.slug" label="Slug" :error="form.errors.slug" />
        <label class="text-sm"><input v-model="form.is_phased_out" type="checkbox" class="mr-2">Phased out</label>
        <Button type="submit" :disabled="form.processing">Save</Button>
    </form>
    <ul class="mt-8 divide-y divide-line rounded-xl bg-surface ring-1 ring-line">
        <li v-if="types.length === 0" class="px-4 py-8 text-sm text-muted">No refrigerant types yet.</li>
        <li v-for="type in types" :key="type.ulid" class="px-4 py-3 text-sm">
            <p class="font-semibold text-ink">{{ type.name }}</p>
            <p class="text-muted">{{ type.is_phased_out ? 'Phased out' : 'Current' }} · {{ type.is_active ? 'Active' : 'Inactive' }}</p>
        </li>
    </ul>
</template>
