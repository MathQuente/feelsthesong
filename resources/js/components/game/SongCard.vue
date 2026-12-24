<script setup lang="ts">
import type { Song } from '@/types/game';

defineProps<{ song: Song }>();

// Empty parts are dropped, so a missing year leaves no dangling divider.
const parts = (...items: (string | number | null | undefined)[]) =>
    items.filter((item) => item !== null && item !== undefined && item !== '');
</script>

<template>
    <div class="flex items-center gap-3.5">
        <img
            v-if="song.artwork_url"
            :src="song.artwork_url"
            :alt="`Capa de ${song.album || song.title}`"
            class="h-24 w-24 shrink-0 rounded-lg"
        />
        <div class="min-w-0 text-sm break-words text-muted">
            <template v-if="song.category === 'games'">
                <p class="text-base font-semibold text-ink">{{ song.work }}</p>
                <p class="text-ink">{{ song.title }} - {{ song.artist }}</p>
                <p>
                    <template
                        v-for="(part, index) in parts(song.year, song.genre)"
                        :key="index"
                        ><span :class="{ 'whitespace-nowrap': index }"
                            ><span
                                v-if="index"
                                aria-hidden="true"
                                class="mx-1.5 text-muted/50"
                                >–</span
                            >{{ part }}</span
                        ></template
                    >
                </p>
                <p>{{ song.platforms }}</p>
                <p>{{ song.developer }}</p>
            </template>
            <template v-else-if="song.category === 'animes'">
                <p class="text-base font-semibold text-ink">{{ song.work }}</p>
                <p v-if="song.opening" class="text-ink">{{ song.opening }}</p>
                <p v-if="song.artist">{{ song.title }} - {{ song.artist }}</p>
                <p v-else-if="song.title !== song.work">{{ song.title }}</p>
                <p>
                    <template
                        v-for="(part, index) in parts(
                            song.year,
                            song.genre,
                            song.status,
                            song.episodes && `${song.episodes} episódios`,
                        )"
                        :key="index"
                        ><span :class="{ 'whitespace-nowrap': index }"
                            ><span
                                v-if="index"
                                aria-hidden="true"
                                class="mx-1.5 text-muted/50"
                                >–</span
                            >{{ part }}</span
                        ></template
                    >
                </p>
            </template>
            <template v-else>
                <p class="text-base font-semibold text-ink">{{ song.title }}</p>
                <p>{{ song.artist }}</p>
                <p>
                    <template
                        v-for="(part, index) in parts(
                            song.album,
                            song.genre,
                            song.year,
                        )"
                        :key="index"
                        ><span :class="{ 'whitespace-nowrap': index }"
                            ><span
                                v-if="index"
                                aria-hidden="true"
                                class="mx-1.5 text-muted/50"
                                >–</span
                            >{{ part }}</span
                        ></template
                    >
                </p>
            </template>
        </div>
    </div>
</template>
