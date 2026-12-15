import { describe, expect, it } from 'vitest';
import { isCacheablePath } from '@/offline/cacheable';

describe('service worker cache allow-list', () => {
    it('allows only the signed-in technician job pages', () => {
        expect(isCacheablePath('/app/my-day')).toBe(true);
        expect(isCacheablePath('/app/work-orders/01ARZ3NDEKTSV4RRFFQ69G5FAV')).toBe(true);
        expect(isCacheablePath('/app/my-day?date=2026-12-15')).toBe(true);
    });

    it('never matches admin, billing, pdf, or file downloads', () => {
        expect(isCacheablePath('/admin')).toBe(false);
        expect(isCacheablePath('/admin/settings')).toBe(false);
        expect(isCacheablePath('/app/billing')).toBe(false);
        expect(isCacheablePath('/app/invoices')).toBe(false);
        expect(isCacheablePath('/app/invoices/01ARZ3NDEKTSV4RRFFQ69G5FAV/pdf')).toBe(false);
        expect(isCacheablePath('/app/work-orders/01ARZ3NDEKTSV4RRFFQ69G5FAV/files/01ARZ3NDEKTSV4RRFFQ69G5FAV')).toBe(false);
        expect(isCacheablePath('/app/quotes')).toBe(false);
        expect(isCacheablePath('/app/settings/work-orders')).toBe(false);
        expect(isCacheablePath('/storage/invoices/demo.pdf')).toBe(false);
    });
});
