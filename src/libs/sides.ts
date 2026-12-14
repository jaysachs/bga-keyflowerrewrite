import { EdgeType, TileType } from "../kfdata";
import { around } from "./villagedata";

/** A village tile as it lies: which tile, and its orientation (1 to 6). */
export interface LaidTile {
    tiletype: TileType;
    orientation: number;
}

/** A side that meets another tile: its direction (1 north, then clockwise), what's on it, and the tile there. */
export interface Join {
    dir: number;
    edge: EdgeType;
    tiletype: TileType;
}

/** Each tile's six sides as printed, from north clockwise (`tile_edges` in the game data). */
export type TileEdges = Record<TileType, EdgeType[]>;

/**
 * What a tile shows on its side facing `dir`, turned to `orientation`, as the server matches sides
 * (Village.php's placeableAt): the tile's own side, turned back by its orientation.
 */
export function sideAt(edges: EdgeType[] | undefined, orientation: number, dir: number): EdgeType {
    return edges?.[((dir - orientation) % 6 + 6) % 6] ?? 'open';
}

/** The tiles next to a position, from north clockwise, with the side each one turns to it. */
export function joinsAt(rowcol: number, at: Map<number, LaidTile>, edges: TileEdges): Join[] {
    return around(rowcol, at).map(({ dir, value }) =>
        ({ dir, edge: sideAt(edges[value.tiletype], value.orientation, (dir + 2) % 6 + 1), tiletype: value.tiletype }));
}

/** A laid tile's roads and rivers that don't meet another tile yet: the directions of each. */
export function freeSides(rowcol: number, tile: LaidTile, at: Map<number, LaidTile>, edges: TileEdges): { road: number[], water: number[] } {
    const joined = new Set(around(rowcol, at).map(n => n.dir));
    const free = (edge: EdgeType) => [1, 2, 3, 4, 5, 6].filter(dir => !joined.has(dir) && sideAt(edges[tile.tiletype], tile.orientation, dir) == edge);
    return { road: free('road'), water: free('water') };
}
