import { reactive } from 'vue';

export const notices = reactive<{
    message: string | null;
    tone: 'success' | 'error' | 'warning';
}>({
    message: null,
    tone: 'success',
});

export function notify(message: string, tone: 'success' | 'error' | 'warning' = 'error'): void {
    notices.message = message;
    notices.tone = tone;
}
