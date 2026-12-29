<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, useTemplateRef } from 'vue';
import { startFireworks } from '@/lib/fireworks';

const KEY = 'guess-the-audio:fireworks';

const canvas = useTemplateRef<HTMLCanvasElement>('canvas');
// False on the server and outside New Year: there is nothing to turn off.
const available = ref(false);
const enabled = ref(true);

let stop: (() => void) | undefined;
let observer: MutationObserver | undefined;

function sync() {
    const wanted = available.value && enabled.value;

    if (wanted && !stop && canvas.value) {
        stop = startFireworks(canvas.value);
    } else if (!wanted && stop) {
        stop();
        stop = undefined;
    }
}

function toggle() {
    enabled.value = !enabled.value;

    try {
        window.localStorage.setItem(KEY, enabled.value ? 'on' : 'off');
    } catch {
        // Storage may be unavailable; the choice still applies until leaving.
    }

    sync();
}

onMounted(() => {
    const root = document.documentElement;
    const still = window.matchMedia('(prefers-reduced-motion: reduce)');

    try {
        enabled.value = window.localStorage.getItem(KEY) !== 'off';
    } catch {
        // Storage may be unavailable; they stay on.
    }

    // The theme can change without leaving the page.
    const check = () => {
        available.value = root.dataset.theme === 'anonovo' && !still.matches;
        sync();
    };

    observer = new MutationObserver(check);
    observer.observe(root, { attributeFilter: ['data-theme'] });
    check();
});

onBeforeUnmount(() => {
    observer?.disconnect();
    stop?.();
});
</script>

<template>
    <canvas
        ref="canvas"
        class="pointer-events-none fixed inset-0 -z-10 h-full w-full"
        aria-hidden="true"
    />
    <button
        v-if="available"
        type="button"
        class="fixed right-4 bottom-4 z-10 cursor-pointer rounded-full border border-line bg-surface px-4 py-2 text-sm text-ink"
        @click="toggle"
    >
        {{ enabled ? 'Desativar fogos' : 'Ativar fogos' }}
    </button>
</template>
