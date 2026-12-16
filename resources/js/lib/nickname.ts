const KEY = 'guess-the-audio:nickname';

export function savedNickname(): string {
    try {
        return window.localStorage.getItem(KEY) ?? '';
    } catch {
        return '';
    }
}

export function saveNickname(nickname: string) {
    try {
        window.localStorage.setItem(KEY, nickname);
    } catch {
        // Storage may be unavailable; the name is asked again next time.
    }
}
