export interface Song {
    title: string;
    artist: string;
    album: string;
    genre: string;
    year: number | null;
    artwork_url: string | null;
}

export interface DailyChallenge {
    id: number;
    preview_url: string;
}

export interface Hint {
    label: string;
    value: string;
}

export interface RoundState {
    status: GameStatus;
    attempts: number;
    artistHits: boolean[];
    hints: Hint[];
    song: Song | null;
}

export type GameStatus = 'playing' | 'won' | 'lost';

/** `null` is a skipped attempt. */
export type Guess = string | null;
