import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import { WonTilePlacement } from '../../src/kfdata';
import { andList, chooseTile, fromPendingUnplaced, fromPossible, nextOrientation, orientationsHere, placementText, returnNote, returning, stillToPlace } from '../../src/libs/placement';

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
        assert.equal(placementText(tiles(), 1, name), 'Not confirmed: Brewer and Carpenter placed. Turn, move or return Brewer, or choose Mason next.');
        assert.equal(placementText(tiles(), 2, name), 'Not confirmed: Brewer and Carpenter placed. Move or return Carpenter, or choose Mason next.');
        const all = tiles().map(t => ({ ...t, rowcol: t.rowcol ?? 5052, orientation: t.orientation ?? 1 }));
        assert.equal(placementText(all, 2, name), 'Not confirmed: Brewer, Carpenter and Mason placed. Move or return Carpenter, then confirm.');
        assert.equal(placementText(all, null, name), 'Not confirmed: Brewer, Carpenter and Mason placed. Tap a tile to move it, or confirm.');
    });

    it('confirms only once every tile is placed', () => {
        assert.deepEqual(stillToPlace(tiles()).map(t => t.tile_id), [3]);
    });

    it('reads #91: the tiles still to place from its args, the placed ones from its messages', () => {
        const won = [{ tile_id: 1, tiletype: 'brewer' }, { tile_id: 3, tiletype: 'mason' }];
        const placed: WonTilePlacement[] = [{ tile_id: 1, tiletype: 'brewer', rowcol: 4951, orientation: 2, spots: [] }];
        const tiles = fromPossible([{ tile_id: 3, placements: [{ rowcol: 5149, orientations: [3, 4] }] }], won, placed);
        assert.deepEqual(tiles.map(t => [t.tile_id, t.tiletype, t.rowcol]), [[1, 'brewer', 4951], [3, 'mason', null]]);
        assert.deepEqual(tiles[1]!.spots, [{ rowcol: 5149, orientations: [3, 4] }]);
        assert.equal(nextOrientation(tiles[0]!), null, 'no turning a placed tile yet');
    });

    it('only says what\'s next when placed tiles can\'t change yet (#91)', () => {
        assert.equal(placementText(tiles(), 1, name, false), 'Not confirmed: Brewer and Carpenter placed. Now choose a spot for Mason.');
        const all = tiles().map(t => ({ ...t, rowcol: t.rowcol ?? 5052, orientation: t.orientation ?? 1 }));
        assert.equal(placementText(all, null, name, false), "Not confirmed: Brewer, Carpenter and Mason placed. Confirm when you're ready.");
    });

    it('says so when there is nothing to place', () => {
        assert.equal(placementText([], null, name), 'No won tiles to place this season: confirm to go on.');
    });

    it('reads #92: placed tiles with their spot, turns and dependencies, then the tiles still to place', () => {
        const tiles = fromPendingUnplaced(
            [{ tile_id: 1, tiletype: 'brewer', rowcol: 4951, orientation: 2, placements: [{ rowcol: 5149, orientations: [1] }], dependencies: [2], orientations: [2, 5] },
             { tile_id: 2, tiletype: 'carpenter', rowcol: 4852, orientation: 1, placements: [], dependencies: [], orientations: [1] }],
            [{ tile_id: 3, tiletype: 'mason', placements: [{ rowcol: 5052, orientations: [1, 4] }] }]);
        assert.deepEqual(tiles.map(t => [t.tile_id, t.rowcol]), [[1, 4951], [2, 4852], [3, null]]);
        assert.equal(nextOrientation(tiles[0]!), 5, 'turns through the orientations #92 lists');
        assert.equal(nextOrientation(tiles[1]!), null);
        assert.deepEqual(returning(tiles, 1).map(t => t.tile_id), [1, 2]);
        assert.deepEqual(tiles[0]!.spots.map(s => s.rowcol), [4951, 5149], 'its own spot, then where it could move');
    });

    it('reads #92\'s lists also when they come keyed by tile id', () => {
        const tiles = fromPendingUnplaced({ '1': { tile_id: 1, tiletype: 'brewer', rowcol: 4951, orientation: 2, placements: [], dependencies: [], orientations: [2] } } as any, []);
        assert.deepEqual(tiles.map(t => t.tile_id), [1]);
    });

    it('treats a tile listed both as placed and still to place as back in the strip', () => {
        const tiles = fromPendingUnplaced([{ tile_id: 1, tiletype: 'brewer', rowcol: 4951, orientation: 2, placements: [], dependencies: [], orientations: [2] }],
            [{ tile_id: 1, tiletype: 'brewer', placements: [] }]);
        assert.deepEqual(tiles.map(t => [t.tile_id, t.rowcol]), [[1, null]]);
    });
});
