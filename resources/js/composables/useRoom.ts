import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { listenToRoom } from '@/lib/echo';
import { request, RequestError } from '@/lib/http';
import type { RoomState } from '@/types/game';

const HEARTBEAT = 5000;
const TICK = 250;

/** The player's view of a room, kept current by the server's notices and a heartbeat. */
export function useRoom(code: string) {
    const state = ref<RoomState | null>(null);
    const gone = ref(false);
    const offline = ref(false);
    const refused = ref('');
    const busy = ref(false);
    const retrying = ref(false);
    const now = ref(0);

    // The server's clock minus this device's.
    let offset = 0;
    let latest = 0;
    let applied = 0;
    let fetchedAt = 0;
    let stop = () => {};
    let timer: ReturnType<typeof setInterval> | undefined;
    let left = false;

    async function load(action?: string, body?: object): Promise<boolean> {
        const current = ++latest;
        fetchedAt = Date.now();

        try {
            const next = await request<RoomState | null>(
                `/salas/${code}/${action ?? 'estado'}`,
                action ? (body ?? {}) : undefined,
            );

            // A slower, older answer must not undo a newer one. One still in flight
            // does not count: the server's notice asks again before a POST returns.
            if (current > applied) {
                applied = current;
                offline.value = false;
                gone.value = next === null;

                if (next) {
                    offset = next.server_now - Date.now();
                    now.value = next.server_now;
                    state.value = next;
                }
            }

            return true;
        } catch (error) {
            const status = error instanceof RequestError ? error.status : 0;

            if (status === 404) {
                gone.value = true;
            } else if (action && status >= 400 && status < 500) {
                refused.value = (error as RequestError).message;
                // What was refused usually means the screen is behind.
                void load();
            } else if (current > applied) {
                offline.value = true;
            }

            return false;
        } finally {
            // Frees the button when a hung retry is overtaken by a newer request.
            if (current === latest) {
                retrying.value = false;
            }
        }
    }

    function reload() {
        if (retrying.value) {
            return;
        }

        retrying.value = true;
        // With every answer slower than the heartbeat, the retry is never the newest.
        void load().finally(() => (retrying.value = false));
    }

    // A refusal is about the screen it happened on.
    watch(
        [() => state.value?.status, () => state.value?.round],
        () => (refused.value = ''),
    );

    async function send(action: string, body?: object) {
        if (busy.value) {
            return false;
        }

        busy.value = true;
        refused.value = '';

        try {
            return await load(action, body);
        } finally {
            busy.value = false;
        }
    }

    const deadline = computed(() => {
        const round = state.value?.current;

        return round?.next_at ?? round?.ends_at ?? null;
    });

    /** Whole seconds until the round or the answer screen is over. */
    const secondsLeft = computed(() =>
        deadline.value === null
            ? 0
            : Math.max(0, Math.ceil((deadline.value - now.value) / 1000)),
    );

    /** The exact time left right now. Not reactive: the clock bar reads it once. */
    const remaining = () =>
        deadline.value === null
            ? 0
            : Math.max(0, (deadline.value - Date.now() - offset) / 1000);

    /** A skip has its own queue, so it does not take the place of `send`. */
    const sendSkip = (round: number) => {
        refused.value = '';

        return load('palpite', { guess: null, round });
    };

    onMounted(async () => {
        void load();

        timer = setInterval(() => {
            if (gone.value) {
                return;
            }

            now.value = Date.now() + offset;
            const since = Date.now() - fetchedAt;
            const due = deadline.value !== null && now.value >= deadline.value;

            // The server only moves on when asked.
            if (since >= HEARTBEAT || (due && since >= 1000)) {
                void load();
            }
        }, TICK);

        const unsubscribe = await listenToRoom(code, () => void load());

        if (left) {
            unsubscribe();
        } else {
            stop = unsubscribe;
        }
    });

    onBeforeUnmount(() => {
        left = true;
        clearInterval(timer);
        stop();
    });

    return {
        state,
        gone,
        offline,
        refused,
        busy,
        retrying,
        secondsLeft,
        remaining,
        send,
        sendSkip,
        reload,
    };
}
