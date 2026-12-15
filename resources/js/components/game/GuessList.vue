<script setup lang="ts">
import type { Guess } from '@/types/game';

// When the round was won, the last guess is the correct one.
defineProps<{ guesses: Guess[]; won?: boolean }>();
</script>

<template>
    <ul v-if="guesses.length" class="space-y-1.5 text-sm">
        <li
            v-for="(guess, index) in guesses"
            :key="index"
            class="flex gap-2.5 rounded border border-line px-3 py-2"
        >
            <svg
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="3"
                class="mt-0.5 h-4 w-4 shrink-0"
                :class="
                    won && index === guesses.length - 1
                        ? 'text-good'
                        : 'text-bad'
                "
                :aria-label="
                    won && index === guesses.length - 1 ? 'Certo' : 'Errado'
                "
            >
                <path
                    :d="
                        won && index === guesses.length - 1
                            ? 'M5 13l5 5L19 7'
                            : 'M6 6l12 12M18 6L6 18'
                    "
                />
            </svg>
            <span class="min-w-0 break-words">{{ guess ?? 'Pulou' }}</span>
        </li>
    </ul>
</template>
