<script setup lang="ts">
import type { Song } from '@/types/game';

defineProps<{ song: Song }>();
</script>

<template>
    <div class="flex items-center gap-3.5 rounded-xl bg-surface p-4 shadow">
        <img
            v-if="song.artwork_url"
            :src="song.artwork_url"
            :alt="`Capa de ${song.album}`"
            class="h-22 w-22 shrink-0 rounded-md"
        />
        <div class="min-w-0 text-sm break-words text-muted">
            <p class="text-base font-semibold text-ink">{{ song.title }}</p>
            <p>{{ song.artist }}</p>
            <p>
                {{ song.album }} · {{ song.genre
                }}<template v-if="song.year"> · {{ song.year }}</template>
            </p>
        </div>
    </div>
</template>
