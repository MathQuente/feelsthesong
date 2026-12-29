<script setup lang="ts">
import {
    computed,
    nextTick,
    onBeforeUnmount,
    ref,
    useId,
    useTemplateRef,
    watch,
} from 'vue';
import { isArtistOnly, isRepeated } from '@/lib/artistOnly';
import { MODES } from '@/lib/modes';
import type { Category, Guess } from '@/types/game';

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
    /** What was already tried in this round. */
    previous: Guess[];
    /** Narrows the suggestions to one genre. */
    genre?: { key: string; label: string };
}>();

const emit = defineEmits<{ submit: [guess: string] }>();

const guess = ref('');
const suggestions = ref<Suggestion[]>([]);
const total = ref(0);
const open = ref(false);
const highlighted = ref(-1);
const blocked = ref('');
const checking = ref(false);
/** The list opens upwards when the screen, or the keyboard, leaves no room below. */
const above = ref(false);
let timeout: ReturnType<typeof setTimeout> | undefined;
let latest = 0;
let chosen = '';
// Escape keeps the focus, so an answer still on the way must not reopen the list.
let dismissed = false;

const input = useTemplateRef<HTMLInputElement>('input');
const listId = useId();
const optionId = (index: number) => `${listId}-${index}`;

const count = computed(() =>
    total.value === 0
        ? 'Nada encontrado. Tente outro nome.'
        : `${total.value} resultado${total.value === 1 ? '' : 's'}`,
);

const label = (song: Suggestion) =>
    [song.work, song.title && `${song.title} - ${song.artist}`]
        .filter(Boolean)
        .join(': ');

async function search(query: string) {
    const response = await fetch(
        `/songs/search?category=${props.category}&q=${encodeURIComponent(query)}${props.genre ? `&genero=${props.genre.key}` : ''}`,
        { headers: { Accept: 'application/json' } },
    );

    return response.ok
        ? ((await response.json()) as {
              results: Suggestion[];
              total: number;
          })
        : null;
}

watch(guess, (value) => {
    blocked.value = '';
    clearTimeout(timeout);
    const current = ++latest;
    const query = value.trim();
    highlighted.value = -1;
    dismissed = false;

    if (query.length < 2 || value === chosen) {
        open.value = false;
        suggestions.value = [];
        chosen = '';

        return;
    }

    timeout = setTimeout(async () => {
        const data = await search(query);

        if (!data || current !== latest) {
            return;
        }

        suggestions.value = data.results;
        total.value = data.total;
        highlighted.value = -1;
        open.value ||= !dismissed && document.activeElement === input.value;
    }, 250);
});

onBeforeUnmount(() => clearTimeout(timeout));

watch(open, (value) => {
    if (!value || !input.value) {
        return;
    }

    const { top, bottom } = input.value.getBoundingClientRect();
    const height = window.visualViewport?.height ?? window.innerHeight;
    above.value = height - bottom < 260 && top > height - bottom;
});

function select(song: Suggestion) {
    chosen = label(song);
    guess.value = chosen;
    close();
}

function close() {
    open.value = false;
    highlighted.value = -1;
}

async function submit() {
    const typed = guess.value;

    if (props.busy || checking.value || typed.trim() === '') {
        return;
    }

    if (isRepeated(typed, props.previous)) {
        blocked.value = 'Você já tentou esse palpite.';

        return;
    }

    checking.value = true;
    // Offline or failing, the guess goes through: the server still judges it.
    const data = await search(typed.trim()).catch(() => null);
    checking.value = false;

    // Changed while asking: it is no longer what was sent.
    if (guess.value !== typed) {
        return;
    }

    if (data && isArtistOnly(typed, data.results)) {
        blocked.value =
            'Isso é só o artista. Escolha uma música dele na lista.';

        return;
    }

    emit('submit', typed);
    guess.value = '';
    close();
}

/** Arrows go around the ends of the list, opening it when closed. */
async function move(step: 1 | -1) {
    const size = suggestions.value.length;

    const from =
        highlighted.value >= 0 ? highlighted.value : step > 0 ? -1 : size;

    highlighted.value = (from + step + size) % size;
    open.value = true;

    await nextTick();
    document
        .getElementById(optionId(highlighted.value))
        ?.scrollIntoView({ block: 'nearest' });
}

function onKeydown(event: KeyboardEvent) {
    switch (event.key) {
        case 'ArrowDown':
        case 'ArrowUp':
            if (suggestions.value.length > 0) {
                event.preventDefault();
                void move(event.key === 'ArrowDown' ? 1 : -1);
            }

            break;
        case 'Enter':
            if (highlighted.value >= 0) {
                event.preventDefault();
                select(suggestions.value[highlighted.value]);
            }

            break;
        case 'Escape':
            event.preventDefault();

            if (open.value) {
                dismissed = true;
                close();
            } else {
                guess.value = '';
            }

            break;
        case 'ArrowLeft':
        case 'ArrowRight':
        case 'Home':
        case 'End':
            highlighted.value = -1;
            break;
    }
}
</script>

<template>
    <form class="flex flex-wrap gap-2" @submit.prevent="submit">
        <div class="relative min-w-0 flex-1">
            <input
                ref="input"
                v-model="guess"
                type="text"
                :placeholder="
                    genre ? `Busque em ${genre.label}` : MODES[category].search
                "
                aria-label="Seu palpite"
                role="combobox"
                aria-autocomplete="list"
                :aria-expanded="open && suggestions.length > 0"
                :aria-controls="listId"
                :aria-activedescendant="
                    highlighted >= 0 ? optionId(highlighted) : undefined
                "
                autocomplete="off"
                class="field w-full"
                @keydown="onKeydown"
                @focus="open = suggestions.length > 0"
                @blur="close"
            />

            <p role="status" class="sr-only">{{ open ? count : '' }}</p>

            <!-- tabindex: Chrome would otherwise make this scrolling box a Tab stop. -->
            <div
                v-show="open"
                tabindex="-1"
                @mousedown.prevent
                class="absolute z-10 max-h-64 w-full overflow-y-auto rounded-md border border-line bg-surface shadow-lg"
                :class="above ? 'bottom-full mb-1 max-h-48' : 'mt-1'"
            >
                <p class="px-3 py-2 text-xs text-muted" aria-hidden="true">
                    {{ count }}
                </p>
                <div :id="listId" role="listbox" aria-label="Sugestões">
                    <div
                        v-for="(song, index) in suggestions"
                        :id="optionId(index)"
                        :key="song.id"
                        role="option"
                        :aria-selected="index === highlighted"
                        class="flex min-h-11 cursor-pointer flex-col justify-center px-3 py-2 text-sm break-words"
                        :class="index === highlighted ? 'bg-raised' : ''"
                        @mousemove="highlighted = index"
                        @click="select(song)"
                    >
                        {{ label(song) }}
                    </div>
                </div>
            </div>
        </div>

        <button
            type="submit"
            :disabled="busy || checking || guess.trim() === ''"
            class="btn-primary min-h-11 text-sm font-normal"
        >
            Enviar
        </button>

        <p role="alert" class="w-full text-sm text-warn empty:hidden">
            {{ blocked }}
        </p>
    </form>
</template>
