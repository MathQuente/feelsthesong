<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import type { Category } from '@/types/game';

defineProps<{ category: Category; suffix?: string }>();

const modes: { category: Category; label: string; href: string }[] = [
    { category: 'geral', label: 'Geral', href: '/play' },
    { category: 'animes', label: 'Animes', href: '/play/animes' },
];
</script>

<template>
    <nav class="flex rounded-full bg-surface p-1 text-sm">
        <Link
            v-for="mode in modes"
            :key="mode.category"
            :href="mode.href + (suffix ?? '')"
            class="rounded-full px-3.5 py-1.5"
            :class="
                mode.category === category
                    ? 'bg-ink font-semibold text-page'
                    : 'text-muted'
            "
            :aria-current="mode.category === category ? 'page' : undefined"
        >
            {{ mode.label }}
        </Link>
    </nav>
</template>
