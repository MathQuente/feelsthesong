<script setup lang="ts">
import { ref } from 'vue';
import { MAX_ATTEMPTS } from '@/composables/useGameState';
import { MODES } from '@/lib/modes';
import type { Category, Guess, Near } from '@/types/game';

const props = defineProps<{
    category: Category;
    number: number;
    challengeId: number;
    won: boolean;
    misses: number;
    guesses: Guess[];
    near: Near[];
}>();

const copied = ref(false);
/** Shown to copy by hand when the browser refuses the clipboard. */
const manual = ref('');

/** One square per attempt, telling how the round went without naming the song. */
function square(index: number): string {
    if (index < props.misses) {
        if (props.near[index]) {
            return '🟨';
        }

        return props.guesses[index] ? '🟥' : '⬛';
    }

    return props.won && index === props.misses ? '🟩' : '⬜';
}

async function share() {
    const text = [
        `FeelsTheSong ${MODES[props.category].label} #${props.number}`,
        props.won
            ? `Acertei na ${props.misses + 1}ª de ${MAX_ATTEMPTS} tentativas`
            : 'Não acertei desta vez',
        Array.from({ length: MAX_ATTEMPTS }, (_, index) => square(index)).join(
            '',
        ),
        `${window.location.origin}/play/${props.challengeId}`,
    ].join('\n');

    // Phones get their share menu; a desktop one is clumsier than the clipboard.
    if (navigator.share && window.matchMedia('(pointer: coarse)').matches) {
        try {
            await navigator.share({ text });

            return;
        } catch (failure) {
            if ((failure as Error).name === 'AbortError') {
                return;
            }
        }
    }

    try {
        await navigator.clipboard.writeText(text);
        copied.value = true;
    } catch {
        manual.value = text;
    }
}
</script>

<template>
    <div class="space-y-1.5">
        <button
            type="button"
            class="w-full cursor-pointer rounded-md bg-ink py-3 font-semibold text-page transition-opacity hover:opacity-85 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
            @click="share"
        >
            Compartilhar resultado
        </button>
        <p role="status" class="text-xs text-muted">
            {{ copied ? 'Resultado copiado. É só colar.' : '' }}
        </p>
        <textarea
            v-if="manual"
            :value="manual"
            readonly
            rows="3"
            aria-label="Texto para copiar"
            class="w-full rounded-md border border-line bg-surface p-2 text-xs"
            @focus="($event.target as HTMLTextAreaElement).select()"
        />
    </div>
</template>
