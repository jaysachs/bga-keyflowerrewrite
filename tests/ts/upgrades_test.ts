import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import { ResourceType, VillageTile } from '../../src/kfdata';
import { applyConfirmedMoves, applyConfirmedUpgrades, resourcePayments, routesOf, UpgradePlan, UpgradeSetup } from '../../src/libs/upgrades';

const on = (...types: ResourceType[]): ResourceType[] => types;

/** Home (1) - Quarry (2) - Miner (3) - Workshop (4), in a line; Barn (5) beside Home, no road. */
function setup(over: Partial<UpgradeSetup> = {}): UpgradeSetup {
    return {
        tiles: [{ tile_id: 1, resources: on('wood') }, { tile_id: 2, resources: on('stone', 'stone') }, { tile_id: 3, resources: on('iron') },
            { tile_id: 4, resources: on('gold') }, { tile_id: 5, resources: on('wood') }],
        adjacencies: { 1: [2], 2: [1, 3], 3: [2, 4], 4: [3], 5: [] },
        upgradable: { 1: { resources: ['wood', 'stone'] }, 2: { resources: [], skill: 'pickaxe' }, 3: { resources: [], skill: 'anvil' },
            4: { resources: ['any', 'any'] }, 5: { resources: [], skill: 'any' } },
        skills: ['pickaxe'], moves: 3, upgrades: 1, ...over,
    };
}

const reach = (p: UpgradePlan, tile: number, r: ResourceType) => Object.fromEntries([...p.destinations(tile, r)].map(([to, way]) => [to, way.length - 1]));

/** Plays the plan as the server would: every move takes a resource that's there. */
function played(s: UpgradeSetup, p: UpgradePlan) {
    const at: Record<number, ResourceType[]> = Object.fromEntries(s.tiles.map(t => [t.tile_id, [...(t.resources ?? [])]]));
    const take = (tile: number, r: ResourceType) => { const i = at[tile]!.indexOf(r); assert.ok(i >= 0, `no ${r} on ${tile}`); at[tile]!.splice(i, 1); };
    p.steps().forEach(m => { assert.ok(s.adjacencies[m.from_tile_id]!.includes(m.to_tile_id)); take(m.from_tile_id, m.resource); at[m.to_tile_id]!.push(m.resource); });
    p.upgrades.forEach(u => u.payment.resources.forEach(r => take(u.tile_id, r)));
    assert.ok(p.steps().length <= s.moves && p.upgrades.length <= s.upgrades);
    return at;
}

describe('moving resources', () => {
    it('offers the tiles connected within the moves left, with how far each is', () => {
        assert.deepEqual(reach(new UpgradePlan(setup()), 1, 'wood'), { 2: 1, 3: 2, 4: 3 });
        assert.deepEqual(reach(new UpgradePlan(setup({ moves: 1 })), 2, 'stone'), { 1: 1, 3: 1 });
        assert.equal(new UpgradePlan(setup()).canMove(5, 'wood'), false, 'no road');
        assert.equal(new UpgradePlan(setup()).canMove(1, 'gold'), false, 'none there');
    });

    it('gives the moves back when a resource goes back the way it came', () => {
        const p = new UpgradePlan(setup());
        p.move(1, 'wood', 3);
        assert.equal(p.movesLeft, 1);
        assert.deepEqual(p.now(3), { iron: 1, wood: 1 });
        assert.deepEqual(reach(p, 3, 'wood'), { 1: 0, 2: 1, 4: 3 }, 'counted from where it started');
        p.move(3, 'wood', 2);
        assert.equal(p.movesLeft, 2);
        p.move(2, 'wood', 1);
        assert.equal(p.movesLeft, 3);
        assert.ok(p.isEmpty);
    });

    it('lets a moved resource go back with no moves left', () => {
        const p = new UpgradePlan(setup());
        p.move(1, 'wood', 4);
        assert.equal(p.movesLeft, 0);
        assert.equal(p.canMove(2, 'stone'), false);
        assert.equal(p.canMove(4, 'wood'), true);
    });

    it('never goes round a loop', () => {
        // 1, 2 and 3 all connect to each other, and 3 to 4
        const p = new UpgradePlan(setup({ adjacencies: { 1: [2, 3], 2: [1, 3], 3: [1, 2, 4], 4: [3], 5: [] } }));
        p.move(1, 'wood', 2);
        assert.deepEqual([...p.destinations(2, 'wood')], [[1, [1]], [3, [1, 3]], [4, [1, 3, 4]]], 'straight from 1, not by 2');
        p.move(2, 'wood', 3);
        assert.equal(p.movesLeft, 2);
        p.move(3, 'wood', 1);
        assert.ok(p.isEmpty, 'back where it started');
    });

    it('sends each route one tile at a time', () => {
        const s = setup(), p = new UpgradePlan(s);
        p.move(2, 'stone', 1);
        p.move(1, 'wood', 3);
        assert.deepEqual(p.steps(), [{ resource: 'stone', from_tile_id: 2, to_tile_id: 1 },
            { resource: 'wood', from_tile_id: 1, to_tile_id: 2 }, { resource: 'wood', from_tile_id: 2, to_tile_id: 3 }]);
        assert.deepEqual(played(s, p)[3], ['iron', 'wood']);
    });
});

describe('paying for an upgrade', () => {
    it('pays the exact kinds, or gold in their place, least gold first', () => {
        assert.deepEqual(resourcePayments(['wood', 'stone'], { wood: 1, stone: 1 }), [['wood', 'stone']]);
        assert.deepEqual(resourcePayments(['wood', 'stone'], { wood: 1, stone: 1, gold: 1 }), [['wood', 'stone'], ['wood', 'gold'], ['stone', 'gold']]);
        assert.deepEqual(resourcePayments(['wood', 'stone'], { wood: 2 }), []);
        assert.deepEqual(resourcePayments(['gold'], { wood: 2 }), [], 'nothing stands in for gold');
    });

    it('offers each mix once for "any" resources', () => {
        assert.deepEqual(resourcePayments(['any', 'any'], { stone: 2, iron: 1 }), [['stone', 'stone'], ['stone', 'iron']]);
        assert.deepEqual(resourcePayments([], {}), [[]], 'costs none');
    });

    it('uses what is on the tile once the moves are made', () => {
        const s = setup(), p = new UpgradePlan(s);
        assert.equal(p.canUpgrade(1), false, 'no stone at Home');
        p.move(2, 'stone', 1);
        assert.deepEqual(p.resourceOptions(1), [['wood', 'stone']]);
        p.upgrade(1, { resources: ['wood', 'stone'], skill: null });
        assert.deepEqual(p.now(1), { wood: 0, stone: 0 });
        assert.equal(p.canMove(1, 'stone'), false, 'paid: it can no longer go back');
        assert.equal(p.canMove(2, 'stone'), true, 'moves can follow an upgrade');
        assert.deepEqual(p.upgradableNow(), [], 'one upgrade only');
        assert.deepEqual(played(s, p)[1], []);
    });

    it('asks for a tool you have, and spends it', () => {
        const p = new UpgradePlan(setup({ upgrades: 2 }));
        assert.deepEqual(p.toolOptions(3), [], 'no anvil');
        assert.deepEqual(p.upgradableNow(), [2, 5]);
        p.upgrade(2, { resources: [], skill: 'pickaxe' });
        assert.deepEqual(p.upgradableNow(), [], 'the only tool is spent');
        assert.deepEqual(new UpgradePlan(setup({ skills: ['saw', 'anvil', 'saw'] })).toolOptions(5), ['anvil', 'saw']);
    });

    it('never plans anything the server would refuse, whatever the order', () => {
        // A small random player: same seed, same games
        let seed = 7;
        const pick = <T>(xs: T[]): T => { seed = (seed * 1103515245 + 12345) % 2147483648; return xs[Math.floor(seed / 2147483648 * xs.length)]!; };
        for (let game = 0; game < 400; game++) {
            const s = setup({ moves: pick([1, 2, 4, 6]), upgrades: 2, skills: ['pickaxe', 'anvil'] }), p = new UpgradePlan(s);
            for (let turn = 0; turn < 8; turn++) {
                const movable = s.tiles.flatMap(t => (['wood', 'stone', 'iron', 'gold'] as ResourceType[]).filter(r => p.canMove(t.tile_id, r)).map(r => [t.tile_id, r] as const));
                const ups = p.upgradableNow();
                if (ups.length && pick([true, false, false])) {
                    const t = pick(ups);
                    p.upgrade(t, { resources: pick(p.resourceOptions(t)), skill: pick(p.toolOptions(t)) });
                } else if (movable.length) {
                    const [t, r] = pick(movable);
                    p.move(t, r, pick([...p.destinations(t, r).keys()]));
                }
                const at = played(s, p);
                s.tiles.forEach(t => Object.entries(p.now(t.tile_id)).forEach(([r, n]) => assert.equal(at[t.tile_id]!.filter(x => x == r).length, n)));
            }
        }
    });
});

describe('confirmed moves and upgrades', () => {
    const village = (): VillageTile[] => setup().tiles.map(t => ({ tile_id: t.tile_id, tiletype: `t${t.tile_id}`, rowcol: 0, orientation: 1, activations: [], resources: t.resources! }));

    it('joins moves into routes again', () => {
        const p = new UpgradePlan(setup());
        p.move(1, 'wood', 3);
        p.move(2, 'stone', 1);
        assert.deepEqual(routesOf(p.steps()), p.routes);
    });

    it('changes what is on the tiles, and turns the upgraded one over', () => {
        const p = new UpgradePlan(setup()), tiles = village();
        p.move(2, 'stone', 1);
        p.upgrade(1, { resources: ['wood', 'stone'], skill: null });
        applyConfirmedMoves(tiles, p.steps());
        applyConfirmedUpgrades(tiles, p.upgrades);
        assert.deepEqual(tiles.slice(0, 2).map(t => [t.tiletype, t.resources]), [['t1_u', []], ['t2', ['stone']]]);
    });
});
