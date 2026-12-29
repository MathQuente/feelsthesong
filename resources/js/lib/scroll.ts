/** Brings an element to the top of the screen, once the page has drawn what changed. */
export function scrollToTop(element: HTMLElement | null | undefined) {
    const still = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    // Two frames: the keyboard closing and the new content both move things.
    requestAnimationFrame(() =>
        requestAnimationFrame(() =>
            element?.scrollIntoView({
                behavior: still ? 'auto' : 'smooth',
                block: 'start',
            }),
        ),
    );
}
