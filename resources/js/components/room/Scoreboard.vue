<script setup lang="ts">
import { computed } from 'vue';
import type { RoomPlayer } from '@/types/game';

const props = defineProps<{
    players: RoomPlayer[];
    meId?: number;
    /** Lobby keeps the order of arrival; the others rank by score. */
    view: 'lobby' | 'round' | 'reveal' | 'final';
    canKick?: boolean;
}>();

defineEmits<{ kick: [id: number] }>();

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

    const used = player.progress.attempts;

    return {
        text: `${used} ${used === 1 ? 'tentativa' : 'tentativas'}`,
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
                class="btn-quiet"
                :aria-label="`Remover ${player.nickname}`"
                @click="$emit('kick', player.id)"
            >
                Remover
            </button>
        </li>
    </ol>
</template>
