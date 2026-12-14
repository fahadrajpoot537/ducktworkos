<script lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue';

export default { layout: AppLayout };
</script>

<script setup lang="ts">
import Button from '@/Components/ui/Button.vue';
import Input from '@/Components/ui/Input.vue';
import Select from '@/Components/ui/Select.vue';
import Textarea from '@/Components/ui/Textarea.vue';
import { router, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps<{
    order: {
        ulid: string;
        number: string;
        title: string;
        description: string | null;
        status: string;
        summary: string | null;
        failure_found: boolean;
        next_action: string | null;
        customer: string | null;
        location: string | null;
        type: string | null;
        priority: string | null;
        technicians: { ulid: string; name: string; primary: boolean }[];
        units: { ulid: string; label: string }[];
        checklists: { name: string; items: { ulid: string; label: string; type: string; required: boolean; done: boolean }[] }[];
        notes: { body: string; visibility: string; at: string | null }[];
    };
    technicians: { ulid: string; name: string }[];
    actions: { slug: string; name: string }[];
}>();

const can = computed(() => usePage().props.auth.can);
const assign = useForm({ technician_ulid: '', scheduled_start_at: '', scheduled_end_at: '' });
const complete = useForm({
    completion_summary: '',
    failure_found: false,
    recommended_next_action: props.actions[0]?.slug ?? 'close',
});
const note = useForm({ body: '', visibility: 'internal', client_uuid: '' });

function start(): void {
    router.post(`/app/work-orders/${props.order.ulid}/start`);
}

function saveNote(): void {
    if (note.client_uuid === '') {
        note.client_uuid = crypto.randomUUID();
    }
    note.post(`/app/work-orders/${props.order.ulid}/notes`, { onSuccess: () => note.reset('body', 'client_uuid') });
}
</script>

<template>
    <p class="text-sm text-slate">{{ order.number }} · {{ order.status }}</p>
    <h1 class="text-2xl font-semibold text-ink">{{ order.title }}</h1>
    <p class="mt-2 text-sm text-slate">{{ order.customer }} · {{ order.location }} · {{ order.type }} · {{ order.priority }}</p>
    <p v-if="order.description" class="mt-4 max-w-2xl text-ink">{{ order.description }}</p>

    <section v-if="can.includes('work-orders.assign')" class="mt-8 max-w-xl space-y-3">
        <h2 class="font-semibold text-ink">Assign</h2>
        <form class="space-y-3" @submit.prevent="assign.post(`/app/work-orders/${order.ulid}/assign`)">
            <Select id="technician_ulid" v-model="assign.technician_ulid" label="Technician" :error="assign.errors.technician_ulid" :options="[{ value: '', label: 'Choose' }, ...technicians.map((row) => ({ value: row.ulid, label: row.name }))]" />
            <Input id="assign_start" v-model="assign.scheduled_start_at" type="datetime-local" label="Starts" />
            <Input id="assign_end" v-model="assign.scheduled_end_at" type="datetime-local" label="Ends" />
            <Button type="submit" :disabled="assign.processing">Assign</Button>
        </form>
    </section>

    <form v-if="can.includes('work-orders.start')" class="mt-6" @submit.prevent="start">
        <Button type="submit">Start job</Button>
    </form>

    <section v-if="can.includes('work-orders.complete')" class="mt-8 max-w-xl space-y-3">
        <h2 class="font-semibold text-ink">Complete</h2>
        <form class="space-y-3" @submit.prevent="complete.post(`/app/work-orders/${order.ulid}/complete`)">
            <Textarea id="completion_summary" v-model="complete.completion_summary" label="Summary" :error="complete.errors.completion_summary" />
            <label class="flex items-center gap-2 text-sm text-ink"><input v-model="complete.failure_found" type="checkbox"> A failure was found</label>
            <Select id="recommended_next_action" v-model="complete.recommended_next_action" label="Next action" :options="actions.map((row) => ({ value: row.slug, label: row.name }))" />
            <Button type="submit" :disabled="complete.processing">Complete</Button>
        </form>
    </section>

    <section class="mt-8">
        <h2 class="font-semibold text-ink">Checklist</h2>
        <ul class="mt-2 space-y-1 text-sm">
            <li v-for="list in order.checklists" :key="list.name">
                <p class="font-medium">{{ list.name }}</p>
                <p v-for="item in list.items" :key="item.ulid">{{ item.done ? 'Done' : 'Open' }} · {{ item.label }}</p>
            </li>
        </ul>
    </section>

    <section v-if="can.includes('work-order-notes.add')" class="mt-8 max-w-xl">
        <h2 class="font-semibold text-ink">Notes</h2>
        <ul class="mt-2 space-y-2 text-sm">
            <li v-for="(row, index) in order.notes" :key="index">{{ row.visibility }} · {{ row.body }}</li>
        </ul>
        <form class="mt-3 space-y-3" @submit.prevent="saveNote">
            <Textarea id="note_body" v-model="note.body" label="Note" :error="note.errors.body" />
            <Select id="note_visibility" v-model="note.visibility" label="Who can see it" :options="[{ value: 'internal', label: 'Internal' }, { value: 'customer', label: 'Customer' }]" />
            <Button type="submit" :disabled="note.processing">Save note</Button>
        </form>
    </section>
</template>
