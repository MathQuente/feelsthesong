import { computed, ref, watch } from 'vue';
import type { RoundSource } from '@/composables/useGameState';
import type { Category, GameStatus } from '@/types/game';

interface Round {
    token: string;
    preview_url: string;
    preview_start?: number;
    /** The streak already took this round into account. */
    counted?: boolean;
    /** Set when this round was lost: how many wins in a row it ended. */
    endedStreak?: number;
}

interface Score {
    streak: number;
    best: number;
}

function read<T>(key: string): T | null {
    try {
        return JSON.parse(window.localStorage.getItem(key) ?? 'null');
    } catch {
        return null;
    }
}

function write(key: string, value: unknown) {
    try {
        window.localStorage.setItem(key, JSON.stringify(value));
    } catch {
        // Storage may be unavailable; the game still works.
    }
}

// All songs keep the keys used before genres existed, so no record is lost.
const saveKey = (category: Category, genre: string | null, name: string) =>
    `guess-the-audio:infinite:${category}${genre ? `:${genre}` : ''}:${name}`;

export const bestStreak = (category: Category, genre: string | null) =>
    read<Score>(saveKey(category, genre, 'score'))?.best ?? 0;

/** The current random round of a mode and the streak of wins, kept in the browser. */
export function useInfiniteRounds(
    category: () => Category,
    genre: () => string | null,
) {
    const round = ref<Round | null>(null);
    const score = ref<Score>({ streak: 0, best: 0 });
    const empty = ref(false);
    const failed = ref(false);
    const loading = ref(false);

    // Only the newest draw counts: a slower earlier answer must not replace the song.
    let latest = 0;

    const key = (name: string) => saveKey(category(), genre(), name);

    async function draw(restart = false) {
        const query = new URLSearchParams({ category: category() });
        const chosen = genre();

        if (chosen) {
            query.set('genero', chosen);
        }

        if (restart) {
            query.set('restart', '1');
        }

        const current = ++latest;

        loading.value = true;
        failed.value = false;
        empty.value = false;
        round.value = null;

        try {
            const response = await fetch(`/infinite/next?${query}`, {
                headers: { Accept: 'application/json' },
            });

            if (!response.ok) {
                throw new Error(`Draw failed: ${response.status}`);
            }

            const next = await response.json();

            if (current !== latest) {
                return;
            }

            if (next.token) {
                round.value = next;
                write(key('round'), next);
            } else {
                empty.value = true;
            }
        } catch {
            failed.value = current === latest;
        } finally {
            if (current === latest) {
                loading.value = false;
            }
        }
    }

    watch(
        // A change of genre alone may keep the same page, so it is watched too.
        () => `${category()}:${genre()}`,
        () => {
            latest++;
            score.value = read<Score>(key('score')) ?? { streak: 0, best: 0 };
            empty.value = false;
            failed.value = false;
            loading.value = false;
            // draw() resets these too, but a saved round skips it.
            round.value = read<Round>(key('round'));

            if (!round.value) {
                void draw();
            }
        },
        { immediate: true },
    );

    const source = computed<RoundSource | null>(() =>
        round.value
            ? {
                  key: key('guesses'),
                  stateUrl: `/infinite/state?token=${encodeURIComponent(round.value.token)}&`,
                  shared: true,
                  onGone: () => void draw(),
              }
            : null,
    );

    /** Counts a finished round once: a win adds to the streak, only a loss ends it. */
    function finish(status: GameStatus) {
        if (status === 'playing' || !round.value || round.value.counted) {
            return;
        }

        const streak = status === 'won' ? score.value.streak + 1 : 0;

        if (status === 'lost') {
            round.value.endedStreak = score.value.streak;
        }

        score.value = { streak, best: Math.max(score.value.best, streak) };
        round.value.counted = true;
        write(key('score'), score.value);
        write(key('round'), round.value);
    }

    return {
        round,
        source,
        score,
        empty,
        failed,
        loading,
        draw,
        finish,
    };
}
