<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import BrandLogo from '@/components/BrandLogo.vue';
import ThemeSelect from '@/components/ThemeSelect.vue';
</script>

<template>
    <div class="flex items-center justify-between gap-3">
        <Link
            href="/"
            class="brand-link flex min-h-11 w-fit items-center rounded-lg text-ink focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-brand"
        >
            <BrandLogo />
            <span class="sr-only">FeelsTheSong, início</span>
        </Link>
        <ThemeSelect />
    </div>
</template>
