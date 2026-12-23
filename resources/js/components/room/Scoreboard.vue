<script setup lang="ts">
import { computed, onBeforeUnmount, ref } from 'vue';
import type { RoomPlayer } from '@/types/game';

const props = defineProps<{
    players: RoomPlayer[];
    meId?: number;
    /** Lobby keeps the order of arrival; the others rank by score. */
    view: 'lobby' | 'round' | 'reveal' | 'final';
    canKick?: boolean;
}>();

const emit = defineEmits<{ kick: [id: number] }>();

/** The player one tap away from being removed. */
const armed = ref<number | null>(null);
let timer: ReturnType<typeof setTimeout> | undefined;

function disarm() {
    clearTimeout(timer);
    armed.value = null;
}

function tap(id: number, event: MouseEvent) {
    // The second click of a double click is not a confirmation.
    if (event.detail > 1) {
        return;
    }

    if (armed.value === id) {
        disarm();
        emit('kick', id);

        return;
    }

    disarm();
    // Safari does not focus a clicked button, and leaving it is what disarms.
    (event.currentTarget as HTMLElement).focus();
    armed.value = id;
    timer = setTimeout(disarm, 3000);
}

onBeforeUnmount(disarm);

const rows = computed(() =>
    props.view === 'lobby'
        ? props.players
        : [...props.players].sort((a, b) => b.score - a.score),
);

/** Once a round is scored, equal scores share a place. */
function place(player: RoomPlayer, index: number): number {
    return props.view === 'reveal' || props.view === 'final'
        ? rows.value.findIndex((other) => other.score === player.score) + 1
        : index + 1;
}

function status(player: RoomPlayer): { text: string; tone: string } {
    if (!player.online) {
        return { text: 'desconectado', tone: 'text-warn' };
    }

    if (props.view === 'lobby') {
        return { text: player.host ? 'dono' : '', tone: 'text-muted' };
    }

    if (props.view === 'final') {
        return { text: '', tone: '' };
    }

    if (!player.progress) {
        return { text: 'entra na próxima', tone: 'text-muted' };
    }

    if (props.view === 'reveal') {
        return {
            text: `+${(player.gained ?? 0).toLocaleString('pt-BR')}`,
            tone: player.gained ? 'text-good' : 'text-muted',
        };
    }

    if (player.progress.status === 'won') {
        return { text: 'acertou', tone: 'text-good' };
    }

    if (player.progress.status === 'lost') {
        return { text: 'esgotou', tone: 'text-bad' };
    }

    // The attempt being played, as the tracker above the answer field marks it.
    return {
        text: `tentativa ${player.progress.attempts + 1}`,
        tone: 'text-muted',
    };
}
</script>

<template>
    <ol class="divide-y divide-line rounded-xl bg-surface px-4 py-1">
        <li
            v-for="(player, index) in rows"
            :key="player.id"
            class="flex min-h-11 items-center gap-2.5 text-sm"
        >
            <span class="w-4 text-muted tabular-nums">{{
                place(player, index)
            }}</span>
            <span
                class="min-w-0 flex-1 truncate"
                :class="player.id === meId && 'font-bold'"
            >
                {{ player.nickname }}{{ player.id === meId ? ' (você)' : '' }}
            </span>
            <span class="text-xs" :class="status(player).tone">
                {{ status(player).text }}
            </span>
            <span
                v-if="view !== 'lobby'"
                class="min-w-12 text-right font-semibold tabular-nums"
            >
                {{ player.score.toLocaleString('pt-BR') }}
            </span>
            <button
                v-else-if="canKick && player.id !== meId"
                type="button"
                class="press flex h-11 min-w-11 shrink-0 cursor-pointer items-center justify-center rounded-full text-xs font-semibold focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                :class="
                    armed === player.id
                        ? 'bg-bad px-3.5 text-page'
                        : '-mr-2.5 text-muted hover:bg-raised hover:text-ink'
                "
                :aria-label="
                    armed === player.id
                        ? `Confirmar remoção de ${player.nickname}`
                        : `Remover ${player.nickname}`
                "
                @click="tap(player.id, $event)"
                @blur="disarm"
                @keydown.esc="disarm"
            >
                <template v-if="armed === player.id">Remover?</template>
                <svg
                    v-else
                    viewBox="0 0 16 16"
                    class="size-4"
                    aria-hidden="true"
                >
                    <path
                        d="M3.5 3.5l9 9M12.5 3.5l-9 9"
                        stroke="currentColor"
                        stroke-width="1.75"
                        stroke-linecap="round"
                    />
                </svg>
            </button>
        </li>
    </ol>
</template>
