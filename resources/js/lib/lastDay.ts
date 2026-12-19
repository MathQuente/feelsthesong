import { MODES } from '@/lib/modes';
import type { Category } from '@/types/game';

const key = (category: Category) => `guess-the-audio:last-day:${category}`;

/** Remembers the past day being played, so Diário comes back to it; today clears it. */
export function rememberDay(
    category: Category,
    challengeId: number,
    isToday: boolean,
) {
    try {
        if (isToday) {
            window.sessionStorage.removeItem(key(category));
        } else {
            window.sessionStorage.setItem(
                key(category),
                `/play/${challengeId}`,
            );
        }
    } catch {
        // Without storage, Diário simply opens today.
    }
}

/** Where Diário of this theme leads: the remembered past day, or today. */
export function dailyPath(category: Category): string {
    try {
        return (
            window.sessionStorage.getItem(key(category)) ?? MODES[category].path
        );
    } catch {
        return MODES[category].path;
    }
}
