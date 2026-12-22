<script setup lang="ts">
defineProps<{
    /** A failed request, which the player can run again. Without it, a form error. */
    retryable?: boolean;
    busy?: boolean;
}>();

defineEmits<{ retry: [] }>();
</script>

<template>
    <div :class="retryable && 'flex flex-col items-center gap-2 text-center'">
        <!-- Only the message is announced, not the button. -->
        <p
            role="alert"
            :class="retryable ? 'text-xs text-muted' : 'text-sm text-bad'"
        >
            <slot />
        </p>
        <button
            v-if="retryable"
            type="button"
            class="btn-secondary"
            :disabled="busy"
            @click="$emit('retry')"
        >
            Tentar de novo
        </button>
    </div>
</template>
