import assert from "node:assert/strict";
import { test } from "node:test";
import { PanelPositioner } from "../../src/libs/panel-positioner";

const area = { left: 8, top: 60, right: 1000, bottom: 700 };
const positioner = new PanelPositioner(area);
const tile = (left: number, top: number) => ({ left, top, right: left + 128, bottom: top + 112 });
const panel = { width: 340, height: 300 };

test('beside: at the right, tops in line', () => {
    assert.deepEqual(positioner.beside(tile(100, 200), panel), { left: 236, top: 200, side: 'right' });
});

test('at the left when the right has no room', () => {
    assert.deepEqual(positioner.beside(tile(700, 200), panel), { left: 352, top: 200, side: 'left' });
});

test('nowhere when neither side has room, or else over part of it', () => {
    const narrow = new PanelPositioner({ ...area, right: 600 });
    assert.equal(narrow.beside(tile(250, 200), panel), null);
    assert.deepEqual(narrow.besideOrOver(tile(250, 200), panel), { left: 260, top: 200 });
});

test('moved up or down to stay in the area; the top wins when it is too tall', () => {
    assert.equal(positioner.beside(tile(100, 600), panel)!.top, 400);
    assert.equal(positioner.beside(tile(100, 10), panel)!.top, 60);
    assert.equal(positioner.topWithin(200, 900), 60);
});

test('as wide as the screen: under, above, or at the bottom', () => {
    const phone = new PanelPositioner({ left: 8, top: 60, right: 367, bottom: 580 });
    assert.equal(phone.topUnderOrAbove(tile(20, 100), 200), 220);
    assert.equal(phone.topUnderOrAbove(tile(20, 400), 200), 192);
    assert.equal(phone.topUnderOrAbove(tile(20, 250), 300), 280);
});
