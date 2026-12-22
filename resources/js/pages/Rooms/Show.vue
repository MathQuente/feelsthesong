<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, onMounted, ref, watch } from 'vue';
import BrandBar from '@/components/BrandBar.vue';
import AttemptTracker from '@/components/game/AttemptTracker.vue';
import AudioPlayer from '@/components/game/AudioPlayer.vue';
import Celebration from '@/components/game/Celebration.vue';
import GuessInput from '@/components/game/GuessInput.vue';
import GuessList from '@/components/game/GuessList.vue';
import NicknameLine from '@/components/room/NicknameLine.vue';
import RoundClock from '@/components/room/RoundClock.vue';
import Scoreboard from '@/components/room/Scoreboard.vue';
import { DURATIONS, MAX_ATTEMPTS } from '@/composables/useGameState';
import { useRoom } from '@/composables/useRoom';
import { MODES } from '@/lib/modes';
import { savedNickname, saveNickname } from '@/lib/nickname';

const props = defineProps<{ code: string; found: boolean }>();

const { state, gone, offline, refused, busy, secondsLeft, send, reload } =
    useRoom(props.code);

const nickname = ref('');
const copied = ref(false);
const notice = ref('');

onMounted(() => (nickname.value = savedNickname()));

async function join(name: string) {
    if (await send('entrar', { nickname: name })) {
        saveNickname(name);
    }
}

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
                    ? 'Agora você comanda a sala.'
                    : `Agora quem comanda a sala é ${host.nickname}.`;
        }
    },
);

const current = computed(() => state.value?.current ?? null);
const mine = computed(() => current.value?.me ?? null);
const revealed = computed(() => current.value?.phase === 'reveal');
const finished = computed(
    () => revealed.value || (!!mine.value && mine.value.status !== 'playing'),
);

const limit = computed(() =>
    finished.value
        ? 30
        : DURATIONS[Math.min(mine.value?.attempts ?? 0, MAX_ATTEMPTS - 1)],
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

    <main class="flex min-h-screen flex-col items-center bg-page p-6 text-ink">
        <div class="w-full max-w-md space-y-5 pb-12 lg:max-w-lg 2xl:max-w-xl">
            <div class="flex items-center justify-between gap-2">
                <BrandBar />
                <button
                    v-if="found && !gone && state?.me && !state.removed"
                    type="button"
                    class="btn-secondary shrink-0"
                    @click="leave"
                >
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
                <p v-if="refused" role="alert" class="text-sm text-bad">
                    {{ refused }}
                </p>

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
                                class="min-h-11 w-full rounded-md border border-line bg-surface px-3"
                            />
                        </label>
                        <button
                            type="submit"
                            :disabled="busy"
                            class="w-full cursor-pointer rounded-md bg-ink py-3 font-semibold text-page disabled:opacity-40"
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
                    <p class="text-sm text-muted">{{ summary }}</p>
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
                            class="min-h-11 cursor-pointer rounded-md border border-line px-4 text-sm"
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

                    <template v-if="state.me.host">
                        <button
                            type="button"
                            :disabled="
                                busy ||
                                state.players.filter((p) => p.online).length < 2
                            "
                            class="w-full cursor-pointer rounded-md bg-ink py-3 font-semibold text-page disabled:cursor-not-allowed disabled:opacity-40"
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
                        v-else
                        role="status"
                        class="text-center text-sm text-muted"
                    >
                        Esperando o dono iniciar.
                    </p>
                </template>

                <template v-else-if="state.status === 'playing' && current">
                    <RoundClock
                        :label="
                            revealed
                                ? state.round < state.rounds
                                    ? 'Próxima rodada em'
                                    : 'Resultado em'
                                : `Rodada ${state.round} de ${state.rounds}`
                        "
                        :seconds="secondsLeft"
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
                            :attempts="mine.attempts"
                            :status="mine.status"
                            :near="mine.near"
                            :guesses="mine.guesses"
                            :perfect="
                                mine.status === 'won' && mine.attempts === 0
                            "
                            :celebrate="mine.status === 'won'"
                            last-label="Desistir da rodada"
                            @skip="
                                send('palpite', {
                                    guess: null,
                                    round: current.number,
                                })
                            "
                        />

                        <template v-if="mine.status === 'playing'">
                            <GuessInput
                                :key="current.number"
                                :busy="busy"
                                :category="state.category"
                                :genre="state.genre ?? undefined"
                                @submit="
                                    send('palpite', {
                                        guess: $event,
                                        round: current.number,
                                    })
                                "
                            />
                            <GuessList
                                :hints="mine.hints"
                                :category="state.category"
                                :near="mine.near"
                                :guesses="mine.guesses"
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
                        :players="state.players"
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
                        class="w-full cursor-pointer rounded-md bg-ink py-3 font-semibold text-page disabled:opacity-40"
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

                <p
                    v-if="offline"
                    role="alert"
                    class="text-center text-xs text-muted"
                >
                    Não foi possível falar com o servidor.
                    <button
                        type="button"
                        class="ml-2 btn-secondary text-ink"
                        @click="reload"
                    >
                        Tentar de novo
                    </button>
                </p>
            </template>
        </div>
    </main>
</template>
