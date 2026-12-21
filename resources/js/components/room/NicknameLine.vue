<script setup lang="ts">
import { ref } from 'vue';

const props = defineProps<{ nickname: string }>();
const emit = defineEmits<{ change: [nickname: string] }>();

const editing = ref(false);
const value = ref('');

function edit() {
    value.value = props.nickname;
    editing.value = true;
}

function save() {
    emit('change', value.value.trim());
    editing.value = false;
}
</script>

<template>
    <form v-if="editing" class="flex gap-2" @submit.prevent="save">
        <input
            v-model="value"
            required
            minlength="2"
            maxlength="20"
            aria-label="Seu apelido"
            class="min-h-11 min-w-0 flex-1 rounded-md border border-line bg-surface px-3 text-sm"
        />
        <button
            type="submit"
            class="cursor-pointer rounded-md bg-ink px-4 text-sm text-page"
        >
            Salvar
        </button>
    </form>
    <p v-else class="flex items-center gap-2 text-sm text-muted">
        <span class="min-w-0 truncate">
            Jogando como <strong class="text-ink">{{ nickname }}</strong>
        </span>
        <button
            type="button"
            class="group flex min-h-11 shrink-0 cursor-pointer items-center focus-visible:outline-none"
            @click="edit"
        >
            <span
                class="rounded-md border border-line px-2.5 py-0.5 text-xs text-ink transition-colors group-hover:border-control group-hover:bg-raised group-focus-visible:outline-2 group-focus-visible:outline-offset-2 group-focus-visible:outline-brand"
            >
                Alterar
            </span>
        </button>
    </p>
</template>
