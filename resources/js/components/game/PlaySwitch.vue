<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { MODES } from '@/lib/modes';
import type { Category } from '@/types/game';

const props = defineProps<{
    category: Category;
    infinite?: boolean;
    rooms?: boolean;
}>();

const options = computed(() => [
    {
        label: 'Diário',
        href: MODES[props.category].path,
        on: !props.infinite && !props.rooms,
    },
    {
        label: 'Infinito',
        href: `${MODES[props.category].path}/infinito`,
        on: !!props.infinite,
    },
    // Rooms are of every theme; the theme only tells Diário and Infinito where to go back.
    {
        label: 'Salas',
        href: `/salas?tema=${props.category}`,
        on: !!props.rooms,
    },
]);
</script>

<template>
    <nav class="flex w-fit rounded-full bg-surface p-1 text-sm">
        <Link
            v-for="option in options"
            :key="option.label"
            :href="option.href"
            class="rounded-full px-3.5 py-1.5"
            :class="option.on ? 'bg-ink font-semibold text-page' : 'text-muted'"
            :aria-current="option.on ? 'page' : undefined"
        >
            {{ option.label }}
        </Link>
    </nav>
</template>
