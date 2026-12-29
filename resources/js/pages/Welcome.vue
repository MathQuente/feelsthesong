<script lang="ts">
// Lasts until the tab reloads: going back to the home does not replay the entrance.
let entered = false;
</script>

<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed, onMounted } from 'vue';
import BrandBar from '@/components/BrandBar.vue';
import Fireworks from '@/components/Fireworks.vue';
import { MODES } from '@/lib/modes';

const props = defineProps<{ challengeCount: number }>();

const enter = !entered;

// Only the browser mounts: the server renders each visit anew.
onMounted(() => (entered = true));

/** The classes and place in line of a part that rises on the first visit. */
const rise = (order: number) =>
    enter ? { class: 'rise', style: { '--i': order } } : {};

const BAR_COUNT = 90;

const wave = Array.from({ length: BAR_COUNT }, (_, i) => {
    const envelope = Math.exp(
        -(((i - (BAR_COUNT - 1) / 2) / (BAR_COUNT * 0.3)) ** 2),
    );
    const texture = Math.abs(Math.sin(i * 0.43) * Math.cos(i * 0.17 + 1));

    return {
        height: 8 + Math.round(84 * envelope * (0.3 + 0.7 * texture)),
        delay: -((i * 0.37) % 4),
    };
});

const links = [
    { label: 'Modo infinito', href: `${MODES.geral.path}/infinito` },
    { label: 'Salas com amigos', href: '/salas' },
    { label: 'Pedir uma música', href: '/pedidos' },
];

const countLine = computed(() =>
    props.challengeCount === 1
        ? 'Já é 1 desafio diário no modo Geral.'
        : `Já são ${props.challengeCount.toLocaleString('pt-BR')} desafios diários no modo Geral.`,
);
</script>

<template>
    <Head title="Ouça um trecho, adivinhe a música" />

    <main
        class="festive-full relative isolate flex min-h-screen flex-col overflow-x-clip p-6 text-ink"
    >
        <div
            class="hero-wave pointer-events-none absolute inset-0 -z-10 flex items-center justify-between gap-1 overflow-hidden px-6"
            :class="enter && 'bloom'"
            aria-hidden="true"
        >
            <span
                v-for="(bar, index) in wave"
                :key="index"
                class="max-w-1.5 flex-1 rounded-full bg-brand/15 max-sm:odd:hidden"
                :style="{
                    height: `${bar.height}%`,
                    animationDelay: `${bar.delay}s`,
                }"
            />
        </div>

        <Fireworks />

        <BrandBar v-bind="rise(0)" />

        <div
            class="flex flex-1 flex-col items-center justify-center pt-6 pb-10 text-center"
        >
            <h1
                v-bind="rise(1)"
                class="max-w-[16ch] text-4xl leading-[1.06] font-bold tracking-tight text-balance [overflow-wrap:anywhere] sm:max-w-none sm:text-6xl lg:max-w-[15ch] lg:text-7xl xl:text-[5rem]"
            >
                Ouça um trecho. Adivinhe a música.
            </h1>
            <p
                v-bind="rise(2)"
                class="mt-5 max-w-[40ch] text-base text-hero-muted xl:mt-6 xl:text-xl"
            >
                Um desafio novo por dia. Quando quiser mais, jogue no modo
                infinito ou chame amigos para uma sala.
            </p>
            <Link
                v-bind="rise(3)"
                :href="MODES.geral.path"
                class="press mt-8 inline-flex min-h-13 items-center rounded-xl bg-action px-7 font-semibold whitespace-nowrap text-on-action hover:bg-[color-mix(in_oklab,var(--action),var(--ink)_14%)] focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-brand xl:mt-9 xl:min-h-16 xl:px-9 xl:text-xl"
            >
                Jogar o desafio de hoje
            </Link>
            <nav
                v-bind="rise(4)"
                class="mt-2 flex flex-wrap justify-center gap-x-2"
                aria-label="Outros modos"
            >
                <Link
                    v-for="link in links"
                    :key="link.href"
                    :href="link.href"
                    class="flex min-h-11 items-center rounded-lg px-2 whitespace-nowrap text-hero-muted hover:text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand xl:text-lg"
                >
                    {{ link.label }}
                </Link>
            </nav>
            <p
                v-if="challengeCount > 0"
                v-bind="rise(5)"
                class="mt-3 text-sm text-balance text-hero-muted"
            >
                {{ countLine }}
            </p>
        </div>
    </main>
</template>
