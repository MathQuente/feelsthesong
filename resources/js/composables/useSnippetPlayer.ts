import { onBeforeUnmount, onMounted, ref, watch } from 'vue';

export const PREVIEW_LENGTH = 30;

const VOLUME_KEY = 'guess-the-audio:volume';

function loadVolume(): number {
    try {
        const value = Number(window.localStorage.getItem(VOLUME_KEY) ?? 1);

        return Number.isFinite(value) ? value : 1;
    } catch {
        return 1;
    }
}

/**
 * Safari on iOS mutes Web Audio while the phone is on silent, unless the page says it plays
 * media. Only Safari has this API.
 */
function playThroughSilentMode() {
    const { audioSession } = navigator as Navigator & {
        audioSession?: { type: string };
    };

    if (audioSession) {
        audioSession.type = 'playback';
    }
}

/**
 * Plays the first `limit` seconds of a preview, counted from `start`. Web Audio stops on the exact
 * sample; the <audio> fallback is used when the file cannot be decoded.
 */
export function useSnippetPlayer(
    url: () => string,
    rawLimit: () => number,
    finished: () => boolean,
    start: () => number = () => 0,
) {
    // A preview has PREVIEW_LENGTH seconds, so skipping the intro shortens what is left.
    const limit = () => Math.min(rawLimit(), PREVIEW_LENGTH - start());
    const volume = ref(loadVolume());
    const position = ref(0);
    const isPlaying = ref(false);
    const state = ref<'loading' | 'ready' | 'error'>('loading');

    let context: AudioContext | null = null;
    let gain: GainNode | null = null;
    let buffer: AudioBuffer | null = null;
    let source: AudioBufferSourceNode | null = null;
    let element: HTMLAudioElement | null = null;
    let startedAt = 0;
    let frame = 0;
    let request = 0;

    function stop() {
        cancelAnimationFrame(frame);

        if (source) {
            source.onended = null;
            source.stop();
            source = null;
        }

        element?.pause();
        isPlaying.value = false;
    }

    function rewind() {
        stop();
        position.value = 0;
    }

    function tick() {
        const current = element
            ? element.currentTime - start()
            : context!.currentTime - startedAt;

        if (current >= limit()) {
            rewind();

            return;
        }

        position.value = current;
        frame = requestAnimationFrame(tick);
    }

    async function play() {
        if (state.value !== 'ready') {
            return;
        }

        const from = position.value < limit() ? position.value : 0;

        if (element) {
            element.currentTime = start() + from;
            element.volume = volume.value;
            await element.play();
        } else if (context && gain && buffer) {
            await context.resume();
            stop();
            source = context.createBufferSource();
            source.buffer = buffer;
            source.connect(gain);
            source.onended = rewind;
            startedAt = context.currentTime - from;
            source.start(0, start() + from, limit() - from);
        }

        isPlaying.value = true;
        cancelAnimationFrame(frame);
        frame = requestAnimationFrame(tick);
    }

    function toggle() {
        if (isPlaying.value) {
            stop();
        } else {
            void play();
        }
    }

    function seek(value: number) {
        const wasPlaying = isPlaying.value;

        stop();
        position.value = Math.min(value, limit());

        if (wasPlaying) {
            void play();
        }
    }

    function fallback(src: string, current: number) {
        element = new Audio(src);
        element.oncanplay = () =>
            current === request && (state.value = 'ready');
        element.onerror = () => current === request && (state.value = 'error');
        element.load();
    }

    async function load() {
        const current = ++request;
        const src = url();

        rewind();
        element = null;
        buffer = null;
        state.value = 'loading';

        try {
            playThroughSilentMode();
            context ??= new AudioContext();

            if (!gain) {
                gain = context.createGain();
                gain.gain.value = volume.value;
                gain.connect(context.destination);
            }

            const response = await fetch(src);

            if (!response.ok) {
                throw new Error(`Preview request failed: ${response.status}`);
            }

            const decoded = await context.decodeAudioData(
                await response.arrayBuffer(),
            );

            if (current === request) {
                buffer = decoded;
                state.value = 'ready';
            }
        } catch {
            if (current === request) {
                fallback(src, current);
            }
        }
    }

    watch(volume, (value) => {
        if (gain) {
            gain.gain.value = value;
        }

        if (element) {
            element.volume = value;
        }

        try {
            window.localStorage.setItem(VOLUME_KEY, String(value));
        } catch {
            // Storage may be unavailable; the volume still applies.
        }
    });

    // Unlocking more audio (skip or wrong guess) must not interrupt what is playing.
    // The result showing up does stop it. One watcher, so a finishing guess
    // cannot restart the longer snippet while it is being stopped.
    watch([limit, finished], ([next, done], [previous, wasDone]) => {
        if ((done && !wasDone) || !isPlaying.value || next < previous) {
            rewind();
        } else if (next > previous && !element && context) {
            // A Web Audio source has a fixed length: continue with a longer one.
            position.value = context.currentTime - startedAt;
            void play();
        }
    });
    watch(url, load);
    onMounted(load);
    onBeforeUnmount(() => {
        request++;
        stop();
        void context?.close();
    });

    return { volume, position, isPlaying, state, toggle, seek, retry: load };
}
