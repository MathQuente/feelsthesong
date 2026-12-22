<script setup lang="ts">
const PATHS = {
    check: 'M5 13l5 5L19 7',
    cross: 'M6 6l12 12M18 6L6 18',
    skip: 'M5 6l6 6-6 6M13 6l6 6-6 6',
    dots: 'M5 12h.01M12 12h.01M19 12h.01',
};

/** Without a label the icon is decoration. */
defineProps<{ kind: keyof typeof PATHS; label?: string }>();
</script>

<template>
    <svg
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        :stroke-width="kind === 'dots' ? 4.5 : 3"
        stroke-linecap="round"
        stroke-linejoin="round"
        :role="label ? 'img' : undefined"
        :aria-label="label"
        :aria-hidden="label ? undefined : true"
    >
        <path :d="PATHS[kind]" />
    </svg>
</template>
