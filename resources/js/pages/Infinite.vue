<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed, ref, watch, useTemplateRef } from 'vue';
import BrandBar from '@/components/BrandBar.vue';
import ErrorNotice from '@/components/ErrorNotice.vue';
import AttemptTracker from '@/components/game/AttemptTracker.vue';
import AudioPlayer from '@/components/game/AudioPlayer.vue';
import Celebration from '@/components/game/Celebration.vue';
import GenrePicker from '@/components/game/GenrePicker.vue';
import GuessInput from '@/components/game/GuessInput.vue';
import GuessList from '@/components/game/GuessList.vue';
import ModeSwitch from '@/components/game/ModeSwitch.vue';
import PlaySwitch from '@/components/game/PlaySwitch.vue';
import {
    DURATIONS,
    MAX_ATTEMPTS,
    useGameState,
} from '@/composables/useGameState';
import { useInfiniteRounds } from '@/composables/useInfiniteRounds';
import { winMessage } from '@/lib/messages';
import { MODES } from '@/lib/modes';
import { scrollToTop } from '@/lib/scroll';
import type { Guess } from '@/types/game';
import type { Category } from '@/types/game';

const props = defineProps<{
    category: Category;
    genre: string | null;
    genres: { key: string; label: string }[];
}>();

const rounds = useInfiniteRounds(
    () => props.category,
    () => props.genre,
);
const { round, score, empty, loading } = rounds;

const player = useTemplateRef<HTMLElement>('player');

const {
    attempts,
    guesses,
    status,
    hints,
    near,
    song,
    busy,
    restoring,
    failed,
    submit,
    skip,
    giveUpLocked,
    retry,
} = useGameState(() => {
    const source = rounds.source.value;

    return (
        source && {
            ...source,
            onEnded: (guesses: Guess[]) => {
                scrollToTop(player.value);
                source.onEnded?.(guesses);
            },
        }
    );
});

watch(status, (value) => rounds.finish(value));

// Either the draw or the judging of a guess may have failed.
const offline = computed(() => failed.value || rounds.failed.value);

// How far the run that just ended had gone.
const run = computed(() => {
    const wins = round.value?.endedStreak ?? 0;

    if (wins === 0) {
        return 'Fim da partida sem nenhum acerto.';
    }

    return `Fim da partida: ${wins} ${wins === 1 ? 'acerto seguido' : 'acertos seguidos'}.`;
});

const chosen = computed(() => props.genres.find((g) => g.key === props.genre));

const showGuesses = ref(false);
watch(
    () => round.value?.token,
    () => (showGuesses.value = false),
);

const perfect = computed(() => status.value === 'won' && attempts.value === 0);

const limit = computed(() =>
    status.value === 'playing'
        ? DURATIONS[Math.min(attempts.value, MAX_ATTEMPTS - 1)]
        : 30,
);
</script>

<template>
    <Head title="Modo infinito" />

    <Celebration v-if="status === 'won'" :big="perfect" />

    <main class="flex min-h-screen flex-col items-center p-4 text-ink sm:p-6">
        <div
            class="w-full max-w-md space-y-3 pb-12 sm:space-y-6 lg:max-w-lg 2xl:max-w-xl"
        >
            <BrandBar />

            <header class="flex flex-wrap items-center justify-between gap-3">
                <h1 class="text-2xl font-semibold">
                    {{ MODES[category].title
                    }}{{ chosen ? ` · ${chosen.label}` : '' }}
                </h1>
                <ModeSwitch :category="category" suffix="/infinito" />
            </header>

            <PlaySwitch :category="category" infinite />

            <GenrePicker
                v-if="genres.length"
                :chosen="chosen"
                :genres="genres"
            />

            <div v-if="empty" class="py-16 text-center text-muted">
                <template v-if="chosen">
                    <p>Ainda não há músicas de {{ chosen.label }}.</p>
                    <Link
                        :href="`${MODES[category].path}/infinito`"
                        class="mt-2 inline-flex min-h-11 items-center text-ink underline"
                    >
                        Jogar Todos
                    </Link>
                </template>
                <p v-else>Ainda não há músicas neste modo.</p>
            </div>

            <template v-else>
                <dl class="grid grid-cols-2 gap-2 text-center">
                    <div
                        v-for="item in [
                            { label: 'Sequência', value: score.streak },
                            { label: 'Recorde', value: score.best },
                        ]"
                        :key="item.label"
                        class="flex flex-row-reverse items-baseline justify-center gap-2 rounded-xl bg-surface p-1.5 sm:flex-col-reverse sm:items-stretch sm:gap-0 sm:p-3"
                    >
                        <dt class="text-xs text-muted">{{ item.label }}</dt>
                        <dd class="text-lg font-bold tabular-nums sm:text-2xl">
                            {{ item.value }}
                        </dd>
                    </div>
                </dl>

                <template v-if="round && !restoring">
                    <div ref="player" class="scroll-mt-3">
                        <AudioPlayer
                            :key="round.token"
                            :url="round.preview_url"
                            :start="round.preview_start"
                            :limit="limit"
                            :finished="status !== 'playing'"
                            :song="song"
                            :class="{ perfect }"
                        />
                    </div>

                    <AttemptTracker
                        :guesses="guesses"
                        :near="near"
                        :perfect="perfect"
                        :celebrate="status === 'won'"
                        :attempts="attempts"
                        :status="status"
                        :locked="giveUpLocked"
                        @skip="skip"
                    />

                    <template v-if="status === 'playing'">
                        <GuessInput
                            :key="round.token"
                            :busy="busy"
                            :previous="guesses"
                            :category="category"
                            :genre="chosen"
                            @submit="submit"
                        />
                        <GuessList
                            :hints="hints"
                            :category="category"
                            :near="near"
                            :guesses="guesses"
                            loading
                        />
                    </template>

                    <div
                        v-else
                        class="space-y-3 text-center"
                        aria-live="polite"
                    >
                        <p
                            class="font-semibold"
                            :class="
                                status === 'won'
                                    ? 'text-4xl font-extrabold text-good'
                                    : 'text-lg text-bad'
                            "
                        >
                            {{
                                status === 'won'
                                    ? winMessage(attempts)
                                    : 'Não foi dessa vez'
                            }}
                        </p>
                        <p v-if="status === 'lost'" class="text-sm text-muted">
                            {{ run }}
                        </p>
                        <button
                            type="button"
                            class="btn-primary w-full"
                            @click="rounds.draw(status === 'lost')"
                        >
                            {{
                                status === 'lost'
                                    ? 'Começar de novo'
                                    : 'Próxima música'
                            }}
                        </button>
                        <button
                            v-if="guesses.length"
                            type="button"
                            class="btn-secondary"
                            @click="showGuesses = !showGuesses"
                        >
                            {{
                                showGuesses
                                    ? 'Ocultar palpites'
                                    : 'Mostrar palpites'
                            }}
                        </button>
                        <GuessList
                            v-if="showGuesses"
                            :hints="hints"
                            :category="category"
                            :near="near"
                            :won="status === 'won'"
                            :guesses="guesses"
                            class="text-left"
                        />
                    </div>
                </template>
                <p
                    v-else-if="!offline"
                    role="status"
                    class="py-24 text-center text-sm text-muted"
                >
                    Carregando…
                </p>

                <ErrorNotice
                    v-if="offline"
                    :busy="loading"
                    retryable
                    @retry="rounds.failed.value ? rounds.draw() : retry()"
                >
                    Não foi possível falar com o servidor.
                </ErrorNotice>
            </template>
        </div>
    </main>
</template>
