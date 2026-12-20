<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import BrandBar from '@/components/BrandBar.vue';
import { MODES } from '@/lib/modes';

const links = [
    { label: 'Modo infinito', href: `${MODES.geral.path}/infinito` },
    { label: 'Salas com amigos', href: '/salas' },
];
</script>

<template>
    <Head title="Ouça um trecho, adivinhe a música" />

    <main class="flex min-h-screen flex-col items-center bg-page p-6 text-ink">
        <div
            class="w-full max-w-5xl space-y-6 pb-12 lg:px-6 xl:max-w-6xl 2xl:max-w-[84rem]"
        >
            <BrandBar />

            <div
                class="grid items-center gap-10 pt-6 lg:grid-cols-[1.1fr_1fr] lg:gap-14 lg:pt-16 xl:pt-14 2xl:pt-16"
            >
                <div>
                    <h1
                        class="text-4xl leading-[1.06] font-bold tracking-tight text-balance lg:text-6xl xl:text-7xl"
                    >
                        Ouça um trecho. Adivinhe a música.
                    </h1>
                    <p
                        class="mt-4 max-w-[40ch] text-base text-muted xl:mt-6 xl:text-xl"
                    >
                        Um desafio novo por dia. Quando quiser mais, jogue no
                        modo infinito ou chame amigos para uma sala.
                    </p>
                    <Link
                        :href="MODES.geral.path"
                        class="mt-7 inline-flex min-h-13 items-center rounded-xl bg-brand px-7 font-semibold text-on-brand transition-[background-color,transform] duration-150 hover:bg-[color-mix(in_oklab,var(--brand),var(--ink)_14%)] focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-brand active:scale-[0.98] motion-reduce:transition-none motion-reduce:active:scale-100 xl:mt-9 xl:min-h-16 xl:px-9 xl:text-xl"
                    >
                        Jogar o desafio de hoje
                    </Link>
                    <nav class="mt-2 flex flex-wrap" aria-label="Outros modos">
                        <Link
                            v-for="link in links"
                            :key="link.href"
                            :href="link.href"
                            class="flex min-h-11 items-center rounded-lg pr-5 text-muted hover:text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand xl:text-lg"
                        >
                            {{ link.label }}
                        </Link>
                    </nav>
                </div>

                <div
                    class="relative h-85 overflow-hidden rounded-2xl border border-line lg:h-[30rem] lg:overflow-visible lg:rounded-none lg:border-0 xl:h-[36rem] 2xl:h-[38rem]"
                >
                    <picture>
                        <source
                            media="(prefers-color-scheme: dark)"
                            srcset="/img/landing/dias-dark.jpg"
                        />
                        <img
                            src="/img/landing/dias-light.jpg"
                            width="700"
                            height="1113"
                            alt="Calendário dos dias anteriores"
                            loading="lazy"
                            class="absolute top-0 left-40 z-0 hidden w-52 rounded-2xl border border-line shadow-lg lg:block xl:left-56 xl:w-64 2xl:left-60 2xl:w-72"
                        />
                    </picture>
                    <picture>
                        <source
                            media="(prefers-color-scheme: dark)"
                            srcset="/img/landing/play-dark.jpg"
                        />
                        <img
                            src="/img/landing/play-light.jpg"
                            width="700"
                            height="1113"
                            alt="Tela do desafio do dia"
                            class="-mt-2 w-full lg:absolute lg:top-12 lg:left-0 lg:z-10 lg:mt-0 lg:w-52 lg:rounded-2xl lg:border lg:border-line lg:shadow-lg xl:top-14 xl:w-64 2xl:top-16 2xl:w-72"
                        />
                    </picture>
                </div>
            </div>
        </div>
    </main>
</template>
