<script setup lang="ts">
defineProps<{ name: string }>();
</script>

<template>
    <svg class="shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <template v-if="name === 'dashboard'">
            <rect x="3" y="3" width="7" height="7" rx="1.5" />
            <rect x="14" y="3" width="7" height="7" rx="1.5" />
            <rect x="3" y="14" width="7" height="7" rx="1.5" />
            <rect x="14" y="14" width="7" height="7" rx="1.5" />
        </template>
        <template v-else-if="name === 'customers'">
            <path d="M4 20V7.5A1.5 1.5 0 0 1 5.5 6H11v14" />
            <path d="M11 10h7.5A1.5 1.5 0 0 1 20 11.5V20" />
            <path d="M3 20h18M7 9h2M7 13h2M14 13h2M14 16h2" />
        </template>
        <template v-else-if="name === 'locations'">
            <path d="M12 21s7-6.2 7-11a7 7 0 1 0-14 0c0 4.8 7 11 7 11z" />
            <circle cx="12" cy="10" r="2.2" />
        </template>
        <template v-else-if="name === 'scan'">
            <path d="M4 8V6.5A1.5 1.5 0 0 1 5.5 5H8" />
            <path d="M16 5h2.5A1.5 1.5 0 0 1 20 6.5V8" />
            <path d="M20 16v1.5a1.5 1.5 0 0 1-1.5 1.5H16" />
            <path d="M8 19H5.5A1.5 1.5 0 0 1 4 17.5V16" />
            <path d="M7 12h10" />
        </template>
        <template v-else-if="name === 'equipment'">
            <path d="M8 7h8l1 3H7l1-3z" />
            <path d="M6 10h12v8a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2v-8z" />
            <path d="M10 14h4" />
        </template>
        <template v-else-if="name === 'technicians'">
            <path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l2.1-2.1a4 4 0 0 1-5.4 5.4L8.2 19a2 2 0 0 1-2.8 0 2 2 0 0 1 0-2.8l6.2-6.2a4 4 0 0 1 5.4-5.4l-2.3 1.7z" />
        </template>
        <template v-else-if="name === 'users'">
            <circle cx="9" cy="8" r="3" />
            <path d="M3.5 19c.7-2.6 2.8-4 5.5-4s4.8 1.4 5.5 4" />
            <circle cx="17" cy="9" r="2.2" />
            <path d="M16.2 15c1.8.2 3.2 1.2 3.8 3" />
        </template>
        <template v-else-if="name === 'billing'">
            <rect x="3" y="6" width="18" height="12" rx="2" />
            <path d="M3 10h18M7 15h4" />
        </template>
        <template v-else-if="name === 'seats'">
            <path d="M6 19v-2a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v2" />
            <path d="M7 11V7a2 2 0 0 1 2-2h6a2 2 0 0 1 2 2v4" />
            <path d="M4 11h16" />
        </template>
        <template v-else-if="name === 'roles'">
            <path d="M12 3 5 6v6c0 4.2 2.9 7.2 7 8.5 4.1-1.3 7-4.3 7-8.5V6l-7-3z" />
            <path d="M9 12l2 2 4-4" />
        </template>
        <template v-else-if="name === 'company'">
            <path d="M4 20V6.5A1.5 1.5 0 0 1 5.5 5H12v15" />
            <path d="M12 9h6.5A1.5 1.5 0 0 1 20 10.5V20" />
            <path d="M3 20h18M8 8h2M8 12h2M8 16h2" />
        </template>
        <template v-else-if="name === 'settings'">
            <circle cx="12" cy="12" r="3" />
            <path d="M12 3v2.2M12 18.8V21M3 12h2.2M18.8 12H21M5.6 5.6l1.6 1.6M16.8 16.8l1.6 1.6M18.4 5.6l-1.6 1.6M7.2 16.8l-1.6 1.6" />
        </template>
        <template v-else-if="name === 'branding'">
            <circle cx="12" cy="12" r="8" />
            <path d="M12 4a8 8 0 0 1 0 16c-1.5 0-2.5-1.2-2.5-2.6 0-1 .8-1.6 1.6-1.6H13a2.2 2.2 0 0 0 0-4.4h-1a2 2 0 0 1-2-2C10 6.2 10.8 4 12 4z" />
        </template>
        <template v-else-if="name === 'search'">
            <circle cx="11" cy="11" r="6" />
            <path d="M20 20l-3.5-3.5" />
        </template>
        <template v-else-if="name === 'invite'">
            <rect x="3" y="5" width="18" height="14" rx="2" />
            <path d="m4 7 8 6 8-6" />
        </template>
        <template v-else-if="name === 'attention'">
            <path d="M12 4 3.5 19h17L12 4z" />
            <path d="M12 10v4M12 17h.01" />
        </template>
        <template v-else-if="name === 'activity'">
            <circle cx="12" cy="12" r="8" />
            <path d="M12 8v4l3 2" />
        </template>
        <template v-else-if="name === 'flag'">
            <path d="M5 21V4" />
            <path d="M5 5h11l-2 3 2 3H5" />
        </template>
        <template v-else-if="name === 'plans'">
            <path d="M8 4h8a2 2 0 0 1 2 2v14l-6-3-6 3V6a2 2 0 0 1 2-2z" />
            <path d="M9 9h6M9 13h4" />
        </template>
        <template v-else-if="name === 'chevron-left'">
            <path d="M15 6 9 12l6 6" />
        </template>
        <template v-else-if="name === 'chevron-right'">
            <path d="m9 6 6 6-6 6" />
        </template>
        <template v-else>
            <circle cx="12" cy="12" r="8" />
        </template>
    </svg>
</template>
