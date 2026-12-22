<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed, onMounted, ref } from 'vue';
import { dailyPath } from '@/lib/lastDay';
import { MODES } from '@/lib/modes';
import type { Category } from '@/types/game';

const props = defineProps<{
    category: Category;
    infinite?: boolean;
    rooms?: boolean;
}>();

// Read in the browser only, so the server's page and the first paint agree.
const daily = ref(MODES[props.category].path);

onMounted(() => (daily.value = dailyPath(props.category)));

const options = computed(() => [
    {
        label: 'Diário',
        href: daily.value,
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
    <nav class="flex border-b border-line text-sm">
        <Link
            v-for="option in options"
            :key="option.label"
            :href="option.href"
            class="-mb-px flex min-h-11 items-center border-b-2 px-3 transition-colors focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-brand"
            :class="
                option.on
                    ? 'border-accent font-semibold text-ink'
                    : 'border-transparent text-muted hover:border-line hover:text-ink'
            "
            :aria-current="option.on ? 'page' : undefined"
        >
            {{ option.label }}
        </Link>
    </nav>
</template>
