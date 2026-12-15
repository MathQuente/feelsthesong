import { ref, watch } from 'vue';
import type {
    GameStatus,
    Guess,
    Hint,
    Near,
    RoundState,
    Song,
} from '@/types/game';

export const DURATIONS = [0.5, 1, 2, 5, 7, 9];
export const MAX_ATTEMPTS = DURATIONS.length;

const resultKey = (id: number) => `guess-the-audio:result:${id}`;

function loadGuesses(id: number): Guess[] {
    try {
        const stored = JSON.parse(
            window.localStorage.getItem(resultKey(id)) ?? '{}',
        );

        return Array.isArray(stored.guesses) ? stored.guesses : [];
    } catch {
        return [];
    }
}

/** How a day went on this browser, for the day picker. */
export function savedResult(id: number): GameStatus | null {
    if (!loadGuesses(id).length) {
        return null;
    }

    // Rounds saved before the status was stored count as in progress.
    const stored = JSON.parse(window.localStorage.getItem(resultKey(id))!);

    return stored.status ?? 'playing';
}

/** The server judges the guesses, so the answer only arrives when the round ends. */
export function useGameState(challengeId: () => number) {
    const attempts = ref(0);
    const guesses = ref<Guess[]>([]);
    const status = ref<GameStatus>('playing');
    const near = ref<Near[]>([]);
    const hints = ref<Hint[]>([]);
    const song = ref<Song | null>(null);
    const busy = ref(false);
    // A saved round is unknown until the server judges it again.
    const restoring = ref(false);
    const failed = ref(false);
    // True only for a win that happened now, so reloading does not replay the effect.
    const justWon = ref(false);

    let latest = 0;
    let pending: Guess[] = [];

    async function send(next: Guess[], live = true) {
        const current = ++latest;
        const id = challengeId();

        pending = next;
        busy.value = true;
        failed.value = false;

        try {
            const query = next
                .map((guess) => `guesses[]=${encodeURIComponent(guess ?? '')}`)
                .join('&');
            const response = await fetch(`/play/${id}/state?${query}`, {
                headers: { Accept: 'application/json' },
            });

            if (!response.ok) {
                throw new Error(`State request failed: ${response.status}`);
            }

            const state = (await response.json()) as RoundState;

            if (current !== latest) {
                return;
            }

            restoring.value = false;
            guesses.value = next;
            status.value = state.status;
            attempts.value = state.attempts;
            hints.value = state.hints;
            near.value = state.near;
            song.value = state.song;
            justWon.value = live && state.status === 'won';

            try {
                window.localStorage.setItem(
                    resultKey(id),
                    JSON.stringify({ guesses: next, status: state.status }),
                );
            } catch {
                // Storage may be unavailable; the round still works.
            }
        } catch {
            if (current === latest) {
                failed.value = true;
            }
        } finally {
            if (current === latest) {
                busy.value = false;
            }
        }
    }

    function play(guess: Guess) {
        if (status.value === 'playing' && !busy.value) {
            void send([...guesses.value, guess]);
        }
    }

    watch(
        challengeId,
        (id) => {
            latest++;
            attempts.value = 0;
            guesses.value = [];
            status.value = 'playing';
            hints.value = [];
            near.value = [];
            song.value = null;
            justWon.value = false;
            busy.value = false;
            failed.value = false;

            const saved = loadGuesses(id);
            restoring.value = saved.length > 0;

            if (saved.length) {
                void send(saved, false);
            }
        },
        { immediate: true },
    );

    return {
        attempts,
        guesses,
        status,
        hints,
        near,
        song,
        busy,
        restoring,
        failed,
        justWon,
        submit: (guess: string) => guess.trim() !== '' && play(guess.trim()),
        skip: () => play(null),
        retry: () => send(pending),
    };
}
