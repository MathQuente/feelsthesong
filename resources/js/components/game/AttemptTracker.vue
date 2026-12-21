<script setup lang="ts">
import { MAX_ATTEMPTS } from '@/composables/useGameState';
import { FLASH_STAGGER_MS } from '@/lib/animation';
import type { GameStatus, Near } from '@/types/game';

const props = defineProps<{
    attempts: number;
    status: GameStatus;
    perfect: boolean;
    celebrate: boolean;
    near: Near[];
}>();

defineEmits<{ skip: [] }>();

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
            class="flex h-10 flex-1 items-center justify-center rounded border text-sm font-semibold"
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
            {{ number }}
        </span>
        <button
            v-if="status === 'playing'"
            type="button"
            class="h-10 w-full cursor-pointer rounded border border-line px-4 text-sm transition-colors hover:border-control hover:bg-raised sm:w-auto"
            @click="$emit('skip')"
        >
            Pular
        </button>
    </div>
</template>
