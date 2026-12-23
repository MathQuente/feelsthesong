<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed, nextTick, reactive, ref, watch } from 'vue';
import BrandBar from '@/components/BrandBar.vue';
import ErrorNotice from '@/components/ErrorNotice.vue';
import { errorMessage, request } from '@/lib/http';
import { MODES } from '@/lib/modes';
import type { Category } from '@/types/game';

const WORDS: Record<
    Category,
    { title: string; detail: string; missing: string }
> = {
    geral: { title: 'Música', detail: 'Artista', missing: 'da música' },
    animes: { title: 'Anime', detail: 'Qual música', missing: 'do anime' },
    games: { title: 'Jogo', detail: 'Qual música', missing: 'do jogo' },
};

const NOTE_LIMIT = 300;

const blank = () => ({ title: '', detail: '', note: '', ref_extra: '' });
const form = reactive({ category: 'geral' as Category, ...blank() });
const words = computed(() => WORDS[form.category]);
const missing = ref('');
const error = ref('');
const busy = ref(false);
const sent = ref(false);
const titleField = ref<HTMLInputElement>();
const thanks = ref<HTMLElement>();

watch(
    () => form.category,
    () => {
        // What was typed as an artist is not the name of a track.
        form.detail = '';
        missing.value = '';
    },
);

async function send() {
    if (busy.value) {
        return;
    }

    error.value = '';
    missing.value = form.title.trim()
        ? ''
        : `Escreva o nome ${words.value.missing}.`;

    if (missing.value) {
        titleField.value?.focus();

        return;
    }

    busy.value = true;

    try {
        await request('/pedidos', { ...form });
        sent.value = true;
        await nextTick();
        thanks.value?.focus();
    } catch (failure) {
        error.value = errorMessage(failure);
    } finally {
        busy.value = false;
    }
}

function again() {
    Object.assign(form, blank());
    sent.value = false;
}
</script>

<template>
    <Head title="Pedir uma música" />

    <main class="flex min-h-screen flex-col p-6 text-ink">
        <BrandBar />

        <div
            class="mx-auto w-full max-w-md pt-6 pb-12 lg:max-w-lg 2xl:max-w-xl"
        >
            <div v-if="sent" class="space-y-4 py-10 text-center">
                <h1
                    ref="thanks"
                    tabindex="-1"
                    class="text-2xl font-semibold outline-none"
                >
                    Pedido enviado
                </h1>
                <p class="text-muted">
                    Obrigado! Os pedidos são avaliados antes de entrar no jogo.
                </p>
                <button type="button" class="btn-secondary" @click="again">
                    Pedir outra
                </button>
                <div>
                    <Link href="/" class="btn-quiet text-muted underline">
                        Voltar ao início
                    </Link>
                </div>
            </div>

            <template v-else>
                <h1 class="text-2xl font-semibold">Peça uma música</h1>
                <p class="mt-2 text-muted">
                    Faltou alguma no jogo? Diga qual é. Não precisa se
                    identificar.
                </p>

                <form class="mt-5 space-y-5" novalidate @submit.prevent="send">
                    <fieldset class="space-y-1">
                        <legend class="text-sm text-muted">
                            Onde ela entra
                        </legend>
                        <div
                            class="flex w-fit flex-wrap rounded-full bg-surface p-1"
                        >
                            <label
                                v-for="(mode, value) in MODES"
                                :key="value"
                                class="flex min-h-11 min-w-11 cursor-pointer items-center justify-center rounded-full px-3.5 text-sm has-focus-visible:outline-2 has-focus-visible:outline-ink"
                                :class="
                                    form.category === value
                                        ? 'bg-primary font-semibold text-on-primary'
                                        : 'text-muted'
                                "
                            >
                                <input
                                    v-model="form.category"
                                    type="radio"
                                    class="sr-only"
                                    name="category"
                                    :value="value"
                                />
                                {{ mode.label }}
                            </label>
                        </div>
                    </fieldset>

                    <div class="space-y-1">
                        <label class="block space-y-1">
                            <span class="text-sm text-muted">{{
                                words.title
                            }}</span>
                            <input
                                ref="titleField"
                                v-model="form.title"
                                maxlength="120"
                                required
                                class="field w-full"
                                :class="missing && 'border-bad'"
                                :aria-invalid="missing ? true : undefined"
                                :aria-describedby="
                                    missing ? 'title-missing' : undefined
                                "
                                @input="missing = ''"
                            />
                        </label>
                        <ErrorNotice v-if="missing" id="title-missing">
                            {{ missing }}
                        </ErrorNotice>
                    </div>

                    <label class="block space-y-1">
                        <span class="text-sm text-muted"
                            >{{ words.detail }} (opcional)</span
                        >
                        <input
                            v-model="form.detail"
                            maxlength="120"
                            class="field w-full"
                        />
                    </label>

                    <label class="block space-y-1">
                        <span class="text-sm text-muted"
                            >Observação (opcional)</span
                        >
                        <textarea
                            v-model="form.note"
                            :maxlength="NOTE_LIMIT"
                            rows="3"
                            class="field w-full py-2"
                        />
                        <span
                            class="block text-right text-xs text-muted tabular-nums"
                            aria-hidden="true"
                        >
                            {{ form.note.length }}/{{ NOTE_LIMIT }}
                        </span>
                    </label>

                    <!-- For robots only: a person never sees it, so whatever fills it is not one. -->
                    <input
                        v-model="form.ref_extra"
                        name="ref_extra"
                        class="sr-only"
                        tabindex="-1"
                        autocomplete="off"
                        aria-hidden="true"
                    />

                    <ErrorNotice v-if="error">{{ error }}</ErrorNotice>

                    <button
                        type="submit"
                        :disabled="busy"
                        class="btn-primary w-full"
                    >
                        {{ busy ? 'Enviando…' : 'Enviar pedido' }}
                    </button>
                </form>
            </template>
        </div>
    </main>
</template>
