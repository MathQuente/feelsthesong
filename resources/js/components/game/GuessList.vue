<script setup lang="ts">
import { MODES } from '@/lib/modes';
import type { Category, Guess, Hint, Near } from '@/types/game';

// When the round was won, the last guess is the correct one.
defineProps<{
    guesses: Guess[];
    near: Near[];
    category: Category;
    /** hints[i] is what miss i unlocked. */
    hints: Hint[];
    won?: boolean;
}>();
</script>

<template>
    <ul v-if="guesses.length" class="space-y-1.5 text-sm">
        <li
            v-for="(guess, index) in guesses"
            :key="index"
            class="flex gap-2.5 rounded border px-3 py-2"
            :class="near[index] ? 'border-warn' : 'border-line'"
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
                        : near[index]
                          ? 'text-warn'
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
            <span class="min-w-0 break-words">
                <span class="text-muted">Palpite:</span>
                {{ guess ?? 'Pulou' }}
                <span
                    v-if="hints[index]"
                    class="mt-0.5 block text-xs text-muted"
                >
                    <strong>Dica:</strong>
                    {{ hints[index].label }}
                    {{ hints[index].value }}
                </span>
            </span>
            <span v-if="near[index]" class="ml-auto shrink-0 text-xs text-warn">
                {{
                    near[index] === 'franchise'
                        ? 'Franquia certa'
                        : MODES[category].artist
                }}
            </span>
        </li>
    </ul>
</template>
