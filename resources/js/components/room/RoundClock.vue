<script setup lang="ts">
import { computed } from 'vue';

const props = defineProps<{
    label: string;
    seconds: number;
    /** The exact time left when the bar is drawn, fractions included. */
    from: number;
    total: number;
    /** The answer screen counts down without alarm. */
    calm?: boolean;
}>();

const fraction = (left: number) => Math.min(1, left / props.total);

// Taken once: the bar drains on its own from here, and the caller remounts it
// for the next round or phase.
const drain = {
    '--from': fraction(props.from),
    animationDuration: `${props.from}s`,
};

const urgent = computed(() => !props.calm && props.seconds <= 10);
const clock = computed(
    () =>
        `${Math.floor(props.seconds / 60)}:${String(props.seconds % 60).padStart(2, '0')}`,
);
</script>

<template>
    <div class="space-y-1.5">
        <div class="flex items-center justify-between">
            <span class="text-sm text-muted">{{ label }}</span>
            <span
                role="timer"
                class="text-2xl font-bold tabular-nums"
                :class="urgent && 'text-bad'"
            >
                {{ clock }}
            </span>
        </div>
        <div class="h-1 overflow-hidden rounded bg-line">
            <!-- With reduced motion the animation is off and the bar steps instead. -->
            <div
                class="drain h-1 origin-left rounded"
                :class="urgent ? 'bg-bad' : 'bg-ink'"
                :style="{ ...drain, transform: `scaleX(${fraction(seconds)})` }"
            />
        </div>
    </div>
</template>
