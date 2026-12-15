<script lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue';

export default { layout: AppLayout };
</script>

<script setup lang="ts">
import Button from '@/Components/ui/Button.vue';
import FormErrors from '@/Components/ui/FormErrors.vue';
import Input from '@/Components/ui/Input.vue';
import SectionError from '@/Components/ui/SectionError.vue';
import Textarea from '@/Components/ui/Textarea.vue';
import { Head, useForm } from '@inertiajs/vue3';

const props = defineProps<{
    settings: {
        over_budget_threshold_percent: number;
        default_markup_bps: number;
        default_contingency_bps: number;
        retainage_bps: number;
        cost_categories: string;
        over_budget_notify: boolean;
    };
}>();

const form = useForm({ ...props.settings });
</script>

<template>
    <Head title="Project settings" />
    <h1 class="text-2xl font-semibold text-ink">Project settings</h1>
    <p class="mt-2 max-w-xl text-sm text-slate-500">These values are the company override. Markup, contingency, and retainage are basis points. 2000 is 20 percent.</p>
    <SectionError class="mt-6">
        <form class="max-w-xl space-y-4" @submit.prevent="form.put('/app/settings/projects')">
            <FormErrors :errors="form.errors" />
            <Input id="over_budget_threshold_percent" v-model.number="form.over_budget_threshold_percent" type="number" label="Over-budget threshold percent" :error="form.errors.over_budget_threshold_percent" />
            <Input id="default_markup_bps" v-model.number="form.default_markup_bps" type="number" label="Default markup basis points" :error="form.errors.default_markup_bps" />
            <Input id="default_contingency_bps" v-model.number="form.default_contingency_bps" type="number" label="Default contingency basis points" :error="form.errors.default_contingency_bps" />
            <Input id="retainage_bps" v-model.number="form.retainage_bps" type="number" label="Retainage basis points" :error="form.errors.retainage_bps" />
            <Textarea id="cost_categories" v-model="form.cost_categories" label="Categories" :error="form.errors.cost_categories" />
            <label class="flex items-center gap-2 text-sm"><input v-model="form.over_budget_notify" type="checkbox"> Email when a project crosses the threshold</label>
            <Button type="submit" :disabled="form.processing">Save</Button>
        </form>
    </SectionError>
</template>
