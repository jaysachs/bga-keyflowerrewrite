import { StockTile, Village, VillageTile, WorkerColor } from "../kfdata";
import { RowCol } from "../rowcol";

/**
 * Changes to a village in the game data, as tiles are won, placed, taken back and confirmed. The
 * village is drawn from this data, so these keep it in step with the server's messages.
 */

/** Adds a tile to the village, or replaces it if it's already there (e.g. turned). */
export function addVillageTile(village: Village, tile: VillageTile): void {
    village.tiles = [...village.tiles.filter(t => t.tile_id != tile.tile_id), tile];
}

/** Takes tiles out of the village; returns the ones that were there. */
export function removeVillageTiles(village: Village, tileIds: number[]): VillageTile[] {
    const gone = village.tiles.filter(t => tileIds.includes(t.tile_id));
    village.tiles = village.tiles.filter(t => !tileIds.includes(t.tile_id));
    return gone;
}

function removeWorkers(workers, toRemove: WorkerColor[]): WorkerColor[] {
    let result = [...workers];
    toRemove.forEach(w => {
        const i = result.indexOf(w);
        if (i < 0) {
            console.error("Could not remove worker", w);
        } else {
            result.splice(i, 1);
        }
    })
    return result;
}

export function removeVillageWorkers(village: Village, workers: WorkerColor[], moved_bid_tile_ids: number[]) {
    const moved = moved_bid_tile_ids.flatMap(t => this.market.bidWorkers(t, this.player_id));
    removeWorkers(workers, moved).forEach(w => {
        const i = village.workers.indexOf(w);
        if (i >= 0) {
            village.workers.splice(i, 1);
        }
    })
}

/** Marks tiles as confirmed (#92: no longer pending). */
export function confirmVillageTiles(village: Village, tileIds: number[]): void {
    village.tiles = village.tiles.map(t => tileIds.includes(t.tile_id) ? { ...t, pending: false } : t);
}

/** Adds a tile to the village's won tiles, waiting to be placed (once, even if it was there already). */
export function addWonTile(village: Village, tile: StockTile): void {
    village.won_tiles = [...(village.won_tiles ?? []).filter(t => t.tile_id != tile.tile_id), { tile_id: tile.tile_id, tiletype: tile.tiletype }];
}

/** Takes a tile out of the village's won tiles (it's been placed). */
export function removeWonTile(village: Village, tileId: number): void {
    village.won_tiles = (village.won_tiles ?? []).filter(t => t.tile_id != tileId);
}

/**
 * Where tiles go on a village's map. Tiles are placed relative to Home, so tiles left of or above it
 * have lower rows and columns; on the map each position counts from the top-left of everything drawn,
 * and the map is sized to their span. The CSS turns rows and columns into positions.
 */
export class VillageGrid {
    private constructor(private readonly min: RowCol, public readonly rowSpan: number, public readonly colSpan: number) {}

    /** The grid that fits all these positions (packed rowcols). */
    public static around(rowcols: number[]): VillageGrid {
        const rcs = rowcols.map(rc => RowCol.unpack(rc));
        const rows = rcs.map(rc => rc.row), cols = rcs.map(rc => rc.col);
        const min = new RowCol(Math.min(...rows), Math.min(...cols));
        return new VillageGrid(min, Math.max(...rows) - min.row, Math.max(...cols) - min.col);
    }

    /** A position on the map, counted from its top-left. */
    public at(rowcol: number): RowCol {
        const rc = RowCol.unpack(rowcol);
        return new RowCol(rc.row - this.min.row, rc.col - this.min.col);
    }
}

/**
 * The position next to another, one step in a direction (the server's Direction.php: 1 north, then
 * clockwise to 6 north-west; RowCol.php's packed rowcols, in doubled coordinates).
 */
export function neighbour(rowcol: number, dir: number): number {
    return rowcol + [-200, -99, 101, 200, 99, -101][dir - 1]!;
}

/** What's next to a position, from north clockwise: each direction that has something, with it. */
export function around<T>(rowcol: number, at: Map<number, T>): { dir: number, value: T }[] {
    return [1, 2, 3, 4, 5, 6].flatMap(dir => {
        const value = at.get(neighbour(rowcol, dir));
        return value === undefined ? [] : [{ dir, value }];
    });
}
