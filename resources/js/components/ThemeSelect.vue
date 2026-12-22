<script setup lang="ts">
import { onMounted, ref } from 'vue';

const seasonal: Record<string, string> = {
    natal: 'Natal',
    anonovo: 'Ano Novo',
    carnaval: 'Carnaval',
};

const themes = ref([
    { value: 'system', label: 'Sistema' },
    { value: 'light', label: 'Claro' },
    { value: 'dark', label: 'Escuro' },
]);

const theme = ref('system');

// The server already painted the page; the select only reports what it chose.
onMounted(() => {
    const { season = '', theme: painted = 'system' } =
        document.documentElement.dataset;

    if (season in seasonal) {
        themes.value.push({ value: season, label: seasonal[season] });
    }

    theme.value = painted;
});

function choose() {
    document.documentElement.dataset.theme = theme.value;
    const secure = location.protocol === 'https:' ? '; secure' : '';
    document.cookie = `theme=${theme.value}; path=/; max-age=31536000; samesite=lax${secure}`;
}
</script>

<template>
    <label class="relative flex">
        <span class="sr-only">Aparência</span>
        <svg
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            stroke-width="2"
            aria-hidden="true"
            class="pointer-events-none absolute top-1/2 left-3 size-4.5 -translate-y-1/2 max-[332px]:hidden"
        >
            <circle cx="12" cy="12" r="9" />
            <path d="M12 3a9 9 0 0 1 0 18z" fill="currentColor" />
        </svg>
        <select
            v-model="theme"
            class="field cursor-pointer border-secondary-edge pl-9 text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand max-[332px]:pl-2"
            @change="choose"
        >
            <option
                v-for="item in themes"
                :key="item.value"
                :value="item.value"
            >
                {{ item.label }}
            </option>
        </select>
    </label>
</template>
