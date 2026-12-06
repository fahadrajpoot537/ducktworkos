export function applyFavicon(url: string | null | undefined): void {
    const href = url && url.length > 0 ? url : '/favicon.png';
    let icon = document.querySelector<HTMLLinkElement>("link[rel='icon']");

    if (!icon) {
        icon = document.createElement('link');
        icon.rel = 'icon';
        document.head.appendChild(icon);
    }

    icon.type = href.endsWith('.png') ? 'image/png' : '';
    icon.href = href;
}
