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
            class="rounded-full px-3.5 py-1.5 transition-colors"
            :class="
                key === category
                    ? 'bg-ink font-semibold text-page'
                    : 'text-muted hover:bg-raised hover:text-ink'
            "
            :aria-current="key === category ? 'page' : undefined"
        >
            {{ mode.label }}
        </Link>
    </nav>
</template>
