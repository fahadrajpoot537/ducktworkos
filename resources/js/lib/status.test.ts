import { describe, expect, it } from 'vitest';
import { statusLabel, statusTone } from './status';

describe('status map', () => {
    it('uses one tone for each stored status', () => {
        expect(statusTone('paid')).toBe('success');
        expect(statusTone('in_progress')).toBe('info');
        expect(statusTone('partially_paid')).toBe('warning');
        expect(statusTone('overdue')).toBe('danger');
        expect(statusTone('draft')).toBe('neutral');
        expect(statusTone('something-new')).toBe('neutral');
    });

    it('turns stored values into words', () => {
        expect(statusLabel('partially_paid')).toBe('partially paid');
    });
});
