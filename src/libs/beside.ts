/** The sides of a box, as getBoundingClientRect gives them. */
export interface Sides { left: number, top: number, right: number, bottom: number }

/** The space between a tile and the panel beside it, and between the panel and the edges it stays within. */
export const GAP = 8;

/**
 * Where a panel goes beside a tile: at its right, or else at its left, its top in line with the tile's,
 * all of it within `area`. Null when neither side has room for it.
 */
export function besideTile(tile: Sides, panel: { width: number, height: number }, area: Sides, gap = GAP): { left: number, top: number, side: 'left' | 'right' } | null {
    const right = tile.right + gap, left = tile.left - gap - panel.width, top = within(tile.top, panel.height, area);
    return right + panel.width <= area.right ? { left: right, top, side: 'right' } : left >= area.left ? { left, top, side: 'left' } : null;
}

/**
 * Where a card as wide as the screen goes on a phone: under the tile, or else over it, so the tile stays
 * in view; at the bottom when neither has room.
 */
export function underOrOver(tile: Sides, height: number, area: Sides): number {
    const under = tile.bottom + GAP, over = tile.top - GAP - height;
    return under + height <= area.bottom ? under : over >= area.top ? over : Math.max(area.top, area.bottom - height);
}

/** The nearest top to `top` that keeps the panel between the area's top and bottom; the top wins if it's too tall. */
export function within(top: number, height: number, area: Sides): number {
    return Math.max(area.top, Math.min(top, area.bottom - height));
}

/** The part of the window a panel may cover: under BGA's status bar while that's at the top, and over its chat buttons on phones. */
export function freeArea(): Sides {
    const bar = document.getElementById('page-title')?.getBoundingClientRect();
    const right = document.documentElement.clientWidth;
    return { left: GAP, top: (bar && bar.top <= 0 && bar.bottom > 0 ? bar.bottom : 0) + GAP, right: right - GAP, bottom: (right < PHONE_WIDTH ? chatTop() : window.innerHeight) - GAP };
}

/** Narrower than this, a panel is a sheet along the bottom of the screen. */
export const PHONE_WIDTH = 600;

/** The top of BGA's round chat and log buttons, which sit over the bottom of the screen on phones; the window's bottom without them. */
export function chatTop(): number {
    return Math.min(window.innerHeight, ...Array.from(document.querySelectorAll<HTMLElement>('#chatbar .chatwindow.collapsed, #chatbar .chatwindow.collapsed *'))
        .map(el => el.getBoundingClientRect()).filter(r => r.width > 0 && r.top < window.innerHeight).map(r => r.top));
}
