export interface Song {
    title: string;
    artist: string;
    album: string;
    genre: string;
    year: number | null;
    artwork_url: string | null;
    apple_url: string | null;
    // Only songs from an anime or game have these.
    category?: Category;
    work?: string;
    status?: string;
    episodes?: string;
    opening?: string | null;
    platforms?: string;
    developer?: string;
}

export interface DailyChallenge {
    id: number;
    preview_url: string;
    preview_start: number;
    date: string;
    was?: number[];
}

export interface Hint {
    label: string;
    value: string;
}

export interface RoundState {
    status: GameStatus;
    attempts: number;
    near: Near[];
    hints: Hint[];
    song: Song | null;
}

export type GameStatus = 'playing' | 'won' | 'lost';

/** `null` is a skipped attempt. */
export type Guess = string | null;

/** How close a miss was. */
export type Near = 'franchise' | 'artist' | null;

export type Category = 'geral' | 'animes' | 'games';

export interface Day {
    id: number;
    number: number;
    date: string;
    was?: number[];
}

export interface RoomPlayer {
    id: number;
    nickname: string;
    score: number;
    host: boolean;
    online: boolean;
    /** Nothing outside a round, or for who joined during it. */
    progress: { attempts: number; status: GameStatus } | null;
    /** What the round paid, once it is over. */
    gained: number | null;
}

/** What the host chooses; an empty genre means all of them. */
export interface RoomSettings {
    visibility: 'public' | 'private';
    category: Category;
    genre: string;
    rounds: number;
    seconds: number;
}

export interface RoomState {
    server_now: number;
    code: string;
    name: string;
    visibility: 'public' | 'private';
    category: Category;
    genre: { key: string; label: string } | null;
    seconds: number;
    status: 'waiting' | 'playing' | 'finished';
    round: number;
    rounds: number;
    wanted_rounds: number;
    removed: boolean;
    me: {
        id: number;
        nickname: string;
        score: number;
        host: boolean;
        playing: boolean;
    } | null;
    players: RoomPlayer[];
    current: {
        number: number;
        phase: 'guessing' | 'reveal';
        ends_at: number;
        next_at: number | null;
        preview_url: string | null;
        preview_start: number;
        me:
            | (Omit<RoundState, 'song'> & {
                  guesses: Guess[];
                  points: number;
              })
            | null;
        song: Song | null;
    } | null;
}
