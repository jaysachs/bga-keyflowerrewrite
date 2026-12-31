import assert from "node:assert/strict";
import { test } from "node:test";
import { besideTile, underOrOver, within } from "../../src/libs/beside";

const area = { left: 8, top: 60, right: 1000, bottom: 700 };
const tile = (left: number, top: number) => ({ left, top, right: left + 128, bottom: top + 112 });
const panel = { width: 340, height: 300 };

test('beside a tile: at its right, in line with its top', () => {
    assert.deepEqual(besideTile(tile(100, 200), panel, area), { left: 236, top: 200, side: 'right' });
});

test('at its left when the right has no room', () => {
    assert.deepEqual(besideTile(tile(700, 200), panel, area), { left: 352, top: 200, side: 'left' });
});

test('nowhere when neither side has room', () => {
    assert.equal(besideTile(tile(250, 200), panel, { ...area, right: 600 }), null);
});

test('moved up or down to stay in the area; the top wins when it is too tall', () => {
    assert.equal(besideTile(tile(100, 600), panel, area)!.top, 400);
    assert.equal(besideTile(tile(100, 10), panel, area)!.top, 60);
    assert.equal(within(200, 900, area), 60);
});


test('on a phone: under the tile, over it, or at the bottom', () => {
    const phone = { left: 8, top: 60, right: 367, bottom: 580 };
    assert.equal(underOrOver(tile(20, 100), 200, phone), 220);
    assert.equal(underOrOver(tile(20, 400), 200, phone), 192);
    assert.equal(underOrOver(tile(20, 250), 300, phone), 280);
});
