type Track = { title?: string; artist?: string; work?: string | null };

/** Accents, punctuation and spacing aside, as the server compares guesses. */
function fold(value: string): string {
    const plain = value
        .toLowerCase()
        .normalize('NFD')
        .replace(/[\u0300-\u036f'’]/g, '')
        .replace(/[^\p{L}\p{M}\p{N}]+/gu, ' ')
        .trim();

    return plain || value.toLowerCase().trim();
}

const normalize = (value: string) =>
    fold(value).replace(/^(?:the|os|as|o|a|los|las|el|la)\s+/, '');

export const isRepeated = (guess: string, previous: (string | null)[]) =>
    previous.some((other) => other !== null && fold(other) === fold(guess));

/** True when the guess is just an artist's name, and not also a song or a work. */
export function isArtistOnly(guess: string, tracks: Track[]): boolean {
    const typed = normalize(guess);
    const same = (name?: string | null) => !!name && normalize(name) === typed;

    if (tracks.some((track) => same(track.title) || same(track.work))) {
        return false;
    }

    return tracks.some(
        ({ artist = '' }) =>
            same(artist) ||
            artist.split(/\s*(?:&|,|\bfeat\.|\bft\.)\s*/i).some(same),
    );
}
