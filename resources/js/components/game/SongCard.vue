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
            <template v-if="song.category === 'games'">
                <p class="text-base font-semibold text-ink">{{ song.work }}</p>
                <p class="text-ink">{{ song.title }} — {{ song.artist }}</p>
                <p>{{ song.year }} · {{ song.genre }}</p>
                <p>{{ song.platforms }}</p>
                <p>{{ song.developer }}</p>
            </template>
            <template v-else-if="song.category === 'animes'">
                <p class="text-base font-semibold text-ink">{{ song.work }}</p>
                <p v-if="song.opening" class="text-ink">{{ song.opening }}</p>
                <p>{{ song.title }} — {{ song.artist }}</p>
                <p>
                    {{ song.year }} · {{ song.genre }} · {{ song.status }} ·
                    {{ song.episodes }} episódios
                </p>
            </template>
            <template v-else>
                <p class="text-base font-semibold text-ink">{{ song.title }}</p>
                <p>{{ song.artist }}</p>
                <p>
                    {{ song.album }} · {{ song.genre
                    }}<template v-if="song.year"> · {{ song.year }}</template>
                </p>
            </template>
        </div>
    </div>
</template>
