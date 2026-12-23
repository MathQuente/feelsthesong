<script setup lang="ts">
import { computed } from 'vue';

const props = defineProps<{ axes: { name: string; rate: number }[] }>();

const CENTER_X = 170;
const CENTER_Y = 140;
const RADIUS = 76;

const angle = (index: number) =>
    -Math.PI / 2 + (index * 2 * Math.PI) / props.axes.length;

const point = (index: number, radius: number) => ({
    x: CENTER_X + Math.cos(angle(index)) * radius,
    y: CENTER_Y + Math.sin(angle(index)) * radius,
});

const polygon = (radius: (index: number) => number) =>
    props.axes
        .map((_, i) => point(i, radius(i)))
        .map(({ x, y }) => `${x},${y}`)
        .join(' ');

const dots = computed(() =>
    props.axes.map((axis, i) => point(i, (RADIUS * axis.rate) / 100)),
);

// SVG text does not wrap, so long genre names are split by hand.
function lines(name: string) {
    const [first, ...rest] = name.split(' ');

    return rest.reduce(
        (all, word) => {
            const last = all[all.length - 1];

            if (`${last} ${word}`.length <= 12) {
                all[all.length - 1] = `${last} ${word}`;
            } else {
                all.push(word);
            }

            return all;
        },
        [first],
    );
}

const labels = computed(() =>
    props.axes.map((axis, i) => {
        const { x, y } = point(i, RADIUS + 14);
        const words = lines(axis.name);
        const above = Math.sin(angle(i)) < -0.3;

        return {
            name: axis.name,
            rate: axis.rate,
            x,
            y: above ? y - words.length * 15 : y + 4,
            anchor:
                Math.abs(x - CENTER_X) < 5
                    ? 'middle'
                    : x > CENTER_X
                      ? 'start'
                      : 'end',
            words,
        };
    }),
);
</script>

<template>
    <svg
        viewBox="15 5 310 270"
        role="img"
        :aria-label="axes.map((a) => `${a.name} ${a.rate}%`).join(', ')"
        class="w-full overflow-visible"
    >
        <circle
            v-for="share in [0.2, 0.4, 0.6, 0.8, 1]"
            :key="share"
            :cx="CENTER_X"
            :cy="CENTER_Y"
            :r="RADIUS * share"
            class="fill-none stroke-muted/40"
        />
        <line
            v-for="(axis, i) in axes"
            :key="axis.name"
            :x1="CENTER_X"
            :y1="CENTER_Y"
            :x2="point(i, RADIUS).x"
            :y2="point(i, RADIUS).y"
            class="stroke-muted/40"
        />
        <polygon
            :points="polygon((i) => (RADIUS * axes[i].rate) / 100)"
            class="fill-good/15 stroke-good"
            stroke-width="2"
            stroke-linejoin="round"
        />
        <circle
            v-for="(dot, i) in dots"
            :key="axes[i].name"
            :cx="dot.x"
            :cy="dot.y"
            r="4.5"
            class="fill-surface stroke-good"
            stroke-width="2"
        >
            <title>{{ axes[i].name }}: {{ axes[i].rate }}%</title>
        </circle>
        <text
            v-for="label in labels"
            :key="label.name"
            :x="label.x"
            :y="label.y"
            :text-anchor="label.anchor"
            font-size="13.5"
            class="fill-ink"
        >
            <tspan
                v-for="(word, i) in label.words"
                :key="i"
                :x="label.x"
                :dy="i ? 15 : 0"
            >
                {{ word }}
            </tspan>
            <tspan :x="label.x" dy="15" class="fill-muted" font-size="12">
                {{ label.rate }}%
            </tspan>
        </text>
    </svg>
</template>
