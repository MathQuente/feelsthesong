<script setup lang="ts">
import { computed, nextTick, ref, useTemplateRef } from 'vue';
import EarIcon from '@/components/game/EarIcon.vue';
import RadarChart from '@/components/game/RadarChart.vue';
import ShareResult from '@/components/game/ShareResult.vue';
import {
    dailySource,
    readRound,
    saveRound,
    stateUrlFor,
} from '@/composables/useGameState';
import type { SavedRound } from '@/composables/useGameState';
import { computeStats, TITLES } from '@/lib/stats';
import type { Stats, StatsDay } from '@/lib/stats';
import type { RoundState } from '@/types/game';

/** How many old results are completed at once. */
const PARALLEL = 4;

const props = defineProps<{ today: string }>();

const dialog = useTemplateRef<HTMLDialogElement>('dialog');
const titleList = useTemplateRef<HTMLUListElement>('titleList');
const stats = ref<Stats | null>(null);
/** Today's round, once it has ended. */
const finished = ref<(SavedRound & { id: number; number: number }) | null>(
    null,
);
const showTitles = ref(false);
const loading = ref(false);
/** The list of days did not arrive. */
const offline = ref(false);
/** Some old results could not be completed. */
const incomplete = ref(false);

async function json<T>(url: string): Promise<T> {
    const response = await fetch(url, {
        headers: { Accept: 'application/json' },
    });

    if (!response.ok) {
        throw new Error(`Request failed: ${response.status}`);
    }

    return response.json();
}

// Results saved before the statistics existed have no genre or year yet.
async function complete(id: number) {
    const source = dailySource(id);
    const guesses = readRound(source.key).guesses ?? [];
    const state = await json<RoundState>(stateUrlFor(source.stateUrl, guesses));

    saveRound(source, guesses, state);
}

async function load() {
    // Closing and reopening must not fetch the same rounds twice at once.
    if (loading.value) {
        return;
    }

    loading.value = true;
    offline.value = false;
    incomplete.value = false;

    try {
        const { days } = await json<{ days: StatsDay[] }>(
            '/play/estatisticas/dias',
        );
        const results = new Map<number, SavedRound>();
        const pending: number[] = [];

        for (const { id, date } of days) {
            const round = readRound(dailySource(id).key);
            results.set(id, round);

            if (
                round.guesses?.length &&
                round.status !== 'playing' &&
                (round.genre === undefined ||
                    // Today's result is shared from here, with its squares.
                    (date === props.today && round.near === undefined))
            ) {
                pending.push(id);
            }
        }

        async function worker() {
            for (let id = pending.pop(); id; id = pending.pop()) {
                try {
                    await complete(id);
                    results.set(id, readRound(dailySource(id).key));
                } catch {
                    incomplete.value = true;
                }
            }
        }

        await Promise.all(Array.from({ length: PARALLEL }, worker));

        stats.value = computeStats(days, results);

        const day = days.find((d) => d.date === props.today);
        const round = day && results.get(day.id);
        finished.value =
            day && (round?.status === 'won' || round?.status === 'lost')
                ? { ...round, id: day.id, number: day.number }
                : null;
    } catch {
        offline.value = true;
    } finally {
        loading.value = false;
    }
}

function open() {
    showTitles.value = false;
    dialog.value?.showModal();
    void load();
}

async function toggleTitles() {
    showTitles.value = !showTitles.value;
    await nextTick();

    const list = titleList.value;
    const current = list?.querySelector<HTMLElement>('[aria-current]');

    if (list && current) {
        list.scrollTop = current.offsetTop - list.clientHeight / 2;
    }
}

const earned = computed(() =>
    TITLES.filter((title) => title.from <= (stats.value?.wins ?? 0)),
);

const maxTries = computed(() =>
    Math.max(...(stats.value?.distribution ?? []), 1),
);

const average = computed(() =>
    stats.value?.average?.toFixed(1).replace('.', ','),
);

const topDecade = computed(() =>
    Math.max(...(stats.value?.decades.map(([, wins]) => wins) ?? []), 1),
);

const missing = computed(() =>
    stats.value?.nextTitle ? stats.value.nextTitle.from - stats.value.wins : 0,
);

const numbers = computed(() => {
    const s = stats.value;

    return s
        ? [
              { label: 'Jogadas', value: s.played },
              { label: 'Vitórias', value: s.wins },
              { label: 'Vitória %', value: s.rate },
              { label: 'Sequência', value: s.streak },
              { label: 'Recorde', value: s.best },
          ]
        : [];
});

/** Where old results would go once they are completed. */
const noData = computed(() =>
    stats.value?.wins
        ? 'Aparece quando os dados antigos forem completados.'
        : 'Aparece depois da primeira vitória.',
);
</script>

<template>
    <button
        type="button"
        class="cursor-pointer hover:underline hover:underline-offset-4"
        @click="open"
    >
        Estatísticas
    </button>

    <dialog
        ref="dialog"
        aria-labelledby="stats-title"
        class="m-auto max-h-[92vh] w-[min(28rem,calc(100vw-1rem))] overflow-auto rounded-2xl border border-line bg-surface p-5 text-left text-sm break-words text-ink tabular-nums backdrop:bg-black/70"
        @click.self="dialog?.close()"
    >
        <div class="flex items-center justify-between gap-2">
            <h2 id="stats-title" class="text-xl font-semibold">Estatísticas</h2>
            <button
                type="button"
                aria-label="Fechar"
                class="grid h-10 w-10 cursor-pointer place-items-center rounded-md border border-line text-muted transition-colors hover:border-control hover:bg-raised hover:text-ink focus-visible:border-control focus-visible:text-ink"
                @click="dialog?.close()"
            >
                <svg
                    width="14"
                    height="14"
                    viewBox="0 0 14 14"
                    stroke="currentColor"
                    stroke-width="1.8"
                    stroke-linecap="round"
                    aria-hidden="true"
                >
                    <path d="M2 2l10 10M12 2L2 12" />
                </svg>
            </button>
        </div>

        <p v-if="loading" role="status" class="py-16 text-center text-muted">
            Juntando seus resultados…
        </p>
        <p v-else-if="offline" role="alert" class="py-12 text-center">
            Não foi possível falar com o servidor.
            <button type="button" class="ml-2 underline" @click="load">
                Tentar de novo
            </button>
        </p>
        <p v-else-if="stats && !stats.played" class="py-12 text-center">
            Nenhuma partida ainda.<br />
            <span class="text-muted"
                >Jogue o desafio de hoje para começar.</span
            >
        </p>
        <template v-else-if="stats">
            <p v-if="incomplete" role="alert" class="mt-3 text-xs text-muted">
                Não foi possível completar os dados antigos.
                <button type="button" class="ml-2 underline" @click="load">
                    Tentar de novo
                </button>
            </p>

            <dl
                class="mt-3.5 flex justify-between gap-1 border-y border-line py-3 whitespace-nowrap"
            >
                <div
                    v-for="item in numbers"
                    :key="item.label"
                    class="flex flex-col-reverse"
                >
                    <dt class="text-[11px] text-muted">{{ item.label }}</dt>
                    <dd class="text-2xl leading-tight font-semibold">
                        {{ item.value }}
                    </dd>
                </div>
            </dl>

            <div class="mt-3.5 text-center">
                <button
                    type="button"
                    :disabled="!earned.length"
                    :aria-expanded="showTitles"
                    class="inline-flex cursor-pointer items-center gap-1.5 text-[17px] font-bold disabled:cursor-default"
                    @click="toggleTitles"
                >
                    Título
                    <svg
                        v-if="earned.length"
                        width="18"
                        height="18"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="2"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        aria-hidden="true"
                    >
                        <path
                            :d="showTitles ? 'M6 15l6-6 6 6' : 'M6 9l6 6 6-6'"
                        />
                    </svg>
                </button>
                <ul
                    v-if="showTitles && earned.length"
                    ref="titleList"
                    class="relative mt-1 mb-3 max-h-48 overflow-auto border-y border-line leading-7 text-muted"
                >
                    <li
                        v-for="title in earned"
                        :key="title.from"
                        :aria-current="
                            title.from === stats.title?.from
                                ? 'true'
                                : undefined
                        "
                        :class="{
                            'font-bold text-good':
                                title.from === stats.title?.from,
                        }"
                    >
                        {{ title.name }}: {{ title.from }}
                    </li>
                </ul>
                <p
                    class="mt-1 flex items-center justify-center gap-2.5 text-lg"
                >
                    <EarIcon
                        :class="stats.title ? 'text-good' : 'text-muted'"
                    />
                    <span>{{
                        stats.title
                            ? `Seu título: ${stats.title.name}!`
                            : 'Sem título ainda'
                    }}</span>
                    <EarIcon
                        class="-scale-x-100"
                        :class="stats.title ? 'text-good' : 'text-muted'"
                    />
                </p>
                <p class="text-[13px] text-muted italic">
                    <template v-if="stats.nextTitle">
                        ({{
                            missing === 1
                                ? 'falta 1 vitória'
                                : `faltam ${missing} vitórias`
                        }}
                        para subir)
                    </template>
                    <template v-else>(título máximo)</template>
                </p>
            </div>

            <h3 class="mt-6 mb-3 flex items-baseline justify-between gap-2">
                <span class="font-semibold">Em qual tentativa você acerta</span>
                <span v-if="average" class="text-xs text-muted"
                    >média {{ average }}ª</span
                >
            </h3>
            <div
                v-for="(count, i) in stats.distribution"
                :key="i"
                class="grid h-6 grid-cols-[0.875rem_1fr_2rem] items-center gap-3"
                :class="{
                    'font-bold text-good':
                        finished?.status === 'won' && finished.attempts === i,
                }"
            >
                <span>{{ i + 1 }}</span>
                <span class="h-1.5 rounded-full bg-raised">
                    <span
                        class="block h-full rounded-full"
                        :class="
                            finished?.status === 'won' &&
                            finished.attempts === i
                                ? 'bg-good'
                                : 'bg-muted'
                        "
                        :style="{ width: `${(100 * count) / maxTries}%` }"
                    />
                </span>
                <span class="text-right">{{ count }}</span>
            </div>

            <h3 class="mt-6 mb-3 font-semibold">Acertos por década</h3>
            <ul v-if="stats.decades.length" class="flex items-end gap-2">
                <li
                    v-for="[decade, wins] in stats.decades"
                    :key="decade"
                    class="min-w-0 flex-1 text-center text-xs"
                    :class="{ 'text-good': wins === topDecade }"
                >
                    <b class="mb-1.5 block">{{ wins }}</b>
                    <!-- Twelve blocks, lit from the bottom like an equalizer. -->
                    <span
                        aria-hidden="true"
                        class="mx-auto flex h-24 max-w-9 flex-col-reverse gap-0.5"
                    >
                        <span
                            v-for="block in 12"
                            :key="block"
                            class="flex-1"
                            :class="
                                block >
                                Math.max(1, Math.round((12 * wins) / topDecade))
                                    ? 'bg-raised'
                                    : wins === topDecade
                                      ? 'bg-good'
                                      : 'bg-muted'
                            "
                        />
                    </span>
                    <span class="mt-1.5 block">{{ decade }}</span>
                </li>
            </ul>
            <p v-else class="text-muted">{{ noData }}</p>

            <h3 class="mt-6 mb-3 flex items-baseline justify-between gap-2">
                <span class="font-semibold">Gêneros</span>
                <span class="text-xs text-muted">% de acerto</span>
            </h3>
            <RadarChart v-if="stats.genres.length > 2" :axes="stats.genres" />
            <template v-else-if="stats.genres.length">
                <p v-for="genre in stats.genres" :key="genre.name">
                    {{ genre.name }}: {{ genre.rate }}%
                </p>
                <p class="text-muted">O gráfico aparece com 3 gêneros.</p>
            </template>
            <p v-else class="text-muted">{{ noData }}</p>

            <ShareResult
                v-if="finished"
                class="mt-5 text-center"
                category="geral"
                :number="finished.number"
                :challenge-id="finished.id"
                :won="finished.status === 'won'"
                :misses="finished.attempts ?? 0"
                :guesses="finished.guesses ?? []"
                :near="finished.near ?? []"
            />
        </template>
    </dialog>
</template>
