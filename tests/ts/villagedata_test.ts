import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import { Village, VillageTile } from '../../src/kfdata';
import { addVillageTile, addWonTile, confirmVillageTiles, removeVillageTiles, removeWonTile, VillageGrid, joinedSides, neighbour } from '../../src/libs/villagedata';

const tile = (tile_id: number, rowcol: number, pending = false): VillageTile =>
    ({ tile_id, tiletype: 'brewer', rowcol, orientation: 1, activations: [], resources: [], pending });

function village(): Village {
    return { has_start_player: false, player_id: 7, tiles: [tile(1, 5050)], workers: [], winter_tiles: [], skills: [],
        won_tiles: [{ tile_id: 2, tiletype: 'mason' }] };
}

describe('village data', () => {
    it('places a won tile, then turns it', () => {
        const v = village();
        addVillageTile(v, tile(2, 4951, true));
        removeWonTile(v, 2);
        addVillageTile(v, { ...tile(2, 4951, true), orientation: 3 });
        assert.deepEqual(v.tiles.map(t => [t.tile_id, t.orientation]), [[1, 1], [2, 3]]);
        assert.deepEqual(v.won_tiles, []);
    });

    it('takes tiles back to the won tiles, once each', () => {
        const v = village();
        addVillageTile(v, tile(3, 4951, true));
        removeVillageTiles(v, [3, 99]).forEach(t => addWonTile(v, t));
        addWonTile(v, { tile_id: 3, tiletype: 'brewer' });
        assert.deepEqual(v.tiles.map(t => t.tile_id), [1]);
        assert.deepEqual(v.won_tiles, [{ tile_id: 2, tiletype: 'mason' }, { tile_id: 3, tiletype: 'brewer' }]);
    });

    it('confirms pending tiles', () => {
        const v = village();
        addVillageTile(v, tile(3, 4951, true));
        confirmVillageTiles(v, [3]);
        assert.equal(v.tiles.find(t => t.tile_id == 3)!.pending, false);
    });

    it('counts map positions from the top-left of everything drawn', () => {
        const grid = VillageGrid.around([5050, 4951, 5149, 5250]);
        assert.deepEqual([grid.rowSpan, grid.colSpan], [3, 2]);
        const at = (rc: number) => { const p = grid.at(rc); return [p.row, p.col]; };
        assert.deepEqual(at(5050), [1, 1]);
        assert.deepEqual(at(4951), [0, 2]);
        assert.deepEqual(at(5149), [2, 0]);
    });
});

describe('neighbour and joinedSides', () => {
    it('steps in the six directions, north first, clockwise', () => {
        assert.deepEqual([1, 2, 3, 4, 5, 6].map(d => neighbour(5050, d)), [4850, 4951, 5151, 5250, 5149, 4949]);
    });

    it('gives the sides where another tile is next to a position', () => {
        assert.deepEqual(joinedSides(5250, new Set([5050, 5151, 5250, 6000])), [1, 2]);
        assert.deepEqual(joinedSides(5050, new Set([5050])), []);
    });
});
