<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { nextTick, ref, useTemplateRef } from 'vue';
import { bestStreak } from '@/composables/useInfiniteRounds';
import { MODES } from '@/lib/modes';

const props = defineProps<{
    /** Nothing means all songs. */
    chosen?: { key: string; label: string };
    genres: { key: string; label: string }[];
}>();

const root = useTemplateRef<HTMLDivElement>('root');
const button = useTemplateRef<HTMLButtonElement>('button');
const open = ref(false);
/** Read when the list opens: the records live in the browser. */
const options = ref<{ key: string | null; label: string; best: number }[]>([]);

async function toggle() {
    open.value = !open.value;

    if (!open.value) {
        return;
    }

    options.value = [{ key: null, label: 'Todos' }, ...props.genres].map(
        (option) => ({
            ...option,
            best: bestStreak('geral', option.key),
        }),
    );
    await nextTick();
    root.value?.querySelector<HTMLElement>('[aria-current]')?.focus();
}

function close() {
    open.value = false;
    button.value?.focus();
}

function leave(event: FocusEvent) {
    if (!root.value?.contains(event.relatedTarget as Node | null)) {
        open.value = false;
    }
}
</script>

<template>
    <div
        ref="root"
        class="relative w-fit"
        @keydown.esc="close"
        @focusout="leave"
    >
        <button
            ref="button"
            type="button"
            :aria-expanded="open"
            class="press flex min-h-11 cursor-pointer items-center gap-2 rounded-md border border-edge bg-surface px-3.5 text-sm"
            @click="toggle"
        >
            <span class="text-[13px] text-muted">Gênero</span>
            <span class="font-semibold">{{ chosen?.label ?? 'Todos' }}</span>
            <svg
                width="14"
                height="14"
                viewBox="0 0 14 14"
                fill="none"
                stroke="currentColor"
                stroke-width="1.8"
                stroke-linecap="round"
                stroke-linejoin="round"
                aria-hidden="true"
            >
                <path d="M3 5l4 4 4-4" />
            </svg>
        </button>

        <nav
            v-if="open"
            aria-label="Gênero"
            class="absolute top-full left-0 z-10 mt-1 max-h-80 w-64 overflow-auto rounded-xl border border-line bg-surface p-1 text-sm scheme-light-dark shadow-lg"
        >
            <!-- Keeps the focus on the link while pressed: Safari does not focus clicked links. -->
            <Link
                v-for="option in options"
                :key="option.label"
                :href="
                    MODES.geral.path +
                    '/infinito' +
                    (option.key ? `?genero=${option.key}` : '')
                "
                :aria-current="
                    (option.key ?? undefined) === chosen?.key
                        ? 'true'
                        : undefined
                "
                class="flex min-h-11 items-center justify-between gap-2.5 rounded-md px-2.5"
                :class="
                    (option.key ?? undefined) === chosen?.key
                        ? 'bg-ink font-semibold text-page'
                        : 'hover:bg-raised'
                "
                preserve-state
                @mousedown.prevent
                @click="close"
            >
                <span>{{ option.label }}</span>
                <span
                    class="text-xs"
                    :class="
                        (option.key ?? undefined) === chosen?.key
                            ? ''
                            : 'text-muted'
                    "
                    >recorde {{ option.best }}</span
                >
            </Link>
        </nav>
    </div>
</template>
