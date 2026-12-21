<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { onBeforeUnmount, onMounted, ref } from 'vue';
import BrandBar from '@/components/BrandBar.vue';
import PlaySwitch from '@/components/game/PlaySwitch.vue';
import CreateRoomForm from '@/components/room/CreateRoomForm.vue';
import NicknameLine from '@/components/room/NicknameLine.vue';
import { errorMessage, request } from '@/lib/http';
import { MODES } from '@/lib/modes';
import { savedNickname, saveNickname } from '@/lib/nickname';
import type { Category } from '@/types/game';

const props = defineProps<{
    rooms: {
        code: string;
        name: string;
        category: Category;
        genre: string | null;
        rounds: number;
        seconds: number;
        round: number | null;
        players: number;
    }[];
    more: boolean;
    category: Category;
    genres: { key: string; label: string }[];
}>();

const creating = ref(false);
const code = ref('');
const nickname = ref('');
/** The room waiting for a nickname before the player can walk in. */
const asking = ref<{ code: string; name: string } | null>(null);
const typed = ref('');
const error = ref('');
const page = ref(
    Number(new URL(usePage().url, 'http://local').searchParams.get('pagina')) ||
        1,
);
const loading = ref(false);

let timer: ReturnType<typeof setInterval> | undefined;

onMounted(() => {
    nickname.value = savedNickname();
    // Rooms fill and close while the list is on screen.
    timer = setInterval(
        () => router.reload({ only: ['rooms', 'more'] }),
        10000,
    );
});

onBeforeUnmount(() => clearInterval(timer));

async function enter(room: { code: string; name: string }, name: string) {
    error.value = '';

    if (!name) {
        asking.value = room;

        return;
    }

    try {
        await request(`/salas/${room.code}/entrar`, { nickname: name });
        saveNickname(name);
        router.visit(`/salas/${room.code}`);
    } catch (failure) {
        error.value = errorMessage(failure);
        asking.value = room;
        typed.value = name;
    }
}

function openByCode() {
    const wanted = code.value.trim().toUpperCase();

    if (/^[A-Z0-9]{6}$/.test(wanted)) {
        router.visit(`/salas/${wanted}`);
    } else {
        error.value = 'O código tem 6 letras ou números.';
    }
}

function showMore() {
    page.value++;
    router.reload({
        only: ['rooms', 'more'],
        data: { pagina: page.value },
        onStart: () => (loading.value = true),
        onFinish: () => (loading.value = false),
    });
}

function rename(next: string) {
    nickname.value = next;
    saveNickname(next);
}
</script>

<template>
    <Head title="Salas" />

    <main class="flex min-h-screen flex-col items-center bg-page p-6 text-ink">
        <div class="w-full max-w-md space-y-6 pb-12 lg:max-w-lg 2xl:max-w-xl">
            <BrandBar />

            <template v-if="creating">
                <button
                    type="button"
                    class="-ml-4 btn-quiet self-start"
                    @click="creating = false"
                >
                    Voltar
                </button>
                <h1 class="text-2xl font-semibold">Criar sala</h1>
                <CreateRoomForm :category="props.category" :genres="genres" />
            </template>

            <template v-else>
                <h1 class="text-2xl font-semibold">Salas</h1>

                <PlaySwitch :category="props.category" rooms />

                <NicknameLine
                    v-if="nickname"
                    :nickname="nickname"
                    @change="rename"
                />

                <form
                    v-if="asking"
                    class="space-y-3 rounded-xl bg-surface p-4 shadow"
                    @submit.prevent="enter(asking, typed.trim())"
                >
                    <h2 class="font-semibold break-words">
                        Entrar na {{ asking.name }}
                    </h2>
                    <label class="block space-y-1">
                        <span class="text-sm text-muted">Seu apelido</span>
                        <input
                            v-model="typed"
                            required
                            minlength="2"
                            maxlength="20"
                            placeholder="Como os outros vão te ver"
                            class="min-h-11 w-full rounded-md border border-line bg-surface px-3 text-sm"
                        />
                    </label>
                    <p v-if="error" role="alert" class="text-sm text-bad">
                        {{ error }}
                    </p>
                    <button
                        type="submit"
                        class="w-full cursor-pointer rounded-md bg-ink py-3 font-semibold text-page"
                    >
                        Entrar na sala
                    </button>
                    <button
                        type="button"
                        class="btn-quiet w-full"
                        @click="
                            asking = null;
                            error = '';
                        "
                    >
                        Cancelar
                    </button>
                </form>

                <button
                    type="button"
                    class="w-full cursor-pointer rounded-md bg-ink py-3 font-semibold text-page"
                    @click="creating = true"
                >
                    Criar sala
                </button>

                <form class="flex items-end gap-2" @submit.prevent="openByCode">
                    <label class="block min-w-0 flex-1 space-y-1">
                        <span class="text-sm text-muted">Tem um código?</span>
                        <input
                            v-model="code"
                            maxlength="6"
                            placeholder="Ex.: K7P2QX"
                            autocomplete="off"
                            class="min-h-11 w-full rounded-md border border-line bg-surface px-3 text-sm uppercase placeholder:normal-case"
                        />
                    </label>
                    <button
                        type="submit"
                        class="min-h-11 cursor-pointer rounded-md border border-line bg-surface px-4 text-sm"
                    >
                        Entrar
                    </button>
                </form>
                <p
                    v-if="error && !asking"
                    role="alert"
                    class="text-sm text-bad"
                >
                    {{ error }}
                </p>

                <section class="space-y-2">
                    <h2 class="text-[15px] font-semibold">Salas públicas</h2>
                    <p v-if="!rooms.length" class="text-sm text-muted">
                        Nenhuma sala aberta agora. Crie a primeira.
                    </p>
                    <ul v-else class="space-y-2">
                        <li
                            v-for="room in rooms"
                            :key="room.code"
                            class="flex items-center gap-3 rounded-xl bg-surface px-4 py-3 shadow"
                        >
                            <div class="min-w-0 flex-1">
                                <p class="truncate font-semibold">
                                    {{ room.name }}
                                </p>
                                <p class="text-xs text-muted">
                                    {{ MODES[room.category].label
                                    }}{{
                                        room.genre ? ` · ${room.genre}` : ''
                                    }}
                                    · {{ room.rounds }} rodadas de
                                    {{ room.seconds }}s ·
                                    {{
                                        room.round
                                            ? `rodada ${room.round}`
                                            : 'esperando'
                                    }}
                                </p>
                            </div>
                            <span class="text-sm text-muted tabular-nums">
                                {{ room.players }}/8
                            </span>
                            <button
                                type="button"
                                class="min-h-11 cursor-pointer rounded-md border border-line px-4 text-sm"
                                :aria-label="`Entrar na ${room.name}`"
                                @click="enter(room, nickname)"
                            >
                                Entrar
                            </button>
                        </li>
                    </ul>
                    <button
                        v-if="more"
                        type="button"
                        :disabled="loading"
                        class="btn-secondary w-full"
                        @click="showMore"
                    >
                        Ver mais
                    </button>
                </section>

                <p class="text-center text-sm">
                    <Link :href="MODES[props.category].path" class="btn-quiet">
                        Voltar ao jogo
                    </Link>
                </p>
            </template>
        </div>
    </main>
</template>
