<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import AttemptTracker from '@/components/game/AttemptTracker.vue';
import AudioPlayer from '@/components/game/AudioPlayer.vue';
import Celebration from '@/components/game/Celebration.vue';
import DayNav from '@/components/game/DayNav.vue';
import GuessInput from '@/components/game/GuessInput.vue';
import GuessList from '@/components/game/GuessList.vue';
import ModeSwitch from '@/components/game/ModeSwitch.vue';
import SongCard from '@/components/game/SongCard.vue';
import {
    DURATIONS,
    MAX_ATTEMPTS,
    useGameState,
} from '@/composables/useGameState';
import { MODES } from '@/lib/modes';
import type { Category, DailyChallenge } from '@/types/game';

const props = defineProps<{
    challenge: DailyChallenge;
    category: Category;
    number: number;
    previousId: number | null;
    nextId: number | null;
    nextResetAt: string;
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
    justWon,
    submit,
    skip,
    retry,
} = useGameState(() => props.challenge.id);

const perfect = computed(() => status.value === 'won' && attempts.value === 0);

const selectedHint = ref(0);
const showGuesses = ref(false);

watch(
    [() => props.challenge.id, () => hints.value.length],
    () => {
        selectedHint.value = hints.value.length - 1;
        showGuesses.value = false;
    },
    { immediate: true },
);

const limit = computed(() =>
    status.value === 'playing'
        ? DURATIONS[Math.min(attempts.value, MAX_ATTEMPTS - 1)]
        : 30,
);
const hint = computed(() =>
    status.value === 'playing' ? hints.value[selectedHint.value] : undefined,
);

function selectHint(index: number) {
    // Attempt N shows the hint unlocked before it; the first one has none yet.
    selectedHint.value = Math.min(index, hints.value.length) - 1;
}
</script>

<template>
    <Head title="Desafio do dia" />

    <Celebration v-if="justWon" :big="perfect" />

    <main class="flex min-h-screen flex-col items-center bg-page p-6 text-ink">
        <div class="w-full max-w-md space-y-6 py-12">
            <header class="flex flex-wrap items-center justify-between gap-3">
                <h1 class="text-2xl font-semibold">
                    {{ MODES[category].title }} #{{ number }}
                </h1>
                <ModeSwitch :category="category" />
            </header>

            <template v-if="!restoring">
                <p v-if="status === 'playing'" class="text-sm text-muted">
                    {{ `Tentativa ${attempts + 1} de ${MAX_ATTEMPTS}` }}
                </p>

                <p v-if="hint" class="text-sm break-words" aria-live="polite">
                    <strong>{{ hint.label }}:</strong> {{ hint.value }}
                </p>

                <SongCard v-if="song" :song="song" />

                <AudioPlayer
                    :url="challenge.preview_url"
                    :limit="limit"
                    :class="{ perfect }"
                />

                <AttemptTracker
                    :near="near"
                    :perfect="perfect"
                    :celebrate="justWon"
                    :attempts="attempts"
                    :status="status"
                    @select="selectHint"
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
                        :category="category"
                        :near="near"
                        :guesses="guesses"
                    />
                </template>

                <div v-else class="space-y-3 text-center" aria-live="polite">
                    <p
                        class="text-lg font-semibold"
                        :class="status === 'won' ? 'text-good' : 'text-bad'"
                    >
                        {{
                            status === 'won'
                                ? `Acertou na ${attempts + 1}ª tentativa!`
                                : 'Não foi dessa vez'
                        }}
                    </p>
                    <p class="break-words">
                        A resposta era
                        <strong>{{ song?.work ?? song?.title }}</strong>
                    </p>
                    <button
                        v-if="guesses.length"
                        type="button"
                        class="cursor-pointer text-sm underline"
                        @click="showGuesses = !showGuesses"
                    >
                        {{
                            showGuesses
                                ? 'Ocultar palpites'
                                : 'Mostrar palpites'
                        }}
                    </button>
                    <GuessList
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

            <Link
                :href="`${MODES[category].path}/dias?dia=${challenge.id}`"
                class="block text-center text-sm underline"
            >
                Dias anteriores
            </Link>
        </div>
    </main>
</template>
