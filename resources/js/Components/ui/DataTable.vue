<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { ref, watch } from 'vue';

const props = defineProps<{
    columns: Array<{ key: string; label: string; sort?: boolean; sortKey?: string }>;
    rows: Array<Record<string, unknown>>;
    search?: string;
    searchPlaceholder?: string;
    only?: string[];
    params?: Record<string, string>;
    links?: Array<{ url: string | null; label: string; active: boolean }>;
    total?: number;
    sort?: string;
    direction?: string;
}>();

const query = ref(props.search ?? '');
let timer = 0;

function pageLabel(label: string): string {
    return label
        .replace(/<[^>]*>/g, '')
        .replaceAll('&amp;', '&')
        .replaceAll('&laquo;', '«')
        .replaceAll('&raquo;', '»');
}

function queryParams(search: string, sort = props.sort ?? '', direction = props.direction ?? ''): Record<string, string> {
    const extra = Object.fromEntries(Object.entries(props.params ?? {}).filter(([, item]) => item !== ''));

    if (search !== '') {
        extra.search = search;
    }

    if (sort !== '') {
        extra.sort = sort;
        extra.direction = direction === 'asc' ? 'asc' : 'desc';
    }

    return extra;
}

function toggleSort(column: { key: string; sortKey?: string }): void {
    const name = column.sortKey ?? column.key;
    const direction = props.sort === name && props.direction === 'asc' ? 'desc' : 'asc';
    router.get(window.location.pathname, queryParams(query.value, name, direction), {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        only: props.only,
    });
}

watch(query, (value) => {
    window.clearTimeout(timer);
    timer = window.setTimeout(() => {
        router.get(window.location.pathname, queryParams(value), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            only: props.only,
        });
    }, 250);
});
</script>

<template>
    <div class="min-w-0 overflow-hidden rounded-xl bg-white shadow-sm">
        <div class="flex flex-col gap-3 border-b border-slate-100 p-4 sm:flex-row sm:items-center">
            <label class="relative block min-w-0 flex-1 text-sm">
                <span class="sr-only">Search</span>
                <svg class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><circle cx="11" cy="11" r="7" /><path d="M20 20l-3-3" /></svg>
                <input
                    v-model="query"
                    type="search"
                    :placeholder="searchPlaceholder ?? 'Search'"
                    class="h-10 w-full rounded-xl border border-slate-200 bg-[#f4f8fd] py-2 pr-4 pl-10 text-sm text-[#0b1b4a] placeholder:text-slate-400 focus:border-brand focus:outline-none"
                >
            </label>
            <slot name="filters" />
        </div>
        <ul class="divide-y divide-slate-100 md:hidden">
            <li v-if="rows.length === 0" class="px-4 py-14 text-center text-sm text-slate-400">Nothing here yet.</li>
            <li v-for="(row, index) in rows" :key="`card-${String(row.ulid ?? index)}`" class="space-y-2 px-4 py-3">
                <div v-for="column in columns" :key="column.key" class="flex items-start justify-between gap-3 text-sm">
                    <span class="shrink-0 pt-0.5 text-[11px] font-semibold tracking-wide text-slate-400 uppercase">{{ column.label }}</span>
                    <div class="min-w-0 text-right break-words text-[#0b1b4a]">
                        <slot :name="`cell-${column.key}`" :row="row" :value="row[column.key]">{{ row[column.key] ?? '—' }}</slot>
                    </div>
                </div>
                <div class="flex justify-end pt-1">
                    <slot name="actions" :row="row" />
                </div>
            </li>
        </ul>
        <div class="hidden max-w-full overflow-x-auto md:block">
            <table class="w-full min-w-[40rem] text-left text-sm">
                <thead class="text-[10px] tracking-[0.5px] text-brand/60 uppercase">
                    <tr class="border-b border-brand/10">
                        <th v-for="column in columns" :key="column.key" class="px-4 py-2.5 font-bold">
                            <button v-if="column.sort" type="button" class="inline-flex items-center gap-1" @click="toggleSort(column)">
                                {{ column.label }}
                                <span v-if="sort === (column.sortKey ?? column.key)" class="text-brand">{{ direction === 'asc' ? '↑' : '↓' }}</span>
                            </button>
                            <template v-else>{{ column.label }}</template>
                        </th>
                        <th class="px-4 py-3 font-semibold"><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-if="rows.length === 0">
                        <td :colspan="columns.length + 1" class="px-4 py-14 text-center text-slate-400">Nothing here yet.</td>
                    </tr>
                    <tr v-for="(row, index) in rows" :key="String(row.ulid ?? index)" class="border-t border-brand/10">
                        <td v-for="column in columns" :key="column.key" class="px-4 py-3 text-[#0b1b4a]">
                            <slot :name="`cell-${column.key}`" :row="row" :value="row[column.key]">{{ row[column.key] ?? '—' }}</slot>
                        </td>
                        <td class="px-4 py-3 text-right">
                            <slot name="actions" :row="row" />
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <div v-if="links" class="flex flex-col gap-3 border-t border-slate-100 px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
            <p v-if="total !== undefined" class="text-xs text-slate-500">Showing {{ rows.length }} of {{ total }}</p>
            <nav class="flex flex-wrap gap-2" aria-label="Pagination">
            <template v-for="(link, index) in links" :key="index">
                <Link
                    v-if="link.url"
                    :href="link.url"
                    preserve-scroll
                    class="rounded-md px-3 py-1 text-sm"
                    :class="link.active ? 'bg-brand text-white' : 'bg-surface text-ink ring-1 ring-line'"
                >
                    {{ pageLabel(link.label) }}
                </Link>
                <span v-else class="rounded-md px-3 py-1 text-sm text-muted">
                    {{ pageLabel(link.label) }}
                </span>
            </template>
            </nav>
        </div>
    </div>
</template>
