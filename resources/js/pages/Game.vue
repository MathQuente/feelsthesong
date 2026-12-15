<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import AttemptTracker from '@/components/game/AttemptTracker.vue';
import AudioPlayer from '@/components/game/AudioPlayer.vue';
import Celebration from '@/components/game/Celebration.vue';
import DayNav from '@/components/game/DayNav.vue';
import GuessInput from '@/components/game/GuessInput.vue';
import GuessList from '@/components/game/GuessList.vue';
import SongCard from '@/components/game/SongCard.vue';
import {
    DURATIONS,
    MAX_ATTEMPTS,
    useGameState,
} from '@/composables/useGameState';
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
    failed,
    justWon,
    submit,
    skip,
    retry,
} = useGameState(() => props.challenge.id);

const modes = [
    { category: 'geral', label: 'Geral', href: '/play' },
    { category: 'animes', label: 'Animes', href: '/play/animes' },
];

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
                    {{ category === 'animes' ? 'Animes' : 'Música' }} #{{
                        number
                    }}
                </h1>
                <nav class="flex rounded-full bg-surface p-1 text-sm">
                    <Link
                        v-for="mode in modes"
                        :key="mode.category"
                        :href="mode.href"
                        class="rounded-full px-3.5 py-1.5"
                        :class="
                            mode.category === category
                                ? 'bg-ink font-semibold text-page'
                                : 'text-muted'
                        "
                        :aria-current="
                            mode.category === category ? 'page' : undefined
                        "
                    >
                        {{ mode.label }}
                    </Link>
                </nav>
            </header>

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

            <template v-if="status === 'playing'">
                <GuessInput
                    :key="challenge.id"
                    :busy="busy"
                    :category="category"
                    @submit="submit"
                />
                <GuessList :near="near" :guesses="guesses" />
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
                    <strong>{{ song?.anime ?? song?.title }}</strong>
                </p>
                <button
                    v-if="guesses.length"
                    type="button"
                    class="cursor-pointer text-sm underline"
                    @click="showGuesses = !showGuesses"
                >
                    {{ showGuesses ? 'Ocultar palpites' : 'Mostrar palpites' }}
                </button>
                <GuessList
                    :near="near"
                    v-if="showGuesses"
                    :won="status === 'won'"
                    :guesses="guesses"
                    class="text-left"
                />
            </div>

            <DayNav
                :previous-id="previousId"
                :next-id="nextId"
                :next-reset-at="nextResetAt"
            />
        </div>
    </main>
</template>
