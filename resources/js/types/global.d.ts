import type { AxiosStatic } from 'axios';
import type { PageProps as AppPageProps } from './index';

declare module '@inertiajs/core' {
    interface PageProps extends AppPageProps {}
}

declare global {
    interface Window {
        axios: AxiosStatic;
    }
}

export {};
