<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed, nextTick, ref, watch } from 'vue';
import BrandBar from '@/components/BrandBar.vue';
import ModeSwitch from '@/components/game/ModeSwitch.vue';
import PlaySwitch from '@/components/game/PlaySwitch.vue';
import ResultIcon from '@/components/game/ResultIcon.vue';
import {
    adoptResult,
    dailySource,
    readRound,
    savedResult,
} from '@/composables/useGameState';
import { dayPath } from '@/lib/modes';
import { monthsOfYear, yearsOf } from '@/lib/months';
import { computeStats, STREAK_RULE } from '@/lib/stats';
import type { Category, Day } from '@/types/game';

const props = defineProps<{ category: Category; days: Day[] }>();

watch(
    () => props.days,
    (days) => days.forEach(adoptResult),
    { immediate: true },
);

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

    // The same rule as the statistics dialog: only wins on their own day count.
    const { streak } = computeStats(
        props.days,
        new Map(
            props.days.map((day) => [
                day.id,
                readRound(dailySource(day.id).key),
            ]),
        ),
    );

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
    const number = Number(
        new URL(page.url, 'http://x').searchParams.get('dia'),
    );

    return props.days.find((day) => day.number === number) ?? props.days.at(-1);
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

// The grid of years and months, opened from the name of the month.
const picking = ref(false);
const year = ref(0);
const title = ref<HTMLButtonElement>();
const years = computed(() => yearsOf(months.value));
const grid = computed(() => monthsOfYear(months.value, year.value));

// The mode switch reuses this page: an open grid would keep the other mode's year.
watch(
    () => props.category,
    () => (picking.value = false),
);

function togglePicker() {
    year.value = Number(months.value[index.value].slice(0, 4));
    picking.value = !picking.value;
}

/** What was tapped goes away with the grid, so the focus returns to the name. */
function closePicker(to = index.value) {
    index.value = to;
    picking.value = false;
    void nextTick(() => title.value?.focus({ preventScroll: true }));
}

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

    <main class="flex min-h-screen flex-col items-center p-6 text-ink">
        <div class="w-full max-w-md space-y-6 pb-12 lg:max-w-lg 2xl:max-w-xl">
            <BrandBar />

            <header class="flex flex-wrap items-center justify-between gap-3">
                <h1 class="text-2xl font-semibold">Dias anteriores</h1>
                <ModeSwitch :category="category" suffix="/dias" />
            </header>

            <PlaySwitch :category="category" />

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
            <p class="-mt-4 text-center text-xs text-muted">
                {{ STREAK_RULE }}
            </p>

            <div
                v-if="month"
                class="space-y-6"
                @keydown.esc="picking && closePicker()"
            >
                <div class="flex items-center justify-between gap-2">
                    <button
                        type="button"
                        class="btn-icon shrink-0"
                        :class="picking && 'invisible'"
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
                    <h2
                        class="text-base font-semibold whitespace-nowrap sm:text-lg"
                        aria-live="polite"
                    >
                        <button
                            v-if="months.length > 1"
                            ref="title"
                            type="button"
                            class="press flex min-h-11 cursor-pointer items-center gap-1 rounded-md px-1 hover:bg-raised focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                            :aria-expanded="picking"
                            @click="togglePicker"
                        >
                            {{ month.title }}
                            <svg
                                viewBox="0 0 24 24"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="2"
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                aria-hidden="true"
                                class="size-4.5"
                                :class="picking && 'rotate-180'"
                            >
                                <path d="m6 9 6 6 6-6" />
                            </svg>
                        </button>
                        <template v-else>{{ month.title }}</template>
                    </h2>
                    <button
                        type="button"
                        class="btn-icon shrink-0"
                        :class="picking && 'invisible'"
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

                <!-- Both share one cell, so opening the grid does not shorten the
                     page and move the name of the month. -->
                <div class="grid grid-cols-1">
                    <div
                        v-if="picking"
                        class="space-y-3 self-start [grid-area:1/1]"
                    >
                        <div
                            role="group"
                            aria-label="Ano"
                            class="mx-auto flex w-fit flex-wrap justify-center gap-1 rounded-3xl bg-surface p-1"
                        >
                            <button
                                v-for="option in years"
                                :key="option"
                                type="button"
                                class="press min-h-11 min-w-15 cursor-pointer rounded-full text-sm focus-visible:outline-2 focus-visible:outline-brand"
                                :class="
                                    option === year
                                        ? 'bg-primary font-semibold text-on-primary'
                                        : 'text-muted'
                                "
                                :aria-pressed="option === year"
                                @click="year = option"
                            >
                                {{ option }}
                            </button>
                        </div>
                        <div class="grid grid-cols-3 gap-2">
                            <button
                                v-for="option in grid"
                                :key="option.name"
                                type="button"
                                class="press min-h-11 cursor-pointer rounded-lg bg-surface text-sm not-disabled:hover:bg-raised focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand disabled:cursor-default disabled:bg-transparent disabled:opacity-40"
                                :class="
                                    option.index === index &&
                                    'font-bold ring-2 ring-ink ring-inset'
                                "
                                :disabled="option.index < 0"
                                :aria-current="option.index === index"
                                @click="closePicker(option.index)"
                            >
                                {{ option.name }}
                            </button>
                        </div>
                        <div class="text-center">
                            <button
                                type="button"
                                class="btn-secondary"
                                @click="closePicker(months.length - 1)"
                            >
                                Hoje
                            </button>
                        </div>
                    </div>

                    <div
                        class="space-y-6 [grid-area:1/1]"
                        :class="picking && 'invisible'"
                    >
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
                            <template
                                v-for="cell in month.cells"
                                :key="cell.date"
                            >
                                <Link
                                    v-if="cell.day"
                                    :href="dayPath(category, cell.day.number)"
                                    class="flex min-h-12 min-w-0 flex-col rounded-lg px-0.5 py-1 sm:aspect-square sm:p-1.5"
                                    :class="[
                                        cell.day.result
                                            ? results[cell.day.result].tone
                                            : 'bg-surface',
                                        cell.day.id === selected?.id &&
                                            'outline-2 outline-offset-2 outline-ink',
                                    ]"
                                    :aria-label="`Dia ${cell.date}, desafio ${cell.day.number}${cell.day.result ? `, ${results[cell.day.result].name}` : ''}`"
                                >
                                    <span
                                        class="flex items-center justify-between"
                                    >
                                        <span class="text-[11px] opacity-70">{{
                                            cell.date
                                        }}</span>
                                        <ResultIcon
                                            v-if="cell.day.result"
                                            :kind="
                                                results[cell.day.result].mark
                                            "
                                            class="size-2.5"
                                            :class="
                                                results[cell.day.result]
                                                    .markTone
                                            "
                                        />
                                    </span>
                                    <strong
                                        class="m-auto text-xs tracking-tight tabular-nums sm:text-lg sm:tracking-normal"
                                        >{{ cell.day.number }}</strong
                                    >
                                </Link>
                                <span
                                    v-else
                                    class="min-h-12 min-w-0 px-0.5 py-1 text-[11px] text-muted opacity-30 sm:aspect-square sm:p-1.5"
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
                                    <ResultIcon
                                        :kind="item.mark"
                                        class="size-2.5"
                                    />
                                </span>
                                {{ item.name }}
                            </li>
                        </ul>
                    </div>
                </div>
            </div>
            <p v-else class="text-center text-muted">
                Nenhum desafio liberado ainda.
            </p>
        </div>
    </main>
</template>
