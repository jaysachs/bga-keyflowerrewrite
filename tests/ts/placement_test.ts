import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import { WonTilePlacement } from '../../src/kfdata';
import { andList, chooseTile, fromPendingUnplaced, nextOrientation, orientationsHere, placementText, returnNote, returning, stillToPlace } from '../../src/libs/placement';

// BGA's translation function: the text as it is
(globalThis as any)._ = (s: string) => s;

const NAMES: Record<number, string> = { 1: 'Brewer', 2: 'Carpenter', 3: 'Mason' };
const name = (t: WonTilePlacement) => NAMES[t.tile_id]!;

/** What the server sends (#73): Brewer and Carpenter placed (Carpenter only through Brewer), Mason not yet. */
function tiles(): WonTilePlacement[] {
    return [
        { tile_id: 1, tiletype: 'brewer', rowcol: 4951, orientation: 2, returns_with: [2],
            spots: [{ rowcol: 4951, orientations: [2, 5] }, { rowcol: 5149, orientations: [1] }] },
        { tile_id: 2, tiletype: 'carpenter', rowcol: 4852, orientation: 1, returns_with: [],
            spots: [{ rowcol: 4852, orientations: [1] }] },
        { tile_id: 3, tiletype: 'mason', rowcol: null, orientation: null,
            spots: [{ rowcol: 5149, orientations: [3, 4, 6] }, { rowcol: 5052, orientations: [1] }] },
    ];
}

describe('placing won tiles', () => {
    it('lists names as a sentence', () => {
        assert.equal(andList([]), '');
        assert.equal(andList(['Brewer']), 'Brewer');
        assert.equal(andList(['Brewer', 'Carpenter']), 'Brewer and Carpenter');
        assert.equal(andList(['Brewer', 'Carpenter', 'Mason']), 'Brewer, Carpenter and Mason');
    });

    it('turns a placed tile only to the orientations that fit there, going round', () => {
        const [brewer, carpenter, mason] = tiles();
        assert.deepEqual(orientationsHere(brewer!), [2, 5]);
        assert.equal(nextOrientation(brewer!), 5);
        assert.equal(nextOrientation({ ...brewer!, orientation: 5 }), 2);
        assert.equal(nextOrientation(carpenter!), null, 'fits one way only: no Turn');
        assert.deepEqual(orientationsHere(mason!), [], 'not placed: nothing to turn');
    });

    it('returns a tile with those that connect only through it', () => {
        assert.deepEqual(returning(tiles(), 1).map(t => t.tile_id), [1, 2]);
        assert.deepEqual(returning(tiles(), 2).map(t => t.tile_id), [2]);
        assert.deepEqual(returning(tiles(), 3), [], 'not placed: nothing to return');
        assert.equal(returnNote(tiles(), 1, name), 'Carpenter connects only through Brewer, so it goes back too.');
        assert.equal(returnNote(tiles(), 2, name), '');
    });

    it('keeps the chosen tile, or chooses the first one not placed', () => {
        assert.equal(chooseTile(tiles(), 2), 2);
        assert.equal(chooseTile(tiles(), null), 3);
        assert.equal(chooseTile(tiles(), 99), 3, 'a tile no longer won');
        const all = tiles().map(t => ({ ...t, rowcol: t.rowcol ?? 5052, orientation: t.orientation ?? 1 }));
        assert.equal(chooseTile(all, null), null, 'all placed: nothing chosen');
    });

    it('says what you can do, as the mockup does', () => {
        const fresh = tiles().map(t => ({ ...t, rowcol: null, orientation: null }));
        assert.equal(placementText(fresh, 1, name), 'Place your won tiles: choose a spot for Brewer');
        assert.equal(placementText(tiles(), 3, name), 'Not confirmed: Brewer and Carpenter placed. Now choose a spot for Mason.');
        assert.equal(placementText(tiles(), 1, name), 'Not confirmed: Brewer and Carpenter placed. Turn or return Brewer, or choose Mason next.');
        assert.equal(placementText(tiles(), 2, name), 'Not confirmed: Brewer and Carpenter placed. Choose Mason next, or return Carpenter to place it elsewhere.');
        const all = tiles().map(t => ({ ...t, rowcol: t.rowcol ?? 5052, orientation: t.orientation ?? 1 }));
        assert.equal(placementText(all, 2, name), 'Not confirmed: Brewer, Carpenter and Mason placed. Confirm, or return Carpenter to place it elsewhere.');
        assert.equal(placementText(all, 1, name), 'Not confirmed: Brewer, Carpenter and Mason placed. Turn or return Brewer, then confirm.');
        assert.equal(placementText(all, null, name), 'Not confirmed: Brewer, Carpenter and Mason placed. Confirm, or tap a placed tile to turn or return it.');
    });

    it('confirms only once every tile is placed', () => {
        assert.deepEqual(stillToPlace(tiles()).map(t => t.tile_id), [3]);
    });

    it('says so when there is nothing to place', () => {
        assert.equal(placementText([], null, name), 'No tiles to place this season');
    });

    it('reads #92: placed tiles with their spot, turns and dependencies, then the tiles still to place', () => {
        const tiles = fromPendingUnplaced({ player_id: 1,
            pending: [{ tile_id: 1, tiletype: 'brewer', rowcol: 4951, orientation: 2, placements: [{ rowcol: 5149, orientations: [1] }], dependencies: [2], orientations: [2, 5] },
                      { tile_id: 2, tiletype: 'carpenter', rowcol: 4852, orientation: 1, placements: [], dependencies: [], orientations: [1] }],
            unplaced: [{ tile_id: 3, tiletype: 'mason', placements: [{ rowcol: 5052, orientations: [1, 4] }] }] });
        assert.deepEqual(tiles.map(t => [t.tile_id, t.rowcol]), [[1, 4951], [2, 4852], [3, null]]);
        assert.equal(nextOrientation(tiles[0]!), 5, 'turns through the orientations #92 lists');
        assert.equal(nextOrientation(tiles[1]!), null);
        assert.deepEqual(returning(tiles, 1).map(t => t.tile_id), [1, 2]);
        assert.deepEqual(tiles[0]!.spots, [{ rowcol: 4951, orientations: [2, 5] }], 'a placed tile: only its own spot');
        assert.deepEqual(tiles[2]!.spots.map(s => s.rowcol), [5052]);
    });

    it('keeps a returned tile chosen, to place it again', () => {
        const back = tiles().map(t => t.tile_id == 2 ? { ...t, rowcol: null, orientation: null, spots: [{ rowcol: 5052, orientations: [1] }] } : t);
        assert.equal(chooseTile(back, 2), 2);
        assert.equal(placementText(back, 2, name), 'Not confirmed: Brewer placed. Now choose a spot for Carpenter.');
    });
});
