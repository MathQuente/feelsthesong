<script setup lang="ts">
import { computed } from 'vue';
import ResultIcon from '@/components/game/ResultIcon.vue';
import {
    DURATIONS,
    formatSeconds,
    MAX_ATTEMPTS,
} from '@/composables/useGameState';
import { FLASH_STAGGER_MS } from '@/lib/animation';
import type { GameStatus, Guess, Near } from '@/types/game';

const props = withDefaults(
    defineProps<{
        attempts: number;
        status: GameStatus;
        perfect: boolean;
        celebrate: boolean;
        near: Near[];
        guesses: Guess[];
        /** What skipping the last attempt does. */
        lastLabel?: string;
        /** The last skip waits until the ones before it are confirmed. */
        locked?: boolean;
    }>(),
    { lastLabel: 'Revelar resposta' },
);

defineEmits<{ skip: [] }>();

const skipLabel = computed(() => {
    const next = DURATIONS[props.attempts + 1];

    return next === undefined
        ? props.lastLabel
        : `Pular (+${formatSeconds(next - DURATIONS[props.attempts])})`;
});

// During the round a used box says nothing about what it was spent on.
function skipped(index: number) {
    return props.status !== 'playing' && props.guesses[index] === null;
}

function tone(index: number) {
    // A first-try win leaves only its own box lit.
    if (props.perfect && index > 0) {
        return 'border-transparent bg-raised text-ink';
    }

    if (props.status === 'won' && index === props.attempts) {
        return 'border-good bg-good text-page';
    }

    if (props.near[index]) {
        return 'border-warn bg-warn text-page';
    }

    if (skipped(index)) {
        return 'border-muted bg-muted text-page';
    }

    if (props.status !== 'playing') {
        return index < props.attempts
            ? 'border-bad bg-bad text-page'
            : 'border-line text-muted opacity-40';
    }

    if (index === props.attempts) {
        return 'border-muted bg-surface text-ink';
    }

    return index < props.attempts
        ? 'border-line bg-surface text-ink'
        : 'border-line text-muted opacity-40';
}
</script>

<template>
    <div class="flex flex-wrap gap-1.5">
        <span
            v-for="number in MAX_ATTEMPTS"
            :key="number"
            class="flex h-10 flex-1 items-center justify-center rounded border text-sm font-semibold motion-safe:transition-[color,background-color,border-color,opacity] motion-safe:duration-200"
            :class="[
                tone(number - 1),
                celebrate && number === attempts + 1 && 'win-pop',
                celebrate && perfect && number > 1 && 'win-flash',
            ]"
            :style="{
                animationDelay:
                    perfect && number > 1
                        ? `${(number - 2) * FLASH_STAGGER_MS}ms`
                        : '0ms',
            }"
        >
            <template v-if="skipped(number - 1)">
                <ResultIcon kind="skip" class="size-4" />
                <span class="sr-only">{{ number }}, pulou</span>
            </template>
            <template v-else>{{ number }}</template>
        </span>
        <button
            v-if="status === 'playing'"
            type="button"
            class="btn-secondary w-full"
            :disabled="locked"
            @click="$emit('skip')"
        >
            {{ skipLabel }}
        </button>
    </div>
</template>
