<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import BrandBar from '@/components/BrandBar.vue';
import ModeSwitch from '@/components/game/ModeSwitch.vue';
import ResultIcon from '@/components/game/ResultIcon.vue';
import { savedResult } from '@/composables/useGameState';
import { MODES } from '@/lib/modes';
import type { Category, Day } from '@/types/game';

const props = defineProps<{ category: Category; days: Day[] }>();

const results = {
    won: {
        name: 'acertou',
        tone: 'bg-good text-page',
        mark: 'check',
        markTone: '',
    },
    lost: {
        name: 'errou',
        tone: 'bg-bad text-page',
        mark: 'cross',
        markTone: '',
    },
    playing: {
        name: 'em andamento',
        tone: 'bg-surface ring-2 ring-warn ring-inset',
        mark: 'dots',
        markTone: 'text-warn',
    },
} as const;

const played = computed(() =>
    props.days.map((day) => ({ ...day, result: savedResult(day.id) })),
);

const stats = computed(() => {
    const started = played.value.filter((day) => day.result);
    const finished = started.filter((day) => day.result !== 'playing');
    const won = finished.filter((day) => day.result === 'won').length;

    // Wins in a row up to the latest day; today still open does not break it.
    let streak = 0;

    for (const [index, day] of [...played.value].reverse().entries()) {
        if (day.result === 'won') {
            streak++;
        } else if (index > 0 || day.result === 'lost') {
            break;
        }
    }

    return [
        { label: 'jogados', value: started.length },
        {
            label: 'de acerto',
            value: finished.length
                ? `${Math.round((won / finished.length) * 100)}%`
                : '—',
        },
        { label: 'sequência', value: streak },
        { label: 'faltam', value: props.days.length - started.length },
    ];
});

// Months as "YYYY-MM"; the page opens on the latest one.
const months = computed(() => [
    ...new Set(props.days.map((day) => day.date.slice(0, 7))),
]);
// The day the player came from, or the latest one.
const page = usePage();
const selected = computed(() => {
    const id = Number(new URL(page.url, 'http://x').searchParams.get('dia'));

    return props.days.find((day) => day.id === id) ?? props.days.at(-1);
});

const index = ref(0);

watch(
    [months, selected],
    () =>
        (index.value = Math.max(
            0,
            months.value.indexOf(selected.value?.date.slice(0, 7) ?? ''),
        )),
    { immediate: true },
);

const month = computed(() => {
    const key = months.value[index.value];

    if (!key) {
        return null;
    }

    const [year, number] = key.split('-').map(Number);
    const first = new Date(year, number - 1, 1);
    const byDate = new Map(played.value.map((day) => [day.date, day]));
    const title = first.toLocaleDateString('pt-BR', {
        month: 'long',
        year: 'numeric',
    });

    return {
        title: title.charAt(0).toUpperCase() + title.slice(1),
        // Weeks start on Monday.
        blanks: (first.getDay() + 6) % 7,
        cells: Array.from(
            { length: new Date(year, number, 0).getDate() },
            (_, i) => ({
                date: i + 1,
                day: byDate.get(`${key}-${String(i + 1).padStart(2, '0')}`),
            }),
        ),
    };
});
</script>

<template>
    <Head title="Dias anteriores" />

    <main class="flex min-h-screen flex-col items-center bg-page p-5 text-ink">
        <div class="w-full max-w-xl space-y-6 pb-8 2xl:max-w-2xl">
            <BrandBar />

            <Link
                :href="MODES[category].path"
                class="-ml-4 btn-quiet self-start text-muted"
            >
                ← Voltar ao jogo de hoje
            </Link>

            <header class="flex flex-wrap items-center justify-between gap-3">
                <h1 class="text-3xl font-bold">Dias anteriores</h1>
                <ModeSwitch :category="category" suffix="/dias" />
            </header>

            <dl
                class="grid grid-cols-4 rounded-2xl bg-surface py-4 text-center"
            >
                <div
                    v-for="stat in stats"
                    :key="stat.label"
                    class="flex flex-col-reverse"
                >
                    <dt class="text-xs text-muted">{{ stat.label }}</dt>
                    <dd class="text-2xl font-bold tabular-nums">
                        {{ stat.value }}
                    </dd>
                </div>
            </dl>

            <template v-if="month">
                <div class="flex items-center justify-between">
                    <button
                        type="button"
                        class="flex size-11 cursor-pointer items-center justify-center rounded-md border border-line text-ink transition-colors hover:border-control hover:bg-raised focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand disabled:cursor-default disabled:text-muted disabled:opacity-40 disabled:hover:border-line disabled:hover:bg-transparent"
                        :disabled="index === 0"
                        aria-label="Mês anterior"
                        @click="index--"
                    >
                        <svg
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="2"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            aria-hidden="true"
                            class="size-5"
                        >
                            <path d="m15 18-6-6 6-6" />
                        </svg>
                    </button>
                    <h2 class="text-lg font-semibold" aria-live="polite">
                        {{ month.title }}
                    </h2>
                    <button
                        type="button"
                        class="flex size-11 cursor-pointer items-center justify-center rounded-md border border-line text-ink transition-colors hover:border-control hover:bg-raised focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand disabled:cursor-default disabled:text-muted disabled:opacity-40 disabled:hover:border-line disabled:hover:bg-transparent"
                        :disabled="index === months.length - 1"
                        aria-label="Próximo mês"
                        @click="index++"
                    >
                        <svg
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="2"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            aria-hidden="true"
                            class="size-5"
                        >
                            <path d="m9 18 6-6-6-6" />
                        </svg>
                    </button>
                </div>

                <div class="grid grid-cols-7 gap-1.5">
                    <p
                        v-for="name in [
                            'seg',
                            'ter',
                            'qua',
                            'qui',
                            'sex',
                            'sáb',
                            'dom',
                        ]"
                        :key="name"
                        class="text-center text-xs text-muted"
                    >
                        {{ name }}
                    </p>
                    <span
                        v-for="blank in month.blanks"
                        :key="`blank-${blank}`"
                    />
                    <template v-for="cell in month.cells" :key="cell.date">
                        <Link
                            v-if="cell.day"
                            :href="`/play/${cell.day.id}`"
                            class="flex min-h-12 min-w-0 flex-col rounded-lg px-[3px] py-1 sm:aspect-square sm:p-1.5"
                            :class="[
                                cell.day.result
                                    ? results[cell.day.result].tone
                                    : 'bg-surface',
                                cell.day.id === selected?.id &&
                                    'outline-2 outline-offset-2 outline-ink',
                            ]"
                            :aria-label="`Dia ${cell.date}, desafio ${cell.day.number}${cell.day.result ? `, ${results[cell.day.result].name}` : ''}`"
                        >
                            <span class="flex items-center justify-between">
                                <span class="text-[11px] opacity-70">{{
                                    cell.date
                                }}</span>
                                <ResultIcon
                                    v-if="cell.day.result"
                                    :kind="results[cell.day.result].mark"
                                    class="size-2.5"
                                    :class="results[cell.day.result].markTone"
                                />
                            </span>
                            <strong
                                class="m-auto text-xs tracking-tight tabular-nums sm:text-lg sm:tracking-normal"
                                ><span class="hidden sm:inline">#</span
                                >{{ cell.day.number }}</strong
                            >
                        </Link>
                        <span
                            v-else
                            class="min-h-12 min-w-0 px-[3px] py-1 text-[11px] text-muted opacity-30 sm:aspect-square sm:p-1.5"
                        >
                            {{ cell.date }}
                        </span>
                    </template>
                </div>

                <ul
                    aria-label="Legenda"
                    class="flex flex-wrap justify-center gap-x-4 gap-y-1.5 text-xs text-muted"
                >
                    <li
                        v-for="(item, result) in results"
                        :key="result"
                        class="flex items-center gap-1.5"
                    >
                        <span
                            class="flex size-4.5 items-center justify-center rounded"
                            :class="[item.tone, item.markTone]"
                        >
                            <ResultIcon :kind="item.mark" class="size-2.5" />
                        </span>
                        {{ item.name }}
                    </li>
                </ul>
            </template>
            <p v-else class="text-center text-muted">
                Nenhum desafio liberado ainda.
            </p>
        </div>
    </main>
</template>
