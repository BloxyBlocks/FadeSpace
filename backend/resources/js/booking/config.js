export function readConfig() {
    const node = document.getElementById('booking-config');

    if (!node) {
        return {};
    }

    try {
        return JSON.parse(node.textContent || '{}');
    } catch {
        return {};
    }
}
