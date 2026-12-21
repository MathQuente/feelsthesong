<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

const props = defineProps<{
    previousId: number | null;
    nextId: number | null;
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

const visit = (id: number) => router.visit(`/play/${id}`);
</script>

<template>
    <nav class="grid grid-cols-[1fr_auto_1fr] items-center gap-3">
        <button
            v-if="previousId"
            type="button"
            class="cursor-pointer justify-self-start rounded border border-line px-4 py-2 text-sm transition-colors hover:border-control hover:bg-raised"
            @click="visit(previousId)"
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
            v-if="nextId"
            type="button"
            class="cursor-pointer justify-self-end rounded border border-line px-4 py-2 text-sm transition-colors hover:border-control hover:bg-raised"
            @click="visit(nextId)"
        >
            Próximo
        </button>
    </nav>
</template>
