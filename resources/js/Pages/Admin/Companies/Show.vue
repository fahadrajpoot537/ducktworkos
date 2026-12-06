<script lang="ts">
import AdminLayout from '@/Layouts/AdminLayout.vue';

export default { layout: AdminLayout };
</script>

<script setup lang="ts">
import Button from '@/Components/ui/Button.vue';
import Card from '@/Components/ui/Card.vue';
import ConfirmDialog from '@/Components/ui/ConfirmDialog.vue';
import Input from '@/Components/ui/Input.vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps<{
    company: {
        ulid: string;
        name: string;
        slug: string;
        status: string;
        plan: string | null;
        timezone: string;
        users_count: number;
        trial_ends_at: string | null;
        created_at: string | null;
        deleted_at: string | null;
        legal_name: string | null;
        email: string | null;
        logo_url: string | null;
    };
}>();

const action = ref<'suspend' | 'activate' | 'delete' | 'restore' | null>(null);
const trial = useForm({ days: 14 });

function run(): void {
    const ulid = props.company.ulid;

    if (action.value === 'suspend') {
        router.post(`/admin/companies/${ulid}/suspend`);
    }

    if (action.value === 'activate') {
        router.post(`/admin/companies/${ulid}/activate`);
    }

    if (action.value === 'delete') {
        router.delete(`/admin/companies/${ulid}`);
    }

    if (action.value === 'restore') {
        router.post(`/admin/companies/${ulid}/restore`);
    }

    action.value = null;
}
</script>

<template>
    <Head :title="company.name" />
    <h1 class="text-2xl font-semibold text-ink">{{ company.name }}</h1>
    <p class="mt-1 text-sm text-muted">{{ company.slug }} · {{ company.status }} · {{ company.users_count }} users · created {{ company.created_at }}</p>
    <Card class="mt-6">
        <img v-if="company.logo_url" :src="company.logo_url" alt="" class="mb-3 h-16 max-w-40 object-contain">
        <p class="text-sm">{{ company.legal_name || 'No legal name' }} · {{ company.email || 'No email' }}</p>
        <p class="mt-2 text-sm text-muted">Timezone {{ company.timezone }}. Trial ends {{ company.trial_ends_at || 'n/a' }}.</p>
    </Card>
    <div class="mt-6 flex flex-wrap gap-3">
        <Button v-if="company.status !== 'suspended'" variant="danger" @click="action = 'suspend'">Suspend</Button>
        <Button v-else @click="action = 'activate'">Activate</Button>
        <Button v-if="!company.deleted_at" variant="ghost" @click="action = 'delete'">Delete</Button>
        <Button v-else variant="accent" @click="action = 'restore'">Restore</Button>
        <Link :href="`/admin/roles?company=${company.ulid}`" class="inline-flex items-center justify-center rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-800">Roles and permissions</Link>
        <Button variant="accent" @click="router.post(`/admin/companies/${company.ulid}/impersonate`)">Login as company admin</Button>
    </div>
    <form class="mt-6 flex max-w-sm flex-col gap-3 sm:flex-row sm:items-end" @submit.prevent="trial.post(`/admin/companies/${company.ulid}/trial`)">
        <Input id="days" v-model="trial.days" label="Extend trial (days)" type="number" :error="trial.errors.days" />
        <Button type="submit" :disabled="trial.processing">Extend</Button>
    </form>
    <ConfirmDialog
        :open="action !== null"
        title="Confirm this change"
        body="This is written to the platform audit log."
        @close="action = null"
        @confirm="run"
    />
</template>
