import { notify } from '@/notices';
import { createInertiaApp, router } from '@inertiajs/vue3';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createApp, h, type DefineComponent } from 'vue';
import axios from 'axios';

window.axios = axios;
window.axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest';

const appName = import.meta.env.VITE_APP_NAME || 'UnitLedger';

createInertiaApp({
    title: (title) => (title ? `${title} · ${appName}` : appName),
    resolve: (name) =>
        resolvePageComponent(
            `./Pages/${name}.vue`,
            import.meta.glob<DefineComponent>('./Pages/**/*.vue'),
        ),
    setup({ el, App, props, plugin }) {
        createApp({ render: () => h(App, props) })
            .use(plugin)
            .mount(el);
    },
    progress: {
        color: 'var(--brand-yellow)',
        includeCSS: false,
        showSpinner: false,
        delay: 150,
    },
});

router.on('invalid', (event) => {
    event.preventDefault();
    const status = event.detail.response.status;

    if (status === 419) {
        notify('Your session expired. Please refresh and try again.', 'warning');

        return;
    }

    if (status === 429) {
        notify('Too many requests. Wait a moment and try again.', 'warning');

        return;
    }

    if (status >= 500) {
        notify('We could not save your changes. Please try again.', 'error');
    }
});

router.on('exception', () => {
    notify('We could not reach Ductworkos. Check your connection and try again.', 'error');

    return false;
});
