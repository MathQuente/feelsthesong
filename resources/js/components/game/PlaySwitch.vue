<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { MODES } from '@/lib/modes';
import type { Category } from '@/types/game';

defineProps<{ category: Category; infinite?: boolean }>();
</script>

<template>
    <nav class="flex w-fit rounded-full bg-surface p-1 text-sm">
        <Link
            v-for="option in [
                { label: 'Diário', infinite: false, suffix: '' },
                { label: 'Infinito', infinite: true, suffix: '/infinito' },
            ]"
            :key="option.label"
            :href="MODES[category].path + option.suffix"
            class="rounded-full px-3.5 py-1.5"
            :class="
                option.infinite === !!infinite
                    ? 'bg-ink font-semibold text-page'
                    : 'text-muted'
            "
            :aria-current="option.infinite === !!infinite ? 'page' : undefined"
        >
            {{ option.label }}
        </Link>
    </nav>
</template>
