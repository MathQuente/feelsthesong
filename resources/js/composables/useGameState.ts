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

export const formatSeconds = (seconds: number) =>
    `${seconds.toLocaleString('pt-BR')} s`;

const resultKey = (id: number) => `guess-the-audio:result:${id}`;

/** Where a round is saved in the browser and where its guesses are judged. */
export interface RoundSource {
    key: string;
    /** Ends ready for more query parameters ("?" or "&"). */
    stateUrl: string;
    /** The key is reused by every round, so saved guesses must name their round. */
    shared?: boolean;
    /** The server no longer knows this round. */
    onGone?: () => void;
    /** Set while the round is today's daily: stamped on the result when it ends live. */
    playedOn?: string;
}

/** What the browser keeps about a round. */
export interface SavedRound {
    guesses?: Guess[];
    status?: GameStatus;
    attempts?: number;
    near?: Near[];
    genre?: string;
    year?: number | null;
    date?: string;
    /** Set on results that ended since the statistics exist. */
    v?: number;
    round?: string;
}

export const dailySource = (id: number, playedOn?: string): RoundSource => ({
    key: resultKey(id),
    stateUrl: `/play/${id}/state?`,
    playedOn,
});

export function readRound(key: string): SavedRound {
    try {
        return JSON.parse(window.localStorage.getItem(key) ?? '{}') ?? {};
    } catch {
        return {};
    }
}

export const stateUrlFor = (stateUrl: string, guesses: Guess[]) =>
    stateUrl +
    guesses
        .map((guess) => `guesses[]=${encodeURIComponent(guess ?? '')}`)
        .join('&');

/** Saves what the server said about a round, keeping what was already known. */
export function saveRound(
    source: RoundSource,
    guesses: Guess[],
    state: RoundState,
    live = false,
) {
    const ended = live && state.status !== 'playing';

    try {
        window.localStorage.setItem(
            source.key,
            JSON.stringify({
                ...(!source.shared && readRound(source.key)),
                guesses,
                status: state.status,
                attempts: state.attempts,
                near: state.near,
                ...(state.song && {
                    genre: state.song.genre,
                    year: state.song.year,
                }),
                ...(ended && { v: 2, date: source.playedOn }),
                ...(source.shared && { round: source.stateUrl }),
            }),
        );
    } catch {
        // Storage may be unavailable; the round still works.
    }
}

function loadGuesses(source: RoundSource): Guess[] {
    const stored = readRound(source.key);

    if (source.shared && stored.round !== source.stateUrl) {
        return [];
    }

    return Array.isArray(stored.guesses) ? stored.guesses : [];
}

/** How a day went on this browser, for the day picker. */
export function savedResult(id: number): GameStatus | null {
    if (!loadGuesses(dailySource(id)).length) {
        return null;
    }

    // Rounds saved before the status was stored count as in progress.
    return readRound(resultKey(id)).status ?? 'playing';
}

/** The server judges the guesses, so the answer only arrives when the round ends. */
export function useGameState(round: () => RoundSource | null) {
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

    let latest = 0;
    let pending: Guess[] = [];

    async function send(next: Guess[]) {
        const current = ++latest;
        const source = round();

        if (!source) {
            return;
        }

        pending = next;
        busy.value = true;
        failed.value = false;

        try {
            const response = await fetch(stateUrlFor(source.stateUrl, next), {
                headers: { Accept: 'application/json' },
            });

            if (response.status === 404 && source.onGone) {
                if (current === latest) {
                    source.onGone();
                }

                return;
            }

            if (!response.ok) {
                throw new Error(`State request failed: ${response.status}`);
            }

            const state = (await response.json()) as RoundState;

            if (current !== latest) {
                return;
            }

            // A restored round did not end now.
            const live = !restoring.value;

            restoring.value = false;
            guesses.value = next;
            status.value = state.status;
            attempts.value = state.attempts;
            hints.value = state.hints;
            near.value = state.near;
            song.value = state.song;

            saveRound(source, next, state, live);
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
        () => round()?.stateUrl,
        () => {
            latest++;
            attempts.value = 0;
            guesses.value = [];
            status.value = 'playing';
            hints.value = [];
            near.value = [];
            song.value = null;
            busy.value = false;
            failed.value = false;

            const source = round();
            const saved = source ? loadGuesses(source) : [];
            restoring.value = saved.length > 0;

            if (saved.length) {
                void send(saved);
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
        submit: (guess: string) => guess.trim() !== '' && play(guess.trim()),
        skip: () => play(null),
        retry: () => send(pending),
    };
}
