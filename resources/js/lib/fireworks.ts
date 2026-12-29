type Spark = {
    x: number;
    y: number;
    vx: number;
    vy: number;
    life: number;
    fade: number;
    size: number;
    color: string;
};

type Rocket = { x: number; y: number; vy: number; top: number; color: string };

const COLORS = ['#f2d27a', '#fff6d5', '#ffffff', '#ff8fb8', '#8fd3ff'];
const GRAVITY = 90;

const between = (min: number, max: number) => min + Math.random() * (max - min);

type Zone = { column: number; row: number };

const COLUMNS = 6;
const ROWS = 3;

const allZones = (): Zone[] =>
    Array.from({ length: COLUMNS * ROWS }, (_, i) => ({
        column: i % COLUMNS,
        row: Math.floor(i / COLUMNS),
    }))
        // The two middle columns only burst up high, clear of the title.
        .filter(({ column, row }) => row === 0 || column < 2 || column > 3);

/**
 * Deals every zone once before any comes back, and never one close to the last two bursts.
 */
function zoneDealer(): () => Zone {
    let left: Zone[] = [];
    let recent: Zone[] = [];

    return () => {
        if (left.length === 0) {
            left = allZones();
        }

        const apart = left.filter((zone) =>
            recent.every((other) => Math.abs(zone.column - other.column) > 1),
        );
        const options = apart.length > 0 ? apart : left;
        const zone = options[Math.floor(Math.random() * options.length)];

        left.splice(left.indexOf(zone), 1);
        recent = [zone, ...recent].slice(0, 2);

        return zone;
    };
}

const pick = () => COLORS[Math.floor(Math.random() * COLORS.length)];

/** Draws fireworks on the canvas until the returned function is called. */
export function startFireworks(canvas: HTMLCanvasElement): () => void {
    const context = canvas.getContext('2d');

    if (!context) {
        return () => {};
    }

    let width = 0;
    let height = 0;
    let rockets: Rocket[] = [];
    let sparks: Spark[] = [];
    let wait = 0.3;
    let last = performance.now();
    let frame = 0;
    const nextZone = zoneDealer();

    const resize = () => {
        const ratio = Math.min(window.devicePixelRatio || 1, 2);
        width = canvas.clientWidth;
        height = canvas.clientHeight;
        canvas.width = width * ratio;
        canvas.height = height * ratio;
        context.setTransform(ratio, 0, 0, ratio, 0, 0);
    };

    const launch = () => {
        const { column, row } = nextZone();
        // On a phone the title fills the width: burst only above and below the text.
        const top =
            width < 640
                ? height *
                  (row === 2 ? between(0.82, 0.92) : between(0.05, 0.17))
                : height * (0.08 + row * 0.2 + between(0, 0.14));

        rockets.push({
            x: (width * (column + between(0.2, 0.8))) / COLUMNS,
            y: height,
            // The speed that runs out exactly at the top of the flight.
            vy: -Math.sqrt(2 * GRAVITY * 4 * (height - top)),
            top,
            color: pick(),
        });
    };

    const burst = ({ x, y, color }: Rocket) => {
        const count = width < 640 ? 55 : 90;
        const ring = Math.random() < 0.3;
        const power = between(110, 190) * (width < 640 ? 0.5 : 1);
        const second = pick();

        for (let i = 0; i < count; i++) {
            const angle = (i / count) * Math.PI * 2 + between(-0.05, 0.05);
            const speed = power * (ring ? 1 : Math.sqrt(Math.random()));

            sparks.push({
                x,
                y,
                vx: Math.cos(angle) * speed,
                vy: Math.sin(angle) * speed,
                life: 1,
                fade: between(0.45, 0.85),
                size: between(1.2, 2.6),
                color: i % 3 === 0 ? second : color,
            });
        }
    };

    const draw = (now: number) => {
        const step = Math.min((now - last) / 1000, 0.05);
        last = now;
        wait -= step;

        if (wait <= 0) {
            launch();
            wait = between(0.5, 1.4);
        }

        // Erasing only part of the last frame leaves the trails.
        context.globalCompositeOperation = 'destination-out';
        context.globalAlpha = 1;
        context.fillStyle = `rgba(0, 0, 0, ${1 - Math.pow(0.00002, step)})`;
        context.fillRect(0, 0, width, height);
        context.globalCompositeOperation = 'lighter';

        rockets = rockets.filter((rocket) => {
            rocket.vy += GRAVITY * 4 * step;
            rocket.y += rocket.vy * step;
            context.fillStyle = rocket.color;
            context.fillRect(rocket.x - 1, rocket.y, 2, 6);

            if (rocket.vy < -20 && rocket.y > rocket.top) {
                return true;
            }

            burst(rocket);

            return false;
        });

        const drag = Math.pow(0.25, step);

        sparks = sparks.filter((spark) => {
            spark.vx *= drag;
            spark.vy = spark.vy * drag + GRAVITY * step;
            spark.x += spark.vx * step;
            spark.y += spark.vy * step;
            spark.life -= spark.fade * step;

            if (spark.life <= 0) {
                return false;
            }

            context.globalAlpha = spark.life;
            context.fillStyle = spark.color;
            context.beginPath();
            context.arc(spark.x, spark.y, spark.size, 0, Math.PI * 2);
            context.fill();

            return true;
        });

        frame = requestAnimationFrame(draw);
    };

    resize();
    window.addEventListener('resize', resize);
    frame = requestAnimationFrame(draw);

    return () => {
        cancelAnimationFrame(frame);
        window.removeEventListener('resize', resize);
        context.clearRect(0, 0, width, height);
    };
}
