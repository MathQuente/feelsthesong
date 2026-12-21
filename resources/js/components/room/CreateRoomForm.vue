<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { reactive, ref } from 'vue';
import { errorMessage, request } from '@/lib/http';
import { MODES } from '@/lib/modes';
import { savedNickname, saveNickname } from '@/lib/nickname';
import type { Category } from '@/types/game';

const props = defineProps<{
    category: Category;
    genres: { key: string; label: string }[];
}>();

const form = reactive({
    nickname: savedNickname(),
    visibility: 'public',
    category: props.category,
    genre: '',
    rounds: 5,
    seconds: 60,
});
const error = ref('');
const busy = ref(false);

const choices = [
    {
        field: 'visibility',
        label: 'Quem pode entrar',
        options: [
            { value: 'public', label: 'Pública' },
            { value: 'private', label: 'Particular' },
        ],
    },
    {
        field: 'category',
        label: 'Tema',
        options: Object.entries(MODES).map(([value, mode]) => ({
            value,
            label: mode.label,
        })),
    },
    {
        field: 'rounds',
        label: 'Rodadas',
        options: [5, 10, 15].map((value) => ({ value, label: `${value}` })),
    },
    {
        field: 'seconds',
        label: 'Tempo por rodada',
        options: [45, 60, 90].map((value) => ({ value, label: `${value}s` })),
    },
] as const;

async function create() {
    busy.value = true;
    error.value = '';

    try {
        const { code } = await request<{ code: string }>('/salas', {
            ...form,
            nickname: form.nickname.trim(),
            genre: form.category === 'geral' ? form.genre || null : null,
        });

        saveNickname(form.nickname.trim());
        router.visit(`/salas/${code}`);
    } catch (failure) {
        error.value = errorMessage(failure);
        busy.value = false;
    }
}
</script>

<template>
    <form class="space-y-5" @submit.prevent="create">
        <label class="block space-y-1">
            <span class="text-sm text-muted">Seu apelido</span>
            <input
                v-model="form.nickname"
                required
                minlength="2"
                maxlength="20"
                class="min-h-11 w-full rounded-md border border-line bg-surface px-3"
            />
        </label>

        <template v-for="choice in choices" :key="choice.field">
            <fieldset class="space-y-1">
                <legend class="text-sm text-muted">{{ choice.label }}</legend>
                <div class="flex w-fit flex-wrap rounded-full bg-surface p-1">
                    <label
                        v-for="option in choice.options"
                        :key="option.value"
                        class="flex min-h-11 min-w-11 cursor-pointer items-center justify-center rounded-full px-3.5 text-sm has-focus-visible:outline-2 has-focus-visible:outline-ink"
                        :class="
                            form[choice.field] === option.value
                                ? 'bg-ink font-semibold text-page'
                                : 'text-muted'
                        "
                    >
                        <input
                            v-model="form[choice.field]"
                            type="radio"
                            class="sr-only"
                            :name="choice.field"
                            :value="option.value"
                        />
                        {{ option.label }}
                    </label>
                </div>
            </fieldset>

            <label
                v-if="choice.field === 'category' && form.category === 'geral'"
                class="block space-y-1"
            >
                <span class="text-sm text-muted">Gênero</span>
                <select
                    v-model="form.genre"
                    class="block min-h-11 rounded-lg border border-line bg-surface px-3 scheme-light-dark"
                >
                    <option value="">Todos</option>
                    <option
                        v-for="genre in genres"
                        :key="genre.key"
                        :value="genre.key"
                    >
                        {{ genre.label }}
                    </option>
                </select>
            </label>
        </template>

        <p v-if="error" role="alert" class="text-sm text-bad">{{ error }}</p>

        <button
            type="submit"
            :disabled="busy"
            class="w-full cursor-pointer rounded-md bg-ink py-3 font-semibold text-page disabled:opacity-40"
        >
            Criar sala
        </button>
    </form>
</template>
