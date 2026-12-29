<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, onMounted, ref, watch } from 'vue';
import BrandBar from '@/components/BrandBar.vue';
import ChipButton from '@/components/ChipButton.vue';
import ErrorNotice from '@/components/ErrorNotice.vue';
import AttemptTracker from '@/components/game/AttemptTracker.vue';
import AudioPlayer from '@/components/game/AudioPlayer.vue';
import Celebration from '@/components/game/Celebration.vue';
import GuessInput from '@/components/game/GuessInput.vue';
import GuessList from '@/components/game/GuessList.vue';
import NicknameLine from '@/components/room/NicknameLine.vue';
import RoomSettingsFields from '@/components/room/RoomSettingsFields.vue';
import RoundClock from '@/components/room/RoundClock.vue';
import Scoreboard from '@/components/room/Scoreboard.vue';
import { DURATIONS, MAX_ATTEMPTS } from '@/composables/useGameState';
import { useRoom } from '@/composables/useRoom';
import { MODES } from '@/lib/modes';
import { savedNickname, saveNickname } from '@/lib/nickname';
import { useSkipQueue } from '@/lib/skipQueue';
import type { RoomSettings } from '@/types/game';

const props = defineProps<{
    code: string;
    found: boolean;
    genres: { key: string; label: string }[];
}>();

const {
    state,
    gone,
    offline,
    refused,
    busy,
    retrying,
    secondsLeft,
    remaining,
    send,
    sendSkip,
    reload,
} = useRoom(props.code);

const nickname = ref('');
const copied = ref(false);
const notice = ref('');

onMounted(() => (nickname.value = savedNickname()));

async function join(name: string) {
    if (await send('entrar', { nickname: name })) {
        saveNickname(name);
    }
}

/** A copy taken on opening, so the refreshes of the room do not undo a choice. */
const draft = ref<RoomSettings | null>(null);

function editSettings() {
    const room = state.value!;

    refused.value = '';
    draft.value = {
        visibility: room.visibility,
        category: room.category,
        genre: room.genre?.key ?? '',
        rounds: room.wanted_rounds,
        seconds: room.seconds,
    };
}

function closeSettings() {
    draft.value = null;
    refused.value = '';
}

async function saveSettings() {
    if (await send('configurar', draft.value!)) {
        draft.value = null;
    }
}

watch(
    () => state.value?.status === 'waiting' && !!state.value.me?.host,
    (editable) => {
        if (!editable && draft.value) {
            closeSettings();
        }
    },
);

async function leave() {
    if (await send('sair')) {
        router.visit('/salas');
    }
}

async function copyLink() {
    try {
        await navigator.clipboard.writeText(window.location.href);
        copied.value = true;
    } catch {
        // Outside a secure page there is no clipboard; the address bar has the link.
        notice.value = 'Copie o endereço da barra do navegador.';
    }
}

watch(
    () => state.value?.players.find((player) => player.host),
    (host, previous) => {
        if (host && previous && host.id !== previous.id) {
            notice.value =
                host.id === state.value?.me?.id
                    ? 'Agora você é o dono da sala.'
                    : `Agora o dono da sala é ${host.nickname}.`;
        }
    },
);

const current = computed(() => state.value?.current ?? null);
const mine = computed(() => current.value?.me ?? null);
const revealed = computed(() => current.value?.phase === 'reveal');
const finished = computed(
    () => revealed.value || (!!mine.value && mine.value.status !== 'playing'),
);

const skips = useSkipQueue(sendSkip);

watch(() => current.value?.number, skips.drop);

/** The attempts on screen, counting the skips still on their way. */
const attempts = computed(() => {
    const confirmed = mine.value?.attempts ?? 0;

    return mine.value?.status === 'playing'
        ? skips.shown(current.value!.number, confirmed)
        : confirmed;
});

const guesses = computed(() => {
    const confirmed = mine.value?.guesses ?? [];

    return [
        ...confirmed,
        ...Array<null>(Math.max(0, attempts.value - confirmed.length)).fill(
            null,
        ),
    ];
});

/** The scoreboard counts my skips at once too; points still come from the server. */
const roundPlayers = computed(() =>
    (state.value?.players ?? []).map((player) =>
        player.id === state.value?.me?.id && player.progress
            ? {
                  ...player,
                  progress: { ...player.progress, attempts: attempts.value },
              }
            : player,
    ),
);

/** A typed guess on its way: a skip sent beside it could reach the server first. */
const guessing = ref(false);

/** Giving up is never queued, so its button waits for the skips before it. */
const giveUpLocked = computed(
    () => attempts.value + 1 >= MAX_ATTEMPTS && skips.pending.value > 0,
);

function skip() {
    if (guessing.value || busy.value || giveUpLocked.value) {
        return;
    }

    const round = current.value!.number;

    if (attempts.value + 1 < MAX_ATTEMPTS) {
        skips.skip(round, attempts.value);
    } else {
        void send('palpite', { guess: null, round });
    }
}

/** A typed guess waits for the skips clicked before it. */
async function guess(text: string) {
    if (guessing.value) {
        return;
    }

    const round = current.value!.number;
    guessing.value = true;

    try {
        await skips.idle();

        if (current.value?.number === round) {
            await send('palpite', { guess: text, round });
        }
    } finally {
        guessing.value = false;
    }
}

const limit = computed(() =>
    finished.value ? 30 : DURATIONS[Math.min(attempts.value, MAX_ATTEMPTS - 1)],
);

const stillPlaying = computed(
    () =>
        state.value?.players.filter(
            (player) => player.progress?.status === 'playing',
        ).length ?? 0,
);

/** Everyone sharing the best score; nobody when no one scored. */
const leaders = computed(() => {
    const players = state.value?.players ?? [];
    const score = Math.max(0, ...players.map((player) => player.score));
    const names = score
        ? players.filter((p) => p.score === score).map((p) => p.nickname)
        : [];

    return {
        score,
        count: names.length,
        names: new Intl.ListFormat('pt-BR').format(names),
    };
});

const summary = computed(() => {
    const room = state.value;

    if (!room) {
        return '';
    }

    return [
        room.visibility === 'public' ? 'Pública' : 'Particular',
        MODES[room.category].label,
        room.genre?.label,
        `${room.rounds} rodadas de ${room.seconds}s`,
    ]
        .filter(Boolean)
        .join(' · ');
});
</script>

<template>
    <Head :title="state?.name ?? 'Sala'" />

    <Celebration
        v-if="mine?.status === 'won' && !revealed"
        :key="current?.number"
        :big="mine.attempts === 0"
    />

    <main class="flex min-h-screen flex-col items-center p-6 text-ink">
        <div class="w-full max-w-md space-y-5 pb-12 lg:max-w-lg 2xl:max-w-xl">
            <BrandBar />

            <div
                v-if="found && !gone && state?.me && !state.removed"
                class="flex justify-end"
            >
                <button type="button" class="btn-secondary" @click="leave">
                    Sair da sala
                </button>
            </div>

            <div
                v-if="!found || gone || state?.removed"
                class="space-y-3 py-16 text-center"
            >
                <p>
                    {{
                        state?.removed
                            ? 'O dono removeu você desta sala.'
                            : 'Nenhuma sala com esse código.'
                    }}
                </p>
                <Link href="/salas" class="btn-quiet">Voltar às salas</Link>
            </div>

            <p
                v-else-if="!state"
                role="status"
                class="py-24 text-center text-sm text-muted"
            >
                Carregando…
            </p>

            <template v-else>
                <p v-if="notice" role="status" class="text-sm font-semibold">
                    {{ notice }}
                </p>
                <ErrorNotice v-if="refused && !draft">
                    {{ refused }}
                </ErrorNotice>

                <template v-if="!state.me">
                    <h1 class="text-2xl font-semibold break-words">
                        {{ state.name }}
                    </h1>
                    <p class="text-sm text-muted">
                        {{ summary }} · {{ state.players.length }} de 8
                        jogadores
                    </p>
                    <form
                        class="space-y-3"
                        @submit.prevent="join(nickname.trim())"
                    >
                        <label class="block space-y-1">
                            <span class="text-sm text-muted">Seu apelido</span>
                            <input
                                v-model="nickname"
                                required
                                minlength="2"
                                maxlength="20"
                                class="field w-full"
                            />
                        </label>
                        <button
                            type="submit"
                            :disabled="busy"
                            class="btn-primary w-full"
                        >
                            Entrar na sala
                        </button>
                    </form>
                    <p class="text-center text-sm">
                        <Link href="/salas" class="btn-quiet">
                            Voltar às salas
                        </Link>
                    </p>
                </template>

                <template v-else-if="state.status === 'waiting'">
                    <h1 class="text-2xl font-semibold break-words">
                        {{ state.name }}
                    </h1>
                    <form
                        v-if="draft"
                        class="space-y-5 border-y border-line py-4"
                        aria-label="Configurações da sala"
                        @submit.prevent="saveSettings"
                    >
                        <RoomSettingsFields v-model="draft" :genres="genres" />
                        <ErrorNotice v-if="refused">
                            {{ refused }}
                        </ErrorNotice>
                        <div class="flex gap-2">
                            <button
                                type="submit"
                                :disabled="busy"
                                class="btn-primary flex-1"
                            >
                                {{ busy ? 'Salvando…' : 'Salvar' }}
                            </button>
                            <button
                                type="button"
                                class="btn-quiet"
                                @click="closeSettings"
                            >
                                Cancelar
                            </button>
                        </div>
                    </form>
                    <p v-else class="flex flex-wrap items-center gap-x-2">
                        <span class="text-sm text-muted">{{ summary }}</span>
                        <ChipButton
                            v-if="state.me.host"
                            aria-label="Alterar as configurações da sala"
                            @click="editSettings"
                        >
                            Alterar
                        </ChipButton>
                    </p>
                    <NicknameLine
                        :nickname="state.me.nickname"
                        @change="join"
                    />

                    <div
                        class="space-y-2 rounded-xl bg-surface p-4 text-center shadow"
                    >
                        <p class="text-sm text-muted">Código da sala</p>
                        <p class="text-4xl font-bold tracking-widest">
                            {{ state.code }}
                        </p>
                        <button
                            type="button"
                            class="btn-secondary"
                            @click="copyLink"
                        >
                            {{ copied ? 'Link copiado' : 'Copiar link' }}
                        </button>
                    </div>

                    <h2 class="text-[15px] font-semibold">
                        Jogadores {{ state.players.length }}/8
                    </h2>
                    <Scoreboard
                        view="lobby"
                        :players="state.players"
                        :me-id="state.me.id"
                        :can-kick="state.me.host"
                        @kick="send('remover', { player: $event })"
                    />
                    <p
                        v-if="state.rounds < state.wanted_rounds"
                        class="text-sm text-muted"
                    >
                        Este tema só tem músicas para {{ state.rounds }}
                        {{ state.rounds === 1 ? 'rodada' : 'rodadas' }}.
                    </p>

                    <template v-if="state.me.host && !draft">
                        <button
                            type="button"
                            :disabled="
                                busy ||
                                state.players.filter((p) => p.online).length < 2
                            "
                            class="btn-primary w-full"
                            @click="send('iniciar')"
                        >
                            Iniciar partida
                        </button>
                        <p
                            v-if="state.players.length < 2"
                            class="text-sm text-muted"
                        >
                            Precisa de pelo menos 2 jogadores.
                        </p>
                    </template>
                    <p
                        v-else-if="!state.me.host"
                        role="status"
                        class="text-center text-sm text-muted"
                    >
                        Esperando o dono iniciar.
                    </p>
                </template>

                <template v-else-if="state.status === 'playing' && current">
                    <RoundClock
                        :key="`${state.round}-${revealed}`"
                        :label="
                            revealed
                                ? state.round < state.rounds
                                    ? 'Próxima rodada em'
                                    : 'Resultado em'
                                : `Rodada ${state.round} de ${state.rounds}`
                        "
                        :seconds="secondsLeft"
                        :from="remaining()"
                        :total="revealed ? 10 : state.seconds"
                        :calm="revealed"
                    />

                    <p v-if="!state.me.playing" role="status" class="text-sm">
                        Você joga a partir da próxima rodada.
                    </p>

                    <AudioPlayer
                        v-if="current.preview_url"
                        :key="current.number"
                        :url="current.preview_url"
                        :start="current.preview_start"
                        :limit="limit ?? 30"
                        :finished="finished"
                        :song="current.song"
                    />

                    <template v-if="mine && !revealed">
                        <AttemptTracker
                            :attempts="attempts"
                            :locked="giveUpLocked"
                            :status="mine.status"
                            :near="mine.near"
                            :guesses="guesses"
                            :perfect="
                                mine.status === 'won' && mine.attempts === 0
                            "
                            :celebrate="mine.status === 'won'"
                            last-label="Desistir da rodada"
                            @skip="skip"
                        />

                        <template v-if="mine.status === 'playing'">
                            <GuessInput
                                :key="current.number"
                                :busy="busy"
                                :previous="guesses"
                                :category="state.category"
                                :genre="state.genre ?? undefined"
                                @submit="guess"
                            />
                            <GuessList
                                :hints="mine.hints"
                                :category="state.category"
                                :near="mine.near"
                                :guesses="guesses"
                                loading
                            />
                        </template>

                        <div v-else class="text-center" aria-live="polite">
                            <template v-if="mine.status === 'won'">
                                <p class="text-4xl font-extrabold text-good">
                                    Acertou!
                                </p>
                                <p class="font-semibold">
                                    +{{ mine.points.toLocaleString('pt-BR') }}
                                    pontos
                                </p>
                            </template>
                            <p v-else class="text-lg font-semibold text-bad">
                                Não foi dessa vez
                            </p>
                            <p class="text-sm text-muted">
                                A resposta aparece quando a rodada acabar.
                                <template v-if="stillPlaying">
                                    {{
                                        stillPlaying === 1
                                            ? 'Falta 1 jogador.'
                                            : `Faltam ${stillPlaying} jogadores.`
                                    }}
                                </template>
                            </p>
                        </div>
                    </template>

                    <h2 class="text-[15px] font-semibold">
                        {{
                            revealed
                                ? `Placar após a rodada ${state.round}`
                                : 'Placar'
                        }}
                    </h2>
                    <Scoreboard
                        :view="revealed ? 'reveal' : 'round'"
                        :players="roundPlayers"
                        :me-id="state.me.id"
                    />
                </template>

                <template v-else-if="state.status === 'finished'">
                    <h1 class="text-2xl font-semibold">Fim da partida</h1>
                    <div class="rounded-xl bg-surface p-4 text-center shadow">
                        <template v-if="leaders.count">
                            <p class="text-sm text-muted">
                                {{ leaders.count > 1 ? 'Empate' : 'Vencedor' }}
                            </p>
                            <p
                                class="font-bold break-words"
                                :class="
                                    leaders.count > 2 ? 'text-base' : 'text-3xl'
                                "
                            >
                                {{ leaders.names }}
                            </p>
                            <p class="text-sm text-muted">
                                {{ leaders.score.toLocaleString('pt-BR') }}
                                pontos{{ leaders.count > 1 ? ' cada' : '' }}
                            </p>
                        </template>
                        <p v-else class="text-3xl font-bold">Ninguém pontuou</p>
                    </div>
                    <Scoreboard
                        view="final"
                        :players="state.players"
                        :me-id="state.me.id"
                    />
                    <button
                        v-if="state.me.host"
                        type="button"
                        :disabled="busy"
                        class="btn-primary w-full"
                        @click="send('revanche')"
                    >
                        Jogar de novo
                    </button>
                    <p
                        v-else
                        role="status"
                        class="text-center text-sm text-muted"
                    >
                        Esperando o dono começar outra partida.
                    </p>
                </template>

                <ErrorNotice
                    v-if="offline"
                    :busy="retrying"
                    retryable
                    @retry="reload"
                >
                    Não foi possível falar com o servidor.
                </ErrorNotice>
            </template>
        </div>
    </main>
</template>
