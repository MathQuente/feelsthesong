<script setup lang="ts">
import { computed } from 'vue';
import SongCard from '@/components/game/SongCard.vue';
import { formatSeconds } from '@/composables/useGameState';
import {
    PREVIEW_LENGTH,
    useSnippetPlayer,
} from '@/composables/useSnippetPlayer';
import type { Song } from '@/types/game';

const props = defineProps<{
    url: string;
    limit: number;
    finished: boolean;
    /** Seconds of the preview to skip, for songs with a long intro. */
    start?: number;
    /** Known once the round ends: the player becomes the result card. */
    song?: Song | null;
}>();

const { volume, position, isPlaying, state, toggle, seek, retry } =
    useSnippetPlayer(
        () => props.url,
        () => props.limit,
        () => props.finished,
        () => props.start ?? 0,
    );

// The template re-renders on every frame of playback.
const unlocked = computed(() => formatSeconds(props.limit));

const clock = (seconds: number) =>
    `0:${String(Math.floor(seconds)).padStart(2, '0')}`;
</script>

<template>
    <div class="space-y-3 rounded-xl bg-surface p-4 shadow">
        <SongCard v-if="song" :song="song" />

        <div
            :class="
                song ? 'flex flex-row-reverse items-center gap-3' : 'space-y-3'
            "
        >
            <div class="min-w-0 flex-1">
                <p
                    v-if="state === 'error'"
                    role="alert"
                    class="text-center text-xs text-muted"
                >
                    O áudio não carregou.
                    <button
                        type="button"
                        class="ml-2 btn-secondary text-ink"
                        @click="retry"
                    >
                        Tentar de novo
                    </button>
                </p>
                <div v-else class="flex items-center gap-3">
                    <span class="shrink-0 text-xs text-muted tabular-nums">{{
                        clock(position)
                    }}</span>
                    <input
                        type="range"
                        min="0"
                        :max="PREVIEW_LENGTH - (start ?? 0)"
                        step="0.01"
                        :value="position"
                        aria-label="Posição do áudio"
                        class="-my-3 h-11 flex-1 accent-control"
                        @input="
                            seek(
                                Number(
                                    ($event.target as HTMLInputElement).value,
                                ),
                            )
                        "
                    />
                    <span v-if="state === 'loading'" class="text-xs text-muted"
                        >Carregando…</span
                    >
                </div>
            </div>

            <div class="flex justify-center">
                <button
                    type="button"
                    class="flex h-12 w-12 cursor-pointer items-center justify-center rounded-full bg-brand text-on-brand transition-opacity focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand enabled:hover:opacity-85 disabled:cursor-default disabled:opacity-50"
                    :disabled="state !== 'ready'"
                    :aria-label="isPlaying ? 'Pausar' : 'Tocar'"
                    @click="toggle"
                >
                    <svg
                        v-if="!isPlaying"
                        viewBox="0 0 24 24"
                        fill="currentColor"
                        class="ml-0.5 h-5 w-5"
                    >
                        <path d="M8 5v14l11-7z" />
                    </svg>
                    <svg
                        v-else
                        viewBox="0 0 24 24"
                        fill="currentColor"
                        class="h-5 w-5"
                    >
                        <path d="M6 5h4v14H6zM14 5h4v14h-4z" />
                    </svg>
                </button>
            </div>
        </div>

        <div class="flex items-center justify-end gap-2">
            <p v-if="!finished" class="mr-auto text-xs text-muted tabular-nums">
                Trecho liberado: {{ unlocked }}
            </p>
            <svg
                viewBox="0 0 24 24"
                fill="currentColor"
                class="h-4 w-4 text-control"
            >
                <path d="M3 10v4h4l5 5V5L7 10H3z" />
                <path
                    d="M16.5 12c0-1.77-.77-3.29-2-4.28v8.56c1.23-.99 2-2.51 2-4.28z"
                />
            </svg>
            <input
                v-model.number="volume"
                type="range"
                min="0"
                max="1"
                step="0.01"
                aria-label="Volume"
                class="-my-3 h-11 w-24 accent-control"
            />
        </div>

        <a
            v-if="song"
            :href="song.apple_url"
            target="_blank"
            rel="noopener noreferrer"
            class="btn-secondary w-full"
        >
            Ouvir na Apple Music
        </a>
    </div>
</template>
