<script lang="ts">
import AdminLayout from '@/Layouts/AdminLayout.vue';

export default { layout: AdminLayout };
</script>

<script setup lang="ts">
import Badge from '@/Components/ui/Badge.vue';
import Button from '@/Components/ui/Button.vue';
import Card from '@/Components/ui/Card.vue';
import Input from '@/Components/ui/Input.vue';
import PermissionMatrix from '@/Components/ui/PermissionMatrix.vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ref, watch } from 'vue';

const props = defineProps<{
    companies: Array<{ ulid: string; name: string; status: string }>;
    selected: { ulid: string; name: string; status: string } | null;
    roles: Array<{ name: string; locked: boolean; permissions: string[] }>;
    catalog: Record<string, string[]>;
    labels?: Record<string, string>;
    group_titles?: Record<string, string>;
    filters: { search: string };
}>();

const search = ref(props.filters.search);
const drafts = ref<Record<string, string[]>>({});
const saving = ref('');
const created = useForm({ name: '', permissions: [] as string[] });
let timer = 0;

watch(() => props.roles, (roles) => {
    const next: Record<string, string[]> = {};

    for (const role of roles) {
        next[role.name] = [...role.permissions];
    }

    drafts.value = next;
}, { immediate: true });

watch(search, () => {
    window.clearTimeout(timer);
    timer = window.setTimeout(() => {
        router.get('/admin/roles', {
            search: search.value,
            company: props.selected?.ulid,
        }, {
            preserveState: true,
            replace: true,
            only: ['companies', 'filters'],
        });
    }, 250);
});

function companyHref(ulid: string): string {
    const params = new URLSearchParams();
    params.set('company', ulid);

    if (search.value !== '') {
        params.set('search', search.value);
    }

    return `/admin/roles?${params.toString()}`;
}

function save(name: string): void {
    if (props.selected === null) {
        return;
    }

    saving.value = name;
    router.put(`/admin/companies/${props.selected.ulid}/roles/${name}`, {
        permissions: drafts.value[name] ?? [],
    }, {
        preserveScroll: true,
        onFinish: () => {
            saving.value = '';
        },
    });
}

function createRole(): void {
    if (props.selected === null) {
        return;
    }

    created.post(`/admin/companies/${props.selected.ulid}/roles`, { preserveScroll: true });
}
</script>

<template>
    <Head title="Roles and permissions" />
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-semibold text-ink">Roles and permissions</h1>
            <p class="mt-1 max-w-2xl text-sm text-muted">Pick a company, then decide what each role can do. The admin role always keeps every permission.</p>
        </div>
        <Badge tone="accent">{{ companies.length }} companies</Badge>
    </div>

    <Card class="mt-6">
        <Input id="company-search" v-model="search" label="Find a company" />
        <div v-if="companies.length === 0" class="mt-4 text-sm text-muted">No company matches that search.</div>
        <div v-else class="mt-4 flex gap-2 overflow-x-auto pb-1">
            <Link
                v-for="company in companies"
                :key="company.ulid"
                :href="companyHref(company.ulid)"
                prefetch
                class="shrink-0 rounded-lg px-3 py-2 text-left text-sm"
                :class="selected?.ulid === company.ulid ? 'bg-brand text-white' : 'bg-canvas text-ink ring-1 ring-line hover:bg-surface'"
            >
                <span class="block font-semibold">{{ company.name }}</span>
                <span class="text-xs capitalize" :class="selected?.ulid === company.ulid ? 'text-white/70' : 'text-muted'">{{ company.status }}</span>
            </Link>
        </div>
    </Card>

    <div v-if="selected" class="mt-6">
        <div class="flex items-center gap-3">
            <h2 class="text-lg font-semibold text-ink">{{ selected.name }}</h2>
            <Badge>{{ selected.status }}</Badge>
        </div>
        <div class="mt-4 space-y-4">
            <Card v-for="role in roles" :key="role.name">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h3 class="text-lg font-semibold capitalize">{{ role.name }}</h3>
                    <span class="text-xs font-semibold text-muted">
                        {{ role.name === 'admin' ? 'Every permission' : `${drafts[role.name]?.length ?? 0} selected` }}
                    </span>
                </div>
                <form class="mt-4" @submit.prevent="save(role.name)">
                    <PermissionMatrix
                        :model-value="drafts[role.name] ?? []"
                        :groups="catalog"
                        :labels="labels"
                        :group-titles="group_titles"
                        :locked="role.name === 'admin'"
                        @update:model-value="drafts[role.name] = $event"
                    />
                    <Button v-if="role.name !== 'admin'" class="mt-4" type="submit" :disabled="saving === role.name">
                        Save {{ role.name }}
                    </Button>
                </form>
            </Card>
        </div>
        <Card class="mt-6">
            <h2 class="text-lg font-semibold">Custom role</h2>
            <p class="mt-1 text-sm text-muted">Use a short lowercase name, such as billing-clerk. System names stay reserved.</p>
            <form class="mt-4 space-y-4" @submit.prevent="createRole">
                <Input id="role-name" v-model="created.name" label="Name" :error="created.errors.name" />
                <PermissionMatrix v-model="created.permissions" :groups="catalog" :labels="labels" :group-titles="group_titles" />
                <Button type="submit" :disabled="created.processing">Create role</Button>
            </form>
        </Card>
    </div>
    <Card v-else class="mt-6">
        <p class="text-sm text-muted">Select a company to edit its roles.</p>
    </Card>
</template>
