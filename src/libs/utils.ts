export function range(start: number, end: number): number[] {
    return Array.from({ length: (end - start + 1) }, (v, k) => k + start);
}

/** The center of a rectangle, e.g. from getBoundingClientRect(). */
export function center(r: Pick<DOMRect, 'left' | 'top' | 'width' | 'height'>): { x: number, y: number } {
    return { x: r.left + r.width / 2, y: r.top + r.height / 2 };
}

/** Moves the keyboard to an element, scrolling only if it's out of view, and no more than needed. */
export function focusInView(el: HTMLElement | null): void {
    el?.focus({ preventScroll: true });
    el?.scrollIntoView({ block: 'nearest', inline: 'nearest' });
}
