export type StatusTone = 'success' | 'warning' | 'danger' | 'info' | 'neutral';

const tones: Record<string, StatusTone> = {
    paid: 'success',
    active: 'success',
    completed: 'success',
    approved: 'success',
    accepted: 'success',
    renewed: 'success',
    received: 'success',
    applied: 'success',
    sent: 'info',
    assigned: 'info',
    in_progress: 'info',
    estimating: 'info',
    proposed: 'info',
    residential: 'info',
    queued: 'info',
    partially_paid: 'warning',
    expiring: 'warning',
    on_hold: 'warning',
    pending: 'warning',
    commercial: 'warning',
    recommended: 'warning',
    required: 'danger',
    skipped: 'warning',
    near: 'warning',
    overdue: 'danger',
    void: 'danger',
    canceled: 'danger',
    cancelled: 'danger',
    expired: 'danger',
    declined: 'danger',
    inactive: 'danger',
    disabled: 'danger',
    lost: 'danger',
    missed: 'danger',
    failed: 'danger',
    over: 'danger',
    draft: 'neutral',
    archived: 'neutral',
    none: 'neutral',
};

export function statusTone(status: string): StatusTone {
    return tones[status] ?? 'neutral';
}

export function statusLabel(status: string): string {
    return status.replaceAll('_', ' ');
}
