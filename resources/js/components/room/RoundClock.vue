<script setup lang="ts">
import { computed } from 'vue';

const props = defineProps<{
    label: string;
    seconds: number;
    total: number;
    /** The answer screen counts down without alarm. */
    calm?: boolean;
}>();

const urgent = computed(() => !props.calm && props.seconds <= 10);
const width = computed(
    () => `${Math.min(100, (props.seconds / props.total) * 100)}%`,
);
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
        <div class="h-1 rounded bg-line">
            <div
                class="h-1 rounded"
                :class="urgent ? 'bg-bad' : 'bg-ink'"
                :style="{ width }"
            />
        </div>
    </div>
</template>
