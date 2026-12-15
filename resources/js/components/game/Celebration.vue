<script setup lang="ts">
defineProps<{ big: boolean }>();

const COLORS = ['#4ade80', '#22c55e', '#bbf7d0', '#facc15'];

// A first-try win gets a wider and denser burst.
function piece(index: number, total: number, big: boolean) {
    const angle = (index / total) * Math.PI * 2;
    const distance = (big ? 180 : 90) + (index % 5) * (big ? 45 : 14);

    return {
        '--x': `${Math.cos(angle) * distance}px`,
        '--y': `${Math.sin(angle) * distance}px`,
        backgroundColor: COLORS[index % (big ? COLORS.length : 2)],
        animationDelay: `${big ? (index % 3) * 180 : 0}ms`,
    };
}
</script>

<template>
    <div
        class="pointer-events-none fixed inset-0 z-20 flex items-center justify-center overflow-hidden"
        aria-hidden="true"
    >
        <span
            v-for="n in big ? 90 : 18"
            :key="n"
            class="confetti"
            :style="piece(n, big ? 90 : 18, big)"
        />
    </div>
</template>
