<template>
    <!-- A small chip inside a target tall enough to touch. -->
    <button
        type="button"
        class="group press flex min-h-11 shrink-0 cursor-pointer items-center focus-visible:outline-none"
    >
        <span
            class="rounded-md border border-edge px-2.5 py-0.5 text-xs text-ink transition-colors group-hover:border-muted group-hover:bg-raised group-focus-visible:outline-2 group-focus-visible:outline-offset-2 group-focus-visible:outline-brand"
        >
            <slot />
        </span>
    </button>
</template>
