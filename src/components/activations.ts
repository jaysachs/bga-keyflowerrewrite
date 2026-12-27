import { Activations, WorkerColor } from "../kfdata";
import { Html } from "../libs/html";

/**
 * The workers used on a tile this season, as in the mockup: one row per use, in the order they
 * were made, over the tile's illustration. Each use needs at least one more worker than the last,
 * so the rows also show what the next use needs (last row + 1). Workers in a row are sorted by
 * color, then id, so the tile looks the same after a reload. The rows never turn with the tile.
 * `pending` are the workers of a use you haven't confirmed, in a dashed row after the others.
 * In villages the CSS puts the uses side by side in one line instead, which needs the totals:
 * `--n` workers in this use, `--total` on the tile, in `--uses` uses.
 */
export function activationRows(activations: Activations | undefined, classes: string[] = [], pending: WorkerColor[] = []): HTMLElement | undefined {
    if (!activations?.length && !pending.length) { return undefined; }
    const worker = (color: WorkerColor) => Html.span({ classes: 'kf_worker', attrs: { 'data-kf-color': color } });
    const all = [...(activations ?? []), ...(pending.length ? [pending] : [])];
    const style = (n: number) => `--n: ${n}; --total: ${all.flat().length}; --uses: ${all.length}`;
    return Html.div({ classes: ['kf_uses', ...classes], attrs: { 'aria-hidden': true } },
        ...(activations ?? []).map(use => Html.div({ classes: 'kf_use', style: style(use.length) }, ...sorted(use).map(worker))),
        pending.length ? Html.div({ classes: ['kf_use', 'kf_pending_use'], style: style(pending.length) }, ...pending.map(worker)) : undefined);
}

/** A use chosen but not confirmed: its workers show on the tile. */
export interface PendingUse {
    tileId: number;
    workers: WorkerColor[];
}

/** "Used 1 red, then 2 red", a sentence in a tile's label; empty when unused. */
export function activationSummary(activations: Activations | undefined): string {
    if (!activations?.length) { return ''; }
    return _('Used') + ' ' + activations.map(use => {
        const byColor = new Map<string, number>();
        use.forEach(w => byColor.set(w, (byColor.get(w) ?? 0) + 1));
        return Array.from(byColor, ([c, n]) => `${n} ${c}`).join(' + ');
    }).join(', ' + _('then') + ' ');
}

function sorted(workers: WorkerColor[]): WorkerColor[] {
    return [...workers].sort((a, b) => a.localeCompare(b));
}
