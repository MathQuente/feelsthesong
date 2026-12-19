/**
 * Calls back when the room changes. Loaded on demand: neither library runs during
 * server rendering. Without it the room still updates on its heartbeat.
 */
export async function listenToRoom(
    code: string,
    changed: () => void,
): Promise<() => void> {
    const key = import.meta.env.VITE_REVERB_APP_KEY;

    if (!key) {
        return () => {};
    }

    const [{ default: Echo }, { default: Pusher }] = await Promise.all([
        import('laravel-echo'),
        import('pusher-js'),
    ]);
    const port = Number(import.meta.env.VITE_REVERB_PORT ?? 8081);
    const echo = new Echo({
        broadcaster: 'reverb',
        key,
        Pusher,
        // The host of the page, so a phone on the same network reaches this computer.
        wsHost: window.location.hostname,
        wsPort: port,
        wssPort: port,
        forceTLS: import.meta.env.VITE_REVERB_SCHEME === 'https',
        enabledTransports: ['ws', 'wss'],
    });

    echo.channel(`room.${code}`).listen('.updated', changed);

    return () => echo.disconnect();
}
