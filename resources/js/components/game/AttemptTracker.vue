<script setup lang="ts">
import { MAX_ATTEMPTS } from '@/composables/useGameState';
import { POP_STAGGER_MS } from '@/lib/animation';
import type { GameStatus, Near } from '@/types/game';

const props = defineProps<{
    attempts: number;
    status: GameStatus;
    perfect: boolean;
    celebrate: boolean;
    near: Near[];
}>();

defineEmits<{ select: [hint: number]; skip: [] }>();

function tone(index: number) {
    if (props.perfect) {
        return 'border-good bg-good text-page';
    }

    if (props.status === 'won' && index === props.attempts) {
        return 'border-good bg-good text-page';
    }

    if (props.near[index]) {
        return 'border-warn bg-warn text-page';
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
        <button
            v-for="number in MAX_ATTEMPTS"
            :key="number"
            type="button"
            class="h-10 flex-1 cursor-pointer rounded border text-sm font-semibold disabled:cursor-default"
            :class="[
                tone(number - 1),
                celebrate && (perfect || number === attempts + 1) && 'win-pop',
            ]"
            :style="{
                animationDelay: perfect
                    ? `${(number - 1) * POP_STAGGER_MS}ms`
                    : '0ms',
            }"
            :disabled="
                number - 1 > attempts ||
                (status !== 'playing' &&
                    number > attempts + (status === 'won' ? 1 : 0))
            "
            :aria-label="`Ver dica da tentativa ${number}`"
            @click="$emit('select', number - 1)"
        >
            {{ number }}
        </button>
        <button
            v-if="status === 'playing'"
            type="button"
            class="h-10 w-full cursor-pointer rounded border border-line px-4 text-sm sm:w-auto"
            @click="$emit('skip')"
        >
            Pular
        </button>
    </div>
</template>
