import { EdgeType, KFGameDatas, KFPlayer, TileType } from "../kfdata";
import { andList } from "../libs/placement";
import { freeSides, joinsAt, LaidTile } from "../libs/sides";
import { TranslationComponent } from "./translation";

/**
 * A village in words, for screen readers: where a spot is and how a tile there connects, and what each
 * side of a tile has. Sighted players read this from the tile art; the sides come from the server
 * (`tile_edges`).
 */
export class SideWords {

    public constructor(private bga: Bga<KFPlayer, KFGameDatas>, private translations: TranslationComponent) {}

    private get edges() { return this.bga.gameui.gamedatas.tile_edges; }

    /** A spot, from the tiles it touches: "north of Home 2, by road; north-west of Keystone quarry, by grass". */
    public spot(rowcol: number, at: Map<number, LaidTile>): string {
        return joinsAt(rowcol, at, this.edges)
            .map(j => `${this.placed((j.dir + 2) % 6 + 1, j.tiletype)}, ${this.by(j.edge)}`).join('; ');
    }

    /**
     * A laid tile's sides: those that meet another tile, then its free roads and rivers (the rest is grass).
     * "Road south to Miner. Grass south-east, next to Keystone quarry. Free sides: road north, river south-west."
     */
    public laid(rowcol: number, tile: LaidTile, at: Map<number, LaidTile>): string {
        const joins = joinsAt(rowcol, at, this.edges).map(j => this.join(j.edge)
            .replace('${direction}', this.direction(j.dir)).replace('${tile}', this.translations.tileName(j.tiletype)));
        const { road, water } = freeSides(rowcol, tile, at, this.edges);
        const free = [
            road.length ? _('road ${directions}').replace('${directions}', andList(road.map(d => this.direction(d)))) : '',
            water.length ? _('river ${directions}').replace('${directions}', andList(water.map(d => this.direction(d)))) : '',
        ].filter(x => x);
        return [...joins, free.length ? _('Free sides: ${sides}.').replace('${sides}', free.join('; ')) : ''].filter(x => x).join(' ');
    }

    /** A tile's sides as printed, to plan with before it's placed: "Sides, clockwise: road, grass, grass, road, road, road." */
    public printed(tiletype: TileType): string {
        const sides = this.edges[tiletype] ?? [];
        return sides.length ? _('Sides, clockwise: ${sides}.').replace('${sides}', sides.map(e => this.edge(e)).join(', ')) : '';
    }

    private edge(edge: EdgeType): string {
        return { road: _('road'), water: _('river'), open: _('grass') }[edge];
    }

    private by(edge: EdgeType): string {
        return { road: _('by road'), water: _('by river'), open: _('by grass') }[edge];
    }

    private join(edge: EdgeType): string {
        return {
            road: _('Road ${direction} to ${tile}.'), water: _('River ${direction} to ${tile}.'),
            open: _('Grass ${direction}, next to ${tile}.'),
        }[edge];
    }

    private direction(dir: number): string {
        return [_('north'), _('north-east'), _('south-east'), _('south'), _('south-west'), _('north-west')][dir - 1]!;
    }

    private placed(dir: number, tiletype: TileType): string {
        return [_('north of ${tile}'), _('north-east of ${tile}'), _('south-east of ${tile}'), _('south of ${tile}'),
            _('south-west of ${tile}'), _('north-west of ${tile}')][dir - 1]!.replace('${tile}', this.translations.tileName(tiletype));
    }
}
