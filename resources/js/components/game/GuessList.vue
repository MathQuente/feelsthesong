<script setup lang="ts">
import ResultIcon from '@/components/game/ResultIcon.vue';
import { MODES } from '@/lib/modes';
import type { Category, Guess, Hint, Near } from '@/types/game';

// When the round was won, the last guess is the correct one.
const props = defineProps<{
    guesses: Guess[];
    near: Near[];
    category: Category;
    /** hints[i] is what miss i unlocked. */
    hints: Hint[];
    won?: boolean;
    /** A round in play, where a miss without its hint is still waiting for it. */
    loading?: boolean;
}>();

const correct = (index: number) =>
    props.won && index === props.guesses.length - 1;
</script>

<template>
    <ul v-if="guesses.length" class="space-y-1.5 text-sm">
        <li
            v-for="(guess, index) in guesses"
            :key="index"
            class="guess-row flex gap-2.5 rounded border px-3 py-2"
            :class="near[index] ? 'border-warn' : 'border-line'"
        >
            <ResultIcon
                v-if="guess === null"
                kind="skip"
                class="mt-0.5 h-4 w-4 shrink-0 text-muted"
            />
            <ResultIcon
                v-else
                :kind="correct(index) ? 'check' : 'cross'"
                class="mt-0.5 h-4 w-4 shrink-0"
                :class="
                    correct(index)
                        ? 'text-good'
                        : near[index]
                          ? 'text-warn'
                          : 'text-bad'
                "
                :label="correct(index) ? 'Certo' : 'Errado'"
            />
            <span class="min-w-0 break-words">
                <span v-if="guess === null" class="text-muted">Pulou</span>
                <template v-else>
                    <span class="text-muted">Palpite:</span>
                    {{ guess }}
                </template>
                <span
                    v-if="hints[index]"
                    class="hint-in mt-0.5 block text-xs text-muted"
                >
                    <strong>{{ hints[index].label }}:</strong>
                    {{ hints[index].value }}
                </span>
                <span
                    v-else-if="loading"
                    class="mt-0.5 block text-xs text-muted"
                >
                    Buscando dica…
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
