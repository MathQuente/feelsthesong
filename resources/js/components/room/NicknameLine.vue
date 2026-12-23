<script setup lang="ts">
import { ref } from 'vue';
import ChipButton from '@/components/ChipButton.vue';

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
            class="field min-w-0 flex-1"
        />
        <button type="submit" class="btn-primary min-h-11 text-sm font-normal">
            Salvar
        </button>
    </form>
    <p v-else class="flex items-center gap-2 text-sm text-muted">
        <span class="min-w-0 truncate">
            Jogando como <strong class="text-ink">{{ nickname }}</strong>
        </span>
        <ChipButton @click="edit">Alterar</ChipButton>
    </p>
</template>
