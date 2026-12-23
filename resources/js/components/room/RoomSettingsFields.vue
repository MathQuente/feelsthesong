<script setup lang="ts">
import { MODES } from '@/lib/modes';
import type { RoomSettings } from '@/types/game';

defineProps<{ genres: { key: string; label: string }[] }>();

const settings = defineModel<RoomSettings>({ required: true });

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
</script>

<template>
    <template v-for="choice in choices" :key="choice.field">
        <fieldset class="space-y-1">
            <legend class="text-sm text-muted">{{ choice.label }}</legend>
            <div class="flex w-fit flex-wrap rounded-full bg-surface p-1">
                <label
                    v-for="option in choice.options"
                    :key="option.value"
                    class="flex min-h-11 min-w-11 cursor-pointer items-center justify-center rounded-full px-3.5 text-sm has-focus-visible:outline-2 has-focus-visible:outline-ink"
                    :class="
                        settings[choice.field] === option.value
                            ? 'bg-primary font-semibold text-on-primary'
                            : 'text-muted'
                    "
                >
                    <input
                        v-model="settings[choice.field]"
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
            v-if="choice.field === 'category' && settings.category === 'geral'"
            class="block space-y-1"
        >
            <span class="text-sm text-muted">Gênero</span>
            <select v-model="settings.genre" class="block field">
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
</template>
