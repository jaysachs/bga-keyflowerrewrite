import { PlacementSpot, StockTile, WonTilePlacement } from "../kfdata";

/**
 * Placing won tiles (#73), the parts that need no page: what the status bar says, what the Return
 * button names, which turn comes next. The server sends each player their won tiles with where each
 * fits, and after every action a fresh copy; the client never works out the rules itself.
 */

/** "Brewer", "Brewer and Carpenter", "Brewer, Carpenter and Mason". */
export function andList(names: string[]): string {
    if (names.length < 2) { return names.join(''); }
    return _('${list} and ${last}').replace('${list}', names.slice(0, -1).join(', ')).replace('${last}', names[names.length - 1]!);
}

export const isPlaced = (t: WonTilePlacement): boolean => t.rowcol != null;

/** The orientations that fit where a placed tile is (from its spot's entry); none while it's not placed. */
export function orientationsHere(t: WonTilePlacement): number[] {
    if (!isPlaced(t)) { return []; }
    return t.spots.find(s => s.rowcol == t.rowcol)?.orientations ?? (t.orientation != null ? [t.orientation] : []);
}

/** The next orientation that fits, after the current one, going round. */
export function nextOrientation(t: WonTilePlacement): number | null {
    const fits = orientationsHere(t);
    if (fits.length < 2) { return null; }
    const i = fits.indexOf(t.orientation ?? fits[0]!);
    return fits[(i + 1) % fits.length]!;
}

/** The tiles that go back if this one does: itself first, then those that connect only through it. */
export function returning(tiles: WonTilePlacement[], tileId: number): WonTilePlacement[] {
    const t = tiles.find(x => x.tile_id == tileId);
    if (!t || !isPlaced(t)) { return []; }
    return [t, ...(t.returns_with ?? []).map(id => tiles.find(x => x.tile_id == id)).filter((x): x is WonTilePlacement => !!x && isPlaced(x))];
}

/**
 * Which tile to have chosen: the one asked for if it's still won, else the first one not placed yet,
 * else nothing (everything is placed: tap a tile to move it).
 */
export function chooseTile(tiles: WonTilePlacement[], wanted: number | null): number | null {
    if (wanted != null && tiles.some(t => t.tile_id == wanted)) { return wanted; }
    return tiles.find(t => !isPlaced(t))?.tile_id ?? null;
}

/**
 * The status bar while you place, as in the mockup: what's done so far, then what you can do with the
 * chosen tile. Tile names come from `name`, already translated.
 */
export function placementText(tiles: WonTilePlacement[], selected: number | null, name: (t: WonTilePlacement) => string, canChange = true): string {
    const placed = tiles.filter(isPlaced), left = tiles.filter(t => !isPlaced(t));
    const sel = tiles.find(t => t.tile_id == selected);
    if (!tiles.length) { return _('No won tiles to place this season: confirm to go on.'); }
    const done = placed.length ? _('Not confirmed: ${tiles} placed.').replace('${tiles}', andList(placed.map(name))) : '';
    // A server that can't move or take back placed tiles yet (#91's first version): just what's next
    if (!canChange && (!sel || isPlaced(sel))) {
        return (left[0] ? `${done} ${_('Now choose a spot for ${tile}.').replace('${tile}', name(left[0]))}` : `${done} ${_('Confirm when you\'re ready.')}`).trim();
    }
    if (!sel) {
        return placed.length ? `${done} ${_('Tap a tile to move it, or confirm.')}` : '';
    }
    if (!isPlaced(sel)) {
        return placed.length
            ? `${done} ${_('Now choose a spot for ${tile}.').replace('${tile}', name(sel))}`
            : _('Place your won tiles: choose a spot for ${tile}').replace('${tile}', name(sel));
    }
    const next = left[0];
    const what = orientationsHere(sel).length > 1 ? _('Turn, move or return ${tile}') : _('Move or return ${tile}');
    const then = next ? _(', or choose ${tile} next.').replace('${tile}', name(next)) : _(', then confirm.');
    return `${done} ${what.replace('${tile}', name(sel))}${then}`;
}

/** Why other tiles go back with this one: "Carpenter connects only through Brewer, so it goes back too." */
export function returnNote(tiles: WonTilePlacement[], tileId: number, name: (t: WonTilePlacement) => string): string {
    const [t, ...also] = returning(tiles, tileId);
    if (!t || !also.length) { return ''; }
    const text = also.length > 1
        ? _('${tiles} connect only through ${tile}, so they go back too.')
        : _('${tiles} connects only through ${tile}, so it goes back too.');
    return text.replace('${tiles}', andList(also.map(name))).replace('${tile}', name(t));
}

/** Confirm needs every won tile placed: which aren't yet. */
export function stillToPlace(tiles: WonTilePlacement[]): WonTilePlacement[] {
    return tiles.filter(t => !isPlaced(t));
}

/** What #91's first version sends: the tiles not placed yet, each with where it fits. */
export interface PossiblePlacement {
    tile_id: number;
    placements: PlacementSpot[];
}

/**
 * #91's data in the shape the client draws: the tiles you've placed (from its tilePlaced messages, final
 * for now: no turning, moving or returning yet), then those still to place. Names come from your won tiles.
 */
export function fromPossible(possible: PossiblePlacement[], won: StockTile[], placed: WonTilePlacement[]): WonTilePlacement[] {
    const type = (id: number) => won.find(w => w.tile_id == id)?.tiletype ?? '';
    return [
        ...placed.filter(t => !possible.some(p => p.tile_id == t.tile_id)),
        ...possible.map(p => ({ tile_id: p.tile_id, tiletype: type(p.tile_id), rowcol: null, orientation: null, spots: p.placements })),
    ];
}

/** What #92 sends: tiles you've placed (not confirmed yet) and tiles still to place, each with where it fits. */
export interface PendingPlacement {
    tile_id: number;
    tiletype: string;
    rowcol: number;
    orientation: number;
    placements: PlacementSpot[];
    /** Tiles that connect only through this one, so go back with it. */
    dependencies: number[];
    /** The orientations it can be turned to where it is. */
    orientations: number[];
}
export interface UnplacedTile {
    tile_id: number;
    tiletype: string;
    placements: PlacementSpot[];
}

/** #92's args in the shape the client draws: placed tiles first (where they are, their turns, what goes back), then the rest. */
export function fromPendingUnplaced(pending: PendingPlacement[] | Record<string, PendingPlacement>, unplaced: UnplacedTile[] | Record<string, UnplacedTile>): WonTilePlacement[] {
    // PHP sends a list keyed by tile id as an object; either way, the entries are what count
    const list = <T>(x: T[] | Record<string, T> | undefined): T[] => Array.isArray(x) ? x : Object.values(x ?? {});
    unplaced = list(unplaced);
    // A tile listed in both (seen after taking one back) is back in your strip
    const back = new Set(unplaced.map(u => u.tile_id));
    pending = list(pending).filter(p => !back.has(p.tile_id));
    return [
        ...pending.map(t => ({
            tile_id: t.tile_id, tiletype: t.tiletype, rowcol: t.rowcol, orientation: t.orientation,
            // Its own spot first, with the turns that fit there, then where it could move
            spots: [{ rowcol: t.rowcol, orientations: t.orientations }, ...t.placements.filter(p => p.rowcol != t.rowcol)],
            returns_with: t.dependencies,
        })),
        ...unplaced.map(t => ({ tile_id: t.tile_id, tiletype: t.tiletype, rowcol: null, orientation: null, spots: t.placements })),
    ];
}
