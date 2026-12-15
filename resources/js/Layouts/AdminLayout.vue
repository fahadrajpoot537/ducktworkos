<script setup lang="ts">
import Avatar from '@/Components/ui/Avatar.vue';
import Drawer from '@/Components/ui/Drawer.vue';
import Dropdown from '@/Components/ui/Dropdown.vue';
import Icon from '@/Components/ui/Icon.vue';
import Toast from '@/Components/ui/Toast.vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

const page = usePage();
const open = ref(false);
const collapsed = ref(typeof window !== 'undefined' && window.localStorage.getItem('admin-sidebar') === 'collapsed');

watch(collapsed, (value) => {
    window.localStorage.setItem('admin-sidebar', value ? 'collapsed' : 'open');
});

const items = [
    { label: 'Overview', href: '/admin', icon: 'dashboard' },
    { label: 'Companies', href: '/admin/companies', icon: 'company' },
    { label: 'Plans', href: '/admin/plans', icon: 'plans' },
    { label: 'Subscriptions', href: '/admin/subscriptions', icon: 'billing' },
    { label: 'Settings', href: '/admin/settings', icon: 'settings' },
    { label: 'Roles', href: '/admin/roles', icon: 'roles' },
    { label: 'Platform users', href: '/admin/users', icon: 'users' },
    { label: 'Audit log', href: '/admin/audit', icon: 'activity' },
];

const toast = computed(() => page.props.flash.success ?? page.props.flash.error);
const tone = computed(() => (page.props.flash.error ? 'error' as const : 'success' as const));
const user = computed(() => page.props.auth.user);
const path = computed(() => page.url.split('?')[0] ?? '/admin');

function active(href: string): boolean {
    if (href === '/admin') {
        return path.value === '/admin';
    }

    return path.value.startsWith(href);
}

function logout(): void {
    router.post('/logout');
}
</script>

<template>
    <div class="flex h-screen overflow-hidden bg-[#E8F3FC] text-brand">
        <div class="flex min-h-0 min-w-0 flex-1">
            <aside class="hidden h-full shrink-0 flex-col overflow-hidden bg-brand text-white lg:flex" :class="collapsed ? 'w-20' : 'w-64'">
                <div class="flex items-center justify-between gap-2 px-4 py-4">
                    <span v-if="!collapsed" class="block h-11 overflow-hidden">
                        <img src="/logo.png" alt="Ductworkos" width="271" height="175" class="-mt-[34px] h-[118px] w-auto max-w-none mix-blend-lighten">
                    </span>
                    <button type="button" class="rounded-md p-1.5 text-white/80" :aria-label="collapsed ? 'Expand menu' : 'Collapse menu'" @click="collapsed = !collapsed">
                        <Icon :name="collapsed ? 'chevron-right' : 'chevron-left'" class="size-4" />
                    </button>
                </div>
                <nav class="scroll-none min-h-0 flex-1 space-y-1 overflow-y-auto px-3">
                    <Link
                        v-for="item in items"
                        :key="item.href"
                        :href="item.href"
                        prefetch
                        :title="item.label"
                        :aria-current="active(item.href) ? 'page' : undefined"
                        class="flex items-center gap-3 rounded-xl px-3.5 py-2 text-sm text-[#E8F3FC] hover:bg-white/10 hover:text-white"
                        :class="[active(item.href) ? 'bg-[#0A1E4D] font-medium text-white shadow-sm' : '', collapsed ? 'justify-center' : '']"
                    >
                        <Icon :name="item.icon" class="size-4" :class="active(item.href) ? 'text-[#FCCA14]' : ''" />
                        <span v-if="!collapsed">{{ item.label }}</span>
                    </Link>
                </nav>
            </aside>
            <div class="flex min-h-0 min-w-0 flex-1 flex-col">
                <header class="flex min-w-0 shrink-0 items-center gap-2 border-b border-line bg-surface px-3 py-3 sm:px-4">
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
                    <span class="min-w-0 truncate text-sm font-semibold text-brand sm:hidden">Admin</span>
                    <span class="hidden shrink-0 rounded-full bg-accent px-3 py-1 text-xs font-bold text-brand sm:inline">Super admin</span>
                    <div class="ml-auto flex shrink-0 items-center gap-2 sm:gap-3">
                        <span class="hidden max-w-40 truncate text-sm font-semibold text-brand sm:inline">{{ user?.name }}</span>
                        <Dropdown>
                            <template #trigger>
                                <Avatar :name="user?.name ?? 'A'" />
                            </template>
                            <p class="px-3 py-2 text-xs text-muted">{{ user?.email }}</p>
                            <button type="button" class="block w-full rounded-lg px-3 py-2 text-left text-sm hover:bg-canvas" @click="logout">Sign out</button>
                        </Dropdown>
                    </div>
                </header>
                <main class="min-h-0 min-w-0 flex-1 overflow-y-auto px-4 py-6 sm:px-8 sm:py-8">
                    <slot />
                </main>
            </div>
        </div>
        <Drawer :open="open" title="Platform" @close="open = false">
            <template #brand>
                <span class="block h-11 w-40 overflow-hidden">
                    <img src="/logo.png" alt="Ductworkos" width="271" height="175" class="-mt-[34px] h-[118px] w-auto max-w-none mix-blend-lighten">
                </span>
            </template>
            <Link
                v-for="item in items"
                :key="item.href"
                :href="item.href"
                class="flex items-center gap-3 py-2 text-sm text-white"
                @click="open = false"
            >
                <Icon :name="item.icon" class="size-4" :class="active(item.href) ? 'text-[#FCCA14]' : ''" />
                {{ item.label }}
            </Link>
            <button type="button" class="mt-6 w-full rounded-lg bg-accent px-3 py-2 text-sm font-semibold text-brand" @click="logout">Sign out</button>
        </Drawer>
        <Toast :message="toast" :tone="tone" />
    </div>
</template>
