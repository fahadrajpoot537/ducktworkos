export function formatMoney(cents: number): string {
    const sign = cents < 0 ? '-' : '';
    const abs = Math.abs(cents);

    return `${sign}$${Math.floor(abs / 100).toLocaleString('en-US')}.${String(abs % 100).padStart(2, '0')}`;
}

export function formatDate(value: string | null | undefined): string {
    if (value === null || value === undefined || value === '') {
        return '—';
    }

    const date = new Date(value);

    if (Number.isNaN(date.getTime())) {
        return value;
    }

    return date.toLocaleDateString([], { year: 'numeric', month: 'short', day: 'numeric' });
}

export function formatQuantity(value: string | number): string {
    const number = typeof value === 'number' ? value : Number(value);

    if (Number.isNaN(number)) {
        return String(value);
    }

    return number.toLocaleString('en-US', { maximumFractionDigits: 2 });
}
