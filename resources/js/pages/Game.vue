<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, onMounted, ref, watch, useTemplateRef } from 'vue';
import BrandBar from '@/components/BrandBar.vue';
import ErrorNotice from '@/components/ErrorNotice.vue';
import AttemptTracker from '@/components/game/AttemptTracker.vue';
import AudioPlayer from '@/components/game/AudioPlayer.vue';
import Celebration from '@/components/game/Celebration.vue';
import DayNav from '@/components/game/DayNav.vue';
import GuessInput from '@/components/game/GuessInput.vue';
import GuessList from '@/components/game/GuessList.vue';
import ModeSwitch from '@/components/game/ModeSwitch.vue';
import PlaySwitch from '@/components/game/PlaySwitch.vue';
import ShareResult from '@/components/game/ShareResult.vue';
import StatsDialog from '@/components/game/StatsDialog.vue';
import {
    dailySource,
    DURATIONS,
    MAX_ATTEMPTS,
    useGameState,
} from '@/composables/useGameState';
import { request } from '@/lib/http';
import { rememberDay } from '@/lib/lastDay';
import { winMessage } from '@/lib/messages';
import { MODES } from '@/lib/modes';
import { scrollToTop } from '@/lib/scroll';
import type { Category, DailyChallenge } from '@/types/game';

const props = defineProps<{
    challenge: DailyChallenge;
    category: Category;
    number: number;
    previousNumber: number | null;
    nextNumber: number | null;
    nextResetAt: string;
    today: string;
}>();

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
    const { id } = props.challenge;

    return {
        ...dailySource(
            id,
            props.challenge.date === props.today ? props.today : undefined,
        ),
        day: props.challenge,
        // The panel gave this day another song, under a new id.
        onGone: () => router.reload(),
        // Only counts the result: a failure must not disturb the game.
        onEnded: (guesses) => {
            scrollToTop(player.value);
            void request(`/play/${id}/result`, { guesses }).catch(() => {});
        },
    };
});

const perfect = computed(() => status.value === 'won' && attempts.value === 0);

const showGuesses = ref(false);

watch(
    () => props.challenge.id,
    () => {
        showGuesses.value = false;
    },
    { immediate: true },
);

onMounted(() =>
    watch(
        () => props.challenge.id,
        () =>
            rememberDay(
                props.category,
                props.number,
                props.challenge.date === props.today,
            ),
        { immediate: true },
    ),
);

const limit = computed(() =>
    status.value === 'playing'
        ? DURATIONS[Math.min(attempts.value, MAX_ATTEMPTS - 1)]
        : 30,
);
</script>

<template>
    <Head title="Desafio do dia" />

    <Celebration v-if="status === 'won'" :big="perfect" />

    <main class="flex min-h-screen flex-col items-center p-4 text-ink sm:p-6">
        <div
            class="w-full max-w-md space-y-3 pb-12 sm:space-y-6 lg:max-w-lg 2xl:max-w-xl"
        >
            <BrandBar />

            <header class="flex flex-wrap items-center justify-between gap-3">
                <h1 class="text-2xl font-semibold">
                    {{ MODES[category].title }} #{{ number }}
                </h1>
                <ModeSwitch :category="category" />
            </header>

            <PlaySwitch :category="category" />

            <template v-if="!restoring">
                <div ref="player" class="scroll-mt-3">
                    <AudioPlayer
                        :url="challenge.preview_url"
                        :start="challenge.preview_start"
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
                        :key="challenge.id"
                        :busy="busy"
                        :previous="guesses"
                        :category="category"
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

                <div v-else class="space-y-3 text-center" aria-live="polite">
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
                    <p class="break-words">
                        A resposta era
                        <strong>{{ song?.work ?? song?.title }}</strong>
                    </p>
                    <ShareResult
                        :key="challenge.id"
                        :category="category"
                        :number="number"
                        :won="status === 'won'"
                        :misses="attempts"
                        :guesses="guesses"
                        :near="near"
                    />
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
                        :hints="hints"
                        :category="category"
                        :near="near"
                        v-if="showGuesses"
                        :won="status === 'won'"
                        :guesses="guesses"
                        class="text-left"
                    />
                </div>
            </template>
            <p
                v-else-if="!failed"
                role="status"
                class="py-24 text-center text-sm text-muted"
            >
                Carregando…
            </p>

            <ErrorNotice v-if="failed" retryable @retry="retry">
                Não foi possível falar com o servidor.
            </ErrorNotice>

            <DayNav
                :category="category"
                :previous-number="previousNumber"
                :next-number="nextNumber"
                :next-reset-at="nextResetAt"
            />

            <div class="flex justify-center gap-1 text-sm">
                <Link
                    :href="`${MODES[category].path}/dias?dia=${number}`"
                    class="btn-quiet"
                >
                    Dias anteriores
                </Link>
                <StatsDialog :category="category" :today="today" />
            </div>
        </div>
    </main>
</template>
