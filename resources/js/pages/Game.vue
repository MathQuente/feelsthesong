<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed, onMounted, ref, watch } from 'vue';
import BrandBar from '@/components/BrandBar.vue';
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
import { rememberDay } from '@/lib/lastDay';
import { winMessage } from '@/lib/messages';
import { MODES } from '@/lib/modes';
import type { Category, DailyChallenge } from '@/types/game';

const props = defineProps<{
    challenge: DailyChallenge;
    category: Category;
    number: number;
    previousId: number | null;
    nextId: number | null;
    nextResetAt: string;
    today: string;
}>();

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
    retry,
} = useGameState(() =>
    dailySource(
        props.challenge.id,
        props.challenge.date === props.today ? props.today : undefined,
    ),
);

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
        (id) =>
            rememberDay(
                props.category,
                id,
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

    <main class="flex min-h-screen flex-col items-center bg-page p-6 text-ink">
        <div class="w-full max-w-md space-y-6 pb-12 lg:max-w-lg 2xl:max-w-xl">
            <BrandBar />

            <header class="flex flex-wrap items-center justify-between gap-3">
                <h1 class="text-2xl font-semibold">
                    {{ MODES[category].title }} #{{ number }}
                </h1>
                <ModeSwitch :category="category" />
            </header>

            <PlaySwitch :category="category" />

            <template v-if="!restoring">
                <AudioPlayer
                    :url="challenge.preview_url"
                    :start="challenge.preview_start"
                    :limit="limit"
                    :finished="status !== 'playing'"
                    :song="song"
                    :class="{ perfect }"
                />

                <AttemptTracker
                    :near="near"
                    :perfect="perfect"
                    :celebrate="status === 'won'"
                    :attempts="attempts"
                    :status="status"
                    @skip="skip"
                />

                <template v-if="status === 'playing'">
                    <GuessInput
                        :key="challenge.id"
                        :busy="busy"
                        :category="category"
                        @submit="submit"
                    />
                    <GuessList
                        :hints="hints"
                        :category="category"
                        :near="near"
                        :guesses="guesses"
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
                        :challenge-id="challenge.id"
                        :won="status === 'won'"
                        :misses="attempts"
                        :guesses="guesses"
                        :near="near"
                    />
                    <button
                        v-if="guesses.length"
                        type="button"
                        class="cursor-pointer rounded border border-line px-4 py-2 text-sm transition-colors hover:border-control hover:bg-raised focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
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

            <p
                v-if="failed"
                role="alert"
                class="text-center text-xs text-muted"
            >
                Não foi possível falar com o servidor.
                <button
                    type="button"
                    class="ml-2 cursor-pointer text-ink underline"
                    @click="retry"
                >
                    Tentar de novo
                </button>
            </p>

            <DayNav
                :previous-id="previousId"
                :next-id="nextId"
                :next-reset-at="nextResetAt"
            />

            <div class="flex justify-center gap-5 text-sm">
                <Link
                    :href="`${MODES[category].path}/dias?dia=${challenge.id}`"
                    class="hover:underline hover:underline-offset-4"
                >
                    Dias anteriores
                </Link>
                <StatsDialog v-if="category === 'geral'" :today="today" />
            </div>
        </div>
    </main>
</template>
