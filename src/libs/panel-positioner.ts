import { Box } from "./panel-rect";

/** The space between an item and the panel beside it, and between the panel and the edges it stays within. */
export const GAP = 8;

/** Narrower than this, the screen has no room for a panel beside an item. */
const PHONE_WIDTH = 600;

/** Whether the window is as narrow as a phone's. */
export function isPhoneWidth(): boolean {
    return document.documentElement.clientWidth < PHONE_WIDTH;
}

/** Works out where a floating panel goes, next to what it's about and within `area`. */
export class PanelPositioner {

    public constructor(private area: Box) {}

    /** Within the part of the window a panel may cover: under BGA's status bar while that's at the top, and over its chat buttons on phones. */
    public static forWindow(): PanelPositioner {
        const bar = document.getElementById('page-title')?.getBoundingClientRect();
        return new PanelPositioner({
            left: GAP,
            top: (bar && bar.top <= 0 && bar.bottom > 0 ? bar.bottom : 0) + GAP,
            right: document.documentElement.clientWidth - GAP,
            bottom: (isPhoneWidth() ? chatTop() : window.innerHeight) - GAP,
        });
    }

    /** At the right of `box`, or else at its left, their tops in line. Null when neither side has room. */
    public beside(box: Box, panel: { width: number, height: number }, gap = GAP): { left: number, top: number, side: 'left' | 'right' } | null {
        const right = box.right + gap, left = box.left - gap - panel.width, top = this.topWithin(box.top, panel.height);
        return right + panel.width <= this.area.right ? { left: right, top, side: 'right' } : left >= this.area.left ? { left, top, side: 'left' } : null;
    }

    /** At the right of `box` as far as there's room, over part of it if there isn't. */
    public besideOrOver(box: Box, panel: { width: number, height: number }): { left: number, top: number } {
        return this.beside(box, panel)
            ?? { left: Math.max(this.area.left, Math.min(box.right + GAP, this.area.right - panel.width)), top: this.topWithin(box.top, panel.height) };
    }

    /** The top of a panel as wide as the screen: under `box`, or else above it, so it stays in view; at the bottom when neither has room. */
    public topUnderOrAbove(box: Box, height: number): number {
        const under = box.bottom + GAP, above = box.top - GAP - height;
        return under + height <= this.area.bottom ? under : above >= this.area.top ? above : this.topWithin(this.area.bottom, height);
    }

    /** The nearest top to `top` that keeps the panel between the area's top and bottom; the top wins if it's too tall. */
    public topWithin(top: number, height: number): number {
        return Math.max(this.area.top, Math.min(top, this.area.bottom - height));
    }
}

/** The top of BGA's round chat and log buttons, which sit over the bottom of the screen on phones; the window's bottom without them. */
function chatTop(): number {
    return Math.min(window.innerHeight, ...Array.from(document.querySelectorAll<HTMLElement>('#chatbar .chatwindow.collapsed, #chatbar .chatwindow.collapsed *'))
        .map(el => el.getBoundingClientRect()).filter(r => r.width > 0 && r.top < window.innerHeight).map(r => r.top));
}
