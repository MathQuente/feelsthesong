<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';
import ErrorNotice from '@/components/ErrorNotice.vue';
import RoomSettingsFields from '@/components/room/RoomSettingsFields.vue';
import { errorMessage, request } from '@/lib/http';
import { savedNickname, saveNickname } from '@/lib/nickname';
import type { Category, RoomSettings } from '@/types/game';

const props = defineProps<{
    category: Category;
    genres: { key: string; label: string }[];
}>();

const nickname = ref(savedNickname());
const settings = ref<RoomSettings>({
    visibility: 'public',
    category: props.category,
    genre: '',
    rounds: 5,
    seconds: 60,
});
const error = ref('');
const busy = ref(false);

async function create() {
    busy.value = true;
    error.value = '';

    try {
        const { code } = await request<{ code: string }>('/salas', {
            ...settings.value,
            nickname: nickname.value.trim(),
        });

        saveNickname(nickname.value.trim());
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
                v-model="nickname"
                required
                minlength="2"
                maxlength="20"
                class="field w-full"
            />
        </label>

        <RoomSettingsFields v-model="settings" :genres="genres" />

        <ErrorNotice v-if="error">{{ error }}</ErrorNotice>

        <button type="submit" :disabled="busy" class="btn-primary w-full">
            Criar sala
        </button>
    </form>
</template>
