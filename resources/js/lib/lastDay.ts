import { dayPath, MODES } from '@/lib/modes';
import type { Category } from '@/types/game';

const key = (category: Category) =>
    `guess-the-audio:last-day-number:${category}`;

/** Remembers the past day being played, so Diário comes back to it; today clears it. */
export function rememberDay(
    category: Category,
    number: number,
    isToday: boolean,
) {
    try {
        if (isToday) {
            window.sessionStorage.removeItem(key(category));
        } else {
            window.sessionStorage.setItem(
                key(category),
                dayPath(category, number),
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
