<script setup lang="ts">
import OfflineStatus from '@/Components/OfflineStatus.vue';
import Avatar from '@/Components/ui/Avatar.vue';
import Drawer from '@/Components/ui/Drawer.vue';
import Dropdown from '@/Components/ui/Dropdown.vue';
import Icon from '@/Components/ui/Icon.vue';
import Toast from '@/Components/ui/Toast.vue';
import { applyFavicon } from '@/favicon';
import { notices } from '@/notices';
import { Link, router, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import { prepareLogout, startOffline } from '@/offline/register';
import { computed, ref, watch } from 'vue';

const page = usePage();

watch(() => {
    const user = page.props.auth?.user;

    return user?.company_ulid ? `${user.ulid}:${user.company_ulid}` : '';
}, (value) => {
    if (value === '') {
        return;
    }

    const [ulid, company] = value.split(':');

    if (ulid && company) {
        startOffline(ulid, company);
    }
}, { immediate: true });
const logoBroken = ref(false);

watch(() => page.props.branding?.logo_url, () => {
    logoBroken.value = false;
});

watch(() => page.props.branding, (branding) => {
    if (!branding?.primary || !branding.accent) {
        return;
    }

    document.documentElement.style.setProperty('--color-brand', branding.primary);
    document.documentElement.style.setProperty('--brand-navy', branding.primary);
    document.documentElement.style.setProperty('--color-accent', branding.accent);
    document.documentElement.style.setProperty('--brand-yellow', branding.accent);

    applyFavicon(branding.favicon_url);
}, { immediate: true });
const open = ref(false);
const collapsed = ref(typeof window !== 'undefined' && window.localStorage.getItem('sidebar') === 'collapsed');

watch(collapsed, (value) => {
    window.localStorage.setItem('sidebar', value ? 'collapsed' : 'open');
});

const can = computed(() => page.props.auth?.can ?? []);
const lock = computed(() => page.props.subscription_lock ?? { locked: false, allowed_routes: [], message: '' });
const items = computed(() => [
    { label: 'Dashboard', href: '/app', route: 'app.dashboard', permission: null, icon: 'dashboard' },
    { label: 'Customers', href: '/app/customers', route: 'app.customers.index', permission: 'customers.view', icon: 'customers' },
    { label: 'Equipment', href: '/app/equipment', route: 'app.equipment.index', permission: 'equipment.view', icon: 'equipment' },
    { label: 'Work orders', href: '/app/work-orders', route: 'app.work-orders.index', permission: 'work-orders.view', icon: 'equipment' },
    { label: 'Dispatch', href: '/app/dispatch', route: 'app.dispatch.index', permission: 'dispatch.view', icon: 'technicians' },
    { label: 'My day', href: '/app/my-day', route: 'app.my-day', permission: 'work-orders.view', icon: 'equipment' },
    { label: 'Agreements', href: '/app/agreements', route: 'app.agreements.index', permission: 'agreements.view', icon: 'billing' },
    { label: 'Projects', href: '/app/projects', route: 'app.projects.index', permission: 'projects.view', icon: 'billing' },
    { label: 'Reports', href: '/app/reports/jobs-losing-money', route: 'app.reports.losing-jobs', permission: 'profitability.view', icon: 'dashboard' },
    { label: 'Renewals', href: '/app/agreements/renewals', route: 'app.agreements.renewals', permission: 'agreements.view', icon: 'billing' },
    { label: 'Agreement health', href: '/app/agreements/health', route: 'app.agreements.health', permission: 'agreements.view', icon: 'dashboard' },
    { label: 'Quotes', href: '/app/quotes', route: 'app.quotes.index', permission: 'quotes.view', icon: 'billing' },
    { label: 'Invoices', href: '/app/invoices', route: 'app.invoices.index', permission: 'service-invoices.view', icon: 'billing' },
    { label: 'Notifications', href: '/app/notifications', route: 'app.notifications.index', permission: 'audit.view', icon: 'settings' },
    { label: 'Scan', href: '/app/scan', route: 'app.scan', permission: 'equipment.view', icon: 'scan' },
    { label: 'Technicians', href: '/app/technicians', route: 'app.technicians.index', permission: 'technicians.view', icon: 'technicians' },
    { label: 'Users', href: '/app/users', route: 'app.users.index', permission: 'users.manage', icon: 'users' },
    { label: 'Billing', href: '/app/settings/billing', route: 'app.billing.show', permission: 'subscription.view', icon: 'billing' },
    { label: 'Roles', href: '/app/roles', route: 'app.roles.index', permission: 'roles.manage', icon: 'roles' },
    { label: 'Company', href: '/app/settings/profile', route: 'app.profile.edit', permission: 'company.update', icon: 'company' },
    { label: 'Settings', href: '/app/settings/workspace', route: 'app.settings.edit', permission: 'settings.update', icon: 'settings' },
    { label: 'Job settings', href: '/app/settings/work-orders', route: 'app.work-order-settings.index', permission: 'work-order-types.manage', icon: 'settings' },
    { label: 'Agreement settings', href: '/app/settings/agreements', route: 'app.agreement-settings.index', permission: 'agreement-templates.manage', icon: 'settings' },
    { label: 'Project settings', href: '/app/settings/projects', route: 'app.project-settings.index', permission: 'settings.update', icon: 'settings' },
    { label: 'Equipment types', href: '/app/settings/equipment-types', route: 'app.equipment-types.index', permission: 'equipment-types.manage', icon: 'equipment' },
    { label: 'Refrigerants', href: '/app/settings/refrigerants', route: 'app.refrigerants.index', permission: 'refrigerant-types.manage', icon: 'equipment' },
    { label: 'Branding', href: '/app/settings/branding', route: 'app.branding.edit', permission: 'branding.update', icon: 'branding' },
].filter((item) => item.permission === null || can.value.includes(item.permission)));

function itemOpen(route: string): boolean {
    return !lock.value.locked || lock.value.allowed_routes.includes(route);
}

function itemCurrent(href: string, route: string): boolean {
    if (lock.value.locked) {
        return route === 'app.billing.show';
    }

    if (href === '/app/agreements') {
        return page.url === '/app/agreements' || /^\/app\/agreements\/(?!create|renewals|health)/.test(page.url);
    }

    if (href === '/app/projects') {
        return page.url === '/app/projects' || /^\/app\/projects\/(?!create)/.test(page.url);
    }

    return page.url.startsWith(href) && (href !== '/app' || page.url === '/app');
}

async function logout(): Promise<void> {
    if (await prepareLogout()) {
        router.post('/logout');
    }
}

type SearchHit = { type: string; label: string; detail: string; href: string };

const search = ref('');
const searchHits = ref<SearchHit[]>([]);
const searchOpen = ref(false);
const searchIndex = ref(0);
let searchTimer = 0;

watch(search, (value) => {
    window.clearTimeout(searchTimer);
    const term = value.trim();

    if (term.length < 2) {
        searchHits.value = [];
        searchOpen.value = false;

        return;
    }

    searchTimer = window.setTimeout(async () => {
        const response = await axios.get('/app/search', { params: { q: term } });
        const hits = response.data?.results;

        searchHits.value = Array.isArray(hits) ? hits : [];
        searchIndex.value = 0;
        searchOpen.value = true;
    }, 200);
});

watch(() => page.url, () => {
    search.value = '';
    searchHits.value = [];
    searchOpen.value = false;
});

function closeSearch(): void {
    window.setTimeout(() => {
        searchOpen.value = false;
    }, 150);
}

function openHit(hit: SearchHit | undefined): void {
    if (!hit) {
        return;
    }

    searchOpen.value = false;
    router.visit(hit.href);
}

function onSearchKey(event: KeyboardEvent): void {
    if (event.key === 'ArrowDown') {
        event.preventDefault();
        searchIndex.value = Math.min(searchIndex.value + 1, Math.max(searchHits.value.length - 1, 0));
    }

    if (event.key === 'ArrowUp') {
        event.preventDefault();
        searchIndex.value = Math.max(searchIndex.value - 1, 0);
    }

    if (event.key === 'Enter') {
        event.preventDefault();
        openHit(searchHits.value[searchIndex.value]);
    }

    if (event.key === 'Escape') {
        searchOpen.value = false;
    }
}

const toast = computed(() => notices.message ?? page.props.flash?.success ?? page.props.flash?.error ?? null);
const tone = computed(() => (notices.message ? notices.tone : page.props.flash?.error ? 'error' as const : 'success' as const));
</script>

<template>
    <div class="flex h-screen flex-col overflow-hidden bg-[#E8F3FC] text-brand">
        <p v-if="page.props.subscription_warning" class="bg-accent px-4 py-2 text-sm font-semibold text-brand">
            {{ page.props.subscription_warning }}
        </p>
        <p v-if="page.props.flash?.project" class="bg-white px-4 py-2 text-sm text-brand">
            {{ page.props.flash.project.message }}
            <Link class="font-semibold underline" :href="page.props.flash.project.href">{{ page.props.flash.project.number }}</Link>
        </p>
        <div
            v-if="page.props.impersonation?.active"
            class="flex items-center justify-between bg-accent px-4 py-2 text-sm font-semibold text-brand"
        >
            <span>You are viewing this company as its admin.</span>
            <button type="button" class="underline" @click="router.post('/impersonation/stop')">Stop impersonating</button>
        </div>
        <div class="flex min-h-0 min-w-0 flex-1 overflow-x-clip">
            <aside class="hidden h-full shrink-0 flex-col overflow-hidden bg-brand text-white lg:flex" :class="collapsed ? 'w-20' : 'w-64'">
                <div class="flex items-center justify-between gap-2 px-4 py-4">
                    <img v-if="!collapsed && page.props.branding?.logo_url && !logoBroken" :src="page.props.branding.logo_url" alt="" class="h-10 max-w-36 object-contain" @error="logoBroken = true">
                    <span v-else-if="!collapsed" class="block h-11 overflow-hidden">
                        <img src="/logo.png" alt="Ductworkos" width="271" height="175" class="-mt-[34px] h-[118px] w-auto max-w-none mix-blend-lighten">
                    </span>
                    <button type="button" class="rounded-md p-1.5 text-white/80" :aria-label="collapsed ? 'Expand menu' : 'Collapse menu'" @click="collapsed = !collapsed">
                        <Icon :name="collapsed ? 'chevron-right' : 'chevron-left'" class="size-4" />
                    </button>
                </div>
                <p v-if="!collapsed && page.props.auth?.user?.company_name" class="truncate px-4 pb-3 text-xs font-medium text-white/70">
                    {{ page.props.auth.user.company_name }}
                </p>
                <nav class="scroll-none min-h-0 flex-1 space-y-1 overflow-y-auto px-3">
                    <Link
                        v-for="item in items.filter((entry) => itemOpen(entry.route))"
                        :key="item.href"
                        :href="item.href"
                        prefetch
                        class="flex items-center gap-3 rounded-xl px-3.5 py-2 text-sm text-[#E8F3FC] hover:bg-white/10 hover:text-white"
                        :class="[itemCurrent(item.href, item.route) ? 'bg-[#0A1E4D] font-medium text-white shadow-sm' : '', collapsed ? 'justify-center' : '']"
                        :title="item.label"
                    >
                        <Icon :name="item.icon" class="size-4" :class="itemCurrent(item.href, item.route) ? 'text-[#FCCA14]' : ''" />
                        <span v-if="!collapsed">{{ item.label }}</span>
                    </Link>
                    <span
                        v-for="item in items.filter((entry) => !itemOpen(entry.route))"
                        :key="item.href"
                        class="flex cursor-not-allowed items-center gap-3 rounded-xl px-3.5 py-2 text-sm text-white/40"
                        :class="collapsed ? 'justify-center' : ''"
                        aria-disabled="true"
                    >
                        <Icon :name="item.icon" class="size-4" />
                        <span v-if="!collapsed">{{ item.label }}</span>
                    </span>
                </nav>
            </aside>
            <div class="flex min-h-0 min-w-0 flex-1 flex-col">
                <header class="flex h-16 min-w-0 shrink-0 items-center justify-between gap-3 border-b border-white/60 px-4 sm:px-8">
                    <button
                        type="button"
                        class="inline-flex size-9 items-center justify-center rounded-lg text-ink lg:hidden"
                        :aria-expanded="open"
                        :aria-label="open ? 'Close menu' : 'Open menu'"
                        @click="open = !open"
                    >
                        <svg v-if="!open" class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                            <path stroke-linecap="round" d="M4 7h16M4 12h16M4 17h16" />
                        </svg>
                        <svg v-else class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                            <path stroke-linecap="round" d="M6 6l12 12M18 6L6 18" />
                        </svg>
                    </button>
                    <div class="relative min-w-0 flex-1">
                        <Icon name="search" class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-slate-400" />
                        <input
                            v-model="search"
                            type="search"
                            placeholder="Search customers, equipment, technicians"
                            class="h-9 w-full max-w-80 rounded-xl bg-white py-2 pr-4 pl-10 text-sm text-brand placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-brand/20"
                            aria-label="Search"
                            autocomplete="off"
                            @focus="searchOpen = searchHits.length > 0"
                            @keydown="onSearchKey"
                            @blur="closeSearch"
                        >
                        <ul v-if="searchOpen" class="absolute top-11 z-30 max-h-80 w-full max-w-xl overflow-y-auto rounded-xl bg-white py-1 text-sm shadow-lg ring-1 ring-slate-200">
                            <li v-if="searchHits.length === 0" class="px-3 py-2 text-slate-500">No matches.</li>
                            <li v-for="(hit, index) in searchHits" :key="hit.href + hit.type">
                                <button
                                    type="button"
                                    class="flex w-full items-start gap-3 px-3 py-2 text-left"
                                    :class="index === searchIndex ? 'bg-[#E8F3FC]' : 'hover:bg-[#f7faff]'"
                                    @mousedown.prevent="openHit(hit)"
                                >
                                    <span class="mt-0.5 w-20 shrink-0 text-[11px] font-semibold tracking-wide text-slate-400 uppercase">{{ hit.type }}</span>
                                    <span class="min-w-0">
                                        <span class="block truncate font-semibold text-[#0b1b4a]">{{ hit.label }}</span>
                                        <span class="block truncate text-xs text-slate-500">{{ hit.detail }}</span>
                                    </span>
                                </button>
                            </li>
                        </ul>
                    </div>
                    <div class="ml-auto flex items-center gap-3">
                        <OfflineStatus />
                        <div class="hidden max-w-48 text-right leading-tight sm:block">
                            <p class="truncate text-sm font-semibold text-brand">{{ page.props.auth?.user?.name }}</p>
                            <p v-if="page.props.auth?.user?.company_name" class="truncate text-xs text-slate-500">{{ page.props.auth.user.company_name }}</p>
                        </div>
                        <Dropdown>
                            <template #trigger>
                                <Avatar :name="page.props.auth?.user?.name ?? 'U'" />
                            </template>
                            <div class="px-3 py-2">
                                <p class="text-sm font-semibold text-brand">{{ page.props.auth?.user?.name }}</p>
                                <p v-if="page.props.auth?.user?.company_name" class="text-xs text-slate-500">{{ page.props.auth.user.company_name }}</p>
                            </div>
                            <button type="button" class="block w-full rounded-lg px-3 py-2 text-left text-sm hover:bg-canvas" @click="logout">Sign out</button>
                        </Dropdown>
                    </div>
                </header>
                <main class="min-h-0 min-w-0 flex-1 overflow-x-hidden overflow-y-auto px-4 py-6 sm:px-6">
                    <slot />
                </main>
            </div>
        </div>
        <Drawer :open="open" @close="open = false">
            <template #brand>
                <img v-if="page.props.branding?.logo_url && !logoBroken" :src="page.props.branding.logo_url" alt="" class="h-10 max-w-36 object-contain" @error="logoBroken = true">
                <span v-else class="block h-11 overflow-hidden">
                    <img src="/logo.png" alt="Ductworkos" width="271" height="175" class="-mt-[34px] h-[118px] w-auto max-w-none mix-blend-lighten">
                </span>
                <p v-if="page.props.auth?.user?.company_name" class="mt-2 text-sm font-semibold text-white">{{ page.props.auth.user.company_name }}</p>
            </template>
            <Link v-for="item in items.filter((entry) => itemOpen(entry.route))" :key="item.href" :href="item.href" class="flex items-center gap-3 py-2 text-sm text-white" @click="open = false">
                <Icon :name="item.icon" class="size-4" :class="itemCurrent(item.href, item.route) ? 'text-[#FCCA14]' : ''" />
                {{ item.label }}
            </Link>
            <span v-for="item in items.filter((entry) => !itemOpen(entry.route))" :key="item.href" class="flex cursor-not-allowed items-center gap-3 py-2 text-sm text-white/40" aria-disabled="true">
                <Icon :name="item.icon" class="size-4" />
                {{ item.label }}
            </span>
        </Drawer>
        <Toast :message="toast" :tone="tone" :reference="page.props.flash?.reference" @close="notices.message = null" />
    </div>
</template>
