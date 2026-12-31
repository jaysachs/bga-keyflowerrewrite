import assert from "node:assert/strict";
import { test } from "node:test";
import { isInView } from "../../src/libs/panel-rect";

const phone = { width: 390, height: 660 };
const box = (left: number, top: number, size = 24) => ({ left, top, right: left + size, bottom: top + size });
const bar = { left: 0, right: 390, top: 0, bottom: 60 };

test('in view: all of it inside the window', () => {
    assert.equal(isInView(box(20, 300), phone, bar), true);
    assert.equal(isInView(box(20, 300), phone), true);
});

test('not in view: above, below or beside the window, or cut by its edge', () => {
    assert.equal(isInView(box(20, -900), phone, bar), false);
    assert.equal(isInView(box(20, 650), phone, bar), false);
    assert.equal(isInView(box(380, 300), phone, bar), false);
    assert.equal(isInView(box(-10, 300), phone, bar), false);
});

test('not in view behind the status bar, but in view above it, as the panels are at the top of the page', () => {
    assert.equal(isInView(box(20, 40), phone, bar), false);
    assert.equal(isInView(box(20, 40), phone, { left: 0, right: 390, top: 300, bottom: 360 }), true);
});
