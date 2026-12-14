import { Html } from "./html";

/** How long after the region is added its first lines wait. */
const SETTLE_MS = 2000;

export const ANNOUNCER_ID = 'kf_announcer';

/**
 * Says what happens to screen readers. BGA's log and status bar aren't live regions, so without this a
 * screen reader hears no move, not even your own, and not that your turn has started.
 *
 * One polite region of our own, outside the game area so redraws keep it, and hidden from view: each
 * move is said as its notification starts, in the words its log line shows (keyflower.ts), and "your
 * turn" with the status bar's prompt when a turn of yours starts. Not BGA's log itself: it also fills
 * in the moves from before the page loaded, and lines like "… is now online".
 */
export class Announcer {
    private region: HTMLElement | null = null;
    /** When the region was added: for a moment after that, screen readers are still reading the page in and miss its lines. */
    private attachedAt = 0;

    /** Adds the region, empty: screen readers only follow a region that's there before its lines. */
    public attach(): void {
        if (this.region?.isConnected) { return; }
        this.region = Html.div({ id: ANNOUNCER_ID, classes: 'kf_sr_only', attrs: { role: 'log', 'aria-live': 'polite', 'aria-relevant': 'additions' } });
        document.body.append(this.region);
        this.attachedAt = performance.now();
    }

    /** Queues a line to be read, after whatever is being read now. */
    public say(text: string): void {
        const line = text.trim();
        if (!line) { return; }
        this.attach();
        const wait = this.attachedAt + SETTLE_MS - performance.now();
        if (wait > 0) { setTimeout(() => this.add(line), wait); } else { this.add(line); }
    }

    private add(line: string): void {
        this.region!.append(Html.p({ text: line }));
        // Only new lines are read; the region keeps a few, so it doesn't grow all game
        while (this.region!.childElementCount > 5) { this.region!.firstElementChild!.remove(); }
    }
}

/**
 * The words of a log line formatted as HTML (the words with their icons), as a screen reader would
 * read them: icons left out. Parsed inert, so nothing in it loads or runs.
 */
export function logWords(html: string): string {
    const doc = new DOMParser().parseFromString(html, 'text/html');
    doc.querySelectorAll('[aria-hidden="true"]').forEach(el => el.remove());
    return (doc.body.textContent ?? '').replace(/\s+/g, ' ').trim();
}

/** A replay or a finished game's archive, where the log rewinds and refills: nothing is said. */
export function isArchive(): boolean {
    return typeof g_archive_mode != 'undefined' && g_archive_mode;
}
