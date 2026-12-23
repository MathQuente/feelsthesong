<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { dayPath } from '@/lib/modes';
import type { Category } from '@/types/game';

const props = defineProps<{
    category: Category;
    previousNumber: number | null;
    nextNumber: number | null;
    nextResetAt: string;
}>();

const now = ref(Date.now());
let interval: ReturnType<typeof setInterval> | undefined;

onMounted(() => (interval = setInterval(() => (now.value = Date.now()), 1000)));
onBeforeUnmount(() => clearInterval(interval));

const countdown = computed(() => {
    const left = Math.max(
        0,
        Math.floor((Date.parse(props.nextResetAt) - now.value) / 1000),
    );

    return `${Math.floor(left / 3600)}h ${Math.floor((left % 3600) / 60)}m ${left % 60}s`;
});

const visit = (number: number) => router.visit(dayPath(props.category, number));
</script>

<template>
    <nav class="grid grid-cols-[1fr_auto_1fr] items-center gap-3">
        <button
            v-if="previousNumber"
            type="button"
            class="btn-secondary justify-self-start"
            @click="visit(previousNumber)"
        >
            Anterior
        </button>
        <span v-else />
        <p class="text-center text-xs text-muted">
            Novo jogo em
            <span class="block text-sm font-semibold text-ink tabular-nums">{{
                countdown
            }}</span>
        </p>
        <button
            v-if="nextNumber"
            type="button"
            class="btn-secondary justify-self-end"
            @click="visit(nextNumber)"
        >
            Próximo
        </button>
    </nav>
</template>
