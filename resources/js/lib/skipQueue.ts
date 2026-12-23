import { ref } from 'vue';

/** Skips that show at once and reach the server one at a time, as it appends one per request. */
export function useSkipQueue(send: (round: number) => Promise<boolean>) {
    const target = ref<{ round: number; attempts: number } | null>(null);
    const pending = ref(0);
    let chain = Promise.resolve();
    let generation = 0;

    function drop() {
        generation++;
        pending.value = 0;
        target.value = null;
    }

    /** `attempts` is what the screen shows before this skip. */
    function skip(round: number, attempts: number) {
        target.value = { round, attempts: attempts + 1 };
        pending.value++;

        const mine = generation;

        chain = chain.then(async () => {
            if (mine !== generation) {
                return;
            }

            const sent = await send(round);

            if (mine !== generation) {
                return;
            }

            if (sent) {
                pending.value--;
            } else {
                drop();
            }
        });
    }

    return {
        pending,
        skip,
        drop,
        /** The server can lag behind what was clicked, never go beyond it. */
        shown: (round: number, confirmed: number) =>
            target.value?.round === round
                ? Math.max(confirmed, target.value.attempts)
                : confirmed,
        idle: () => chain,
    };
}
