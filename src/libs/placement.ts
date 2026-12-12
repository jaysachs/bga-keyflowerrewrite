import { PlacementSpot, StockTile, TileType, WonTilePlacement } from "../kfdata";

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
 * Which tile to have chosen: the one asked for if it's still won (a tile you return stays chosen, so
 * you can place it again elsewhere), else the first one not placed yet, else nothing.
 */
export function chooseTile(tiles: WonTilePlacement[], wanted: number | null): number | null {
    if (wanted != null && tiles.some(t => t.tile_id == wanted)) { return wanted; }
    return tiles.find(t => !isPlaced(t))?.tile_id ?? null;
}

/**
 * The status bar while you place, as in the mockup: what's done so far, then what you can do with the
 * chosen tile. Tile names come from `name`, already translated.
 */
export function placementText(tiles: WonTilePlacement[], selected: number | null, name: (t: WonTilePlacement) => string): string {
    const placed = tiles.filter(isPlaced), left = tiles.filter(t => !isPlaced(t));
    const sel = tiles.find(t => t.tile_id == selected);
    if (!tiles.length) { return _('No tiles to place this season'); }
    const done = placed.length ? _('Not confirmed: ${tiles} placed.').replace('${tiles}', andList(placed.map(name))) : '';
    if (!sel) {
        return placed.length ? `${done} ${_('Confirm, or tap a placed tile to turn or return it.')}` : '';
    }
    if (!isPlaced(sel)) {
        return placed.length
            ? `${done} ${_('Now choose a spot for ${tile}.').replace('${tile}', name(sel))}`
            : _('Place your won tiles: choose a spot for ${tile}').replace('${tile}', name(sel));
    }
    // A placed tile can be turned (if it fits more than one way) or returned; to move it, you return it and place it again
    const next = left[0];
    const tile = name(sel);
    if (orientationsHere(sel).length > 1) {
        const then = next ? _(', or choose ${tile} next.').replace('${tile}', name(next)) : _(', then confirm.');
        return `${done} ${_('Turn or return ${tile}').replace('${tile}', tile)}${then}`;
    }
    const rest = next
        ? _('Choose ${next} next, or return ${tile} to place it elsewhere.').replace('${next}', name(next))
        : _('Confirm, or return ${tile} to place it elsewhere.');
    return `${done} ${rest.replace('${tile}', tile)}`;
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

/** A won tile you've placed, not confirmed yet (#92's `pending`), with where it fits. */
export interface PendingPlacement {
    tile_id: number;
    tiletype: TileType;
    rowcol: number;
    orientation: number;
    placements: PlacementSpot[];
    /** Tiles that connect only through this one, so go back with it. */
    dependencies: number[];
    /** The orientations it can be turned to where it is. */
    orientations: number[];
}

/** A won tile still to place (#92's `unplaced`), with where it fits. */
export interface UnplacedTile {
    tile_id: number;
    tiletype: TileType;
    placements: PlacementSpot[];
}

/** PlaceWonTiles' args (#92), yours only: your won tiles, placed and still to place. */
export interface PlaceWonTilesArgs {
    /** Whose placements these are: yours in your args, the player who acted in a notification. */
    player_id: number;
    pending: PendingPlacement[];
    unplaced: UnplacedTile[];
}

/** tilePlaced and tileRotate, to everyone, with the placer's args. */
export interface TilePlacedNotif extends PlaceWonTilesArgs {
    tile_id: number;
    tiletype: TileType;
    rowcol: number;
    orientation: number;
}

/** tileReturned, to everyone, with the placer's args: the tile taken back and those that went back with it. */
export interface TileReturnedNotif extends PlaceWonTilesArgs {
    tile_id: number;
    tiletype: TileType;
    others: StockTile[];
}

/** placementsConfirmed, to everyone. */
export interface PlacementsConfirmedNotif extends PlaceWonTilesArgs {
    tile_ids: number[];
}

/** #92's args in the shape the client draws: placed tiles first (where they are, their turns, what goes back), then the rest. */
export function fromPendingUnplaced(args: PlaceWonTilesArgs): WonTilePlacement[] {
    return [
        ...args.pending.map(t => ({
            tile_id: t.tile_id, tiletype: t.tiletype, rowcol: t.rowcol, orientation: t.orientation,
            // Where it is, with the turns that fit there (to place it elsewhere, you return it first)
            spots: [{ rowcol: t.rowcol, orientations: t.orientations }],
            returns_with: t.dependencies,
        })),
        ...args.unplaced.map(t => ({ tile_id: t.tile_id, tiletype: t.tiletype, rowcol: null, orientation: null, spots: t.placements })),
    ];
}
