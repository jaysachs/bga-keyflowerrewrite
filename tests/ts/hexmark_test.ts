import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import { hexPath } from '../../src/libs/hexmark';

const WHOLE = 'M25,0L75,0L100,50L75,100L25,100L0,50Z';

describe('hexPath', () => {
    it('is the whole hex with no open sides', () => {
        assert.equal(hexPath(), WHOLE);
    });

    it('leaves out the open sides, in one line when the others are next to each other', () => {
        assert.equal(hexPath([1, 2]), 'M100,50L75,100L25,100L0,50L25,0');
        assert.equal(hexPath([6]), 'M25,0L75,0L100,50L75,100L25,100L0,50');
    });

    it('makes a line for each group of sides', () => {
        assert.equal(hexPath([1, 4]), 'M75,0L100,50L75,100M25,100L0,50L25,0');
    });

    it('is whole when every side is open, so the tile keeps an outline', () => {
        assert.equal(hexPath([1, 2, 3, 4, 5, 6]), WHOLE);
    });
});
