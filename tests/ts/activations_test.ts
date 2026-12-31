import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { nextUse } from '../../src/components/activations'
import { WorkerColor } from '../../src/kfdata'

const red = (...sizes: number[]) => sizes.map(n => Array<WorkerColor>(n).fill('red'));

describe('nextUse tests', () => {
  it('takes one more than the last use, up to what is left of six', () => {
    assert.deepEqual(nextUse(red(1), false), { min: 2, max: 5, color: 'red' });
    assert.deepEqual(nextUse(red(1, 2), false), { min: 3, max: 3, color: 'red' });
  })

  it('is null when no use fits any more', () => {
    assert.equal(nextUse(red(3), false) , null);
    assert.equal(nextUse(red(1, 2, 3), false), null);
    assert.equal(nextUse(red(1, 3), false), null);
  })

  it('follows the color of the bids on a market tile', () => {
    assert.deepEqual(nextUse(red(1), false, 'blue'), { min: 2, max: 5, color: 'blue' });
  })

  it('takes any colors with boat 4b', () => {
    assert.deepEqual(nextUse(red(2), true), { min: 3, max: 4, color: null });
  })
})
