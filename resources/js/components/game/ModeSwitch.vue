<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { MODES } from '@/lib/modes';
import type { Category } from '@/types/game';

defineProps<{ category: Category; suffix?: string }>();
</script>

<template>
    <nav class="flex rounded-full bg-surface p-1 text-sm">
        <Link
            v-for="(mode, key) in MODES"
            :key="key"
            :href="mode.path + (suffix ?? '')"
            class="flex min-h-11 items-center rounded-full px-3.5 transition-colors"
            :class="
                key === category
                    ? 'bg-primary font-semibold text-on-primary'
                    : 'text-muted hover:bg-raised hover:text-ink'
            "
            :aria-current="key === category ? 'page' : undefined"
        >
            {{ mode.label }}
        </Link>
    </nav>
</template>
