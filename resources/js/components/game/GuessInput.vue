<script setup lang="ts">
import { onBeforeUnmount, ref, watch } from 'vue';
import { MODES } from '@/lib/modes';
import type { Category } from '@/types/game';

interface Suggestion {
    work: string | null;
    id: number;
    // Games suggest only the game itself.
    title?: string;
    artist?: string;
}

const props = defineProps<{
    busy: boolean;
    category: Category;
    /** Narrows the suggestions to one genre. */
    genre?: { key: string; label: string };
}>();

const emit = defineEmits<{ submit: [guess: string] }>();

const guess = ref('');
const suggestions = ref<Suggestion[]>([]);
const total = ref(0);
const open = ref(false);
const highlighted = ref(-1);
let timeout: ReturnType<typeof setTimeout> | undefined;
let latest = 0;
let chosen = '';

const label = (song: Suggestion) =>
    [song.work, song.title && `${song.title} — ${song.artist}`]
        .filter(Boolean)
        .join(': ');

watch(guess, (value) => {
    clearTimeout(timeout);
    const current = ++latest;
    const query = value.trim();

    if (query.length < 2 || value === chosen) {
        open.value = false;
        suggestions.value = [];

        return;
    }

    timeout = setTimeout(async () => {
        const response = await fetch(
            `/songs/search?category=${props.category}&q=${encodeURIComponent(query)}${props.genre ? `&genero=${props.genre.key}` : ''}`,
            { headers: { Accept: 'application/json' } },
        );

        if (!response.ok || current !== latest) {
            return;
        }

        const data = await response.json();
        suggestions.value = data.results;
        total.value = data.total;
        highlighted.value = -1;
        open.value = true;
    }, 250);
});

onBeforeUnmount(() => clearTimeout(timeout));

function select(song: Suggestion) {
    chosen = label(song);
    guess.value = chosen;
    open.value = false;
}

function submit() {
    if (props.busy || guess.value.trim() === '') {
        return;
    }

    emit('submit', guess.value);
    guess.value = '';
    open.value = false;
}

function onKeydown(event: KeyboardEvent) {
    if (!open.value || suggestions.value.length === 0) {
        return;
    }

    if (event.key === 'ArrowDown') {
        event.preventDefault();
        highlighted.value = Math.min(
            highlighted.value + 1,
            suggestions.value.length - 1,
        );
    } else if (event.key === 'ArrowUp') {
        event.preventDefault();
        highlighted.value = Math.max(highlighted.value - 1, -1);
    } else if (event.key === 'Enter' && highlighted.value >= 0) {
        event.preventDefault();
        select(suggestions.value[highlighted.value]);
    } else if (event.key === 'Escape') {
        open.value = false;
    }
}
</script>

<template>
    <form class="flex gap-2" @submit.prevent="submit">
        <div class="relative min-w-0 flex-1">
            <input
                v-model="guess"
                type="text"
                :placeholder="
                    genre
                        ? `Busque em ${genre.label}: música ou artista`
                        : MODES[category].search
                "
                aria-label="Seu palpite"
                autocomplete="off"
                class="w-full rounded border border-line bg-surface px-3 py-2 text-sm"
                @keydown="onKeydown"
                @focus="open = suggestions.length > 0"
                @blur="open = false"
            />

            <div
                v-if="open"
                class="absolute z-10 mt-1 max-h-64 w-full overflow-y-auto rounded border border-line bg-surface shadow-lg"
            >
                <p class="px-3 py-2 text-xs text-muted">
                    {{
                        total === 0
                            ? 'Nada encontrado. Tente outro nome.'
                            : total === 1
                              ? '1 resultado'
                              : `${total} resultados`
                    }}
                </p>
                <button
                    v-for="(song, index) in suggestions"
                    :key="song.id"
                    type="button"
                    class="block w-full cursor-pointer px-3 py-2 text-left text-sm break-words"
                    :class="index === highlighted ? 'bg-raised' : ''"
                    @mousedown.prevent="select(song)"
                    @mouseenter="highlighted = index"
                >
                    {{ label(song) }}
                </button>
            </div>
        </div>

        <button
            type="submit"
            :disabled="busy || guess.trim() === ''"
            class="cursor-pointer rounded bg-ink px-4 py-2 text-sm text-page transition-opacity enabled:hover:opacity-85 disabled:cursor-not-allowed disabled:opacity-40"
        >
            Enviar
        </button>
    </form>
</template>
