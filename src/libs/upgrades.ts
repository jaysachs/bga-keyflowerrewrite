import { ResourceType, SkillType, TileType, VillageTile } from "../kfdata";
import { RESOURCE_ORDER } from "./resources";

/**
 * Moving resources and upgrading (#78), the parts that need no page: what a use like Farrier's lets you
 * do, kept here until you confirm, when everything goes to the server in one action. Which tiles connect,
 * which can still be upgraded and for what come from the server.
 */

/** What upgrading a tile costs: resources on the tile itself, and a tool from your hand. */
export interface UpgradeCost {
    resources: (ResourceType | 'any')[];
    skill?: SkillType | 'any' | null;
}

/** What you pay it with: kinds you have, never 'any'. */
export interface UpgradePayment {
    resources: ResourceType[];
    skill: SkillType | null;
}

/** An upgrade, as the server takes it. */
export interface UpgradeRequest {
    tile_id: number;
    payment: UpgradePayment;
}

/** A resource moved to the next tile along a road, as the server takes it: each one uses a move. */
export interface ResourceMove {
    resource: ResourceType;
    from_tile_id: number;
    to_tile_id: number;
}

/** A resource's way this turn, from where it started, through every tile it crosses. */
export class ResourceRoute {
    public constructor(public readonly resource: ResourceType, public readonly path: readonly number[]) {}

    public get start(): number { return this.path[0]!; }
    /** Where the resource is now. */
    public get end(): number { return this.path[this.path.length - 1]!; }
    /** How many moves it takes. */
    public get cost(): number { return this.path.length - 1; }

    /** Its moves for the server, one tile at a time. */
    public moves(): ResourceMove[] {
        return this.path.slice(1).map((to, i) => ({ resource: this.resource, from_tile_id: this.path[i]!, to_tile_id: to }));
    }
}

/** How many of each resource. */
export type ResourceCounts = Partial<Record<ResourceType, number>>;

/** A tile's upgraded side, as the server names it (TileType::flip): home1's is home1_u. */
export const upgradedType = (tiletype: TileType): TileType => `${tiletype}_u`;

/**
 * Each way to pay for these resources with what's there, once per mix. Gold can stand in for any
 * resource (rulebook, page 1), so a mix with less gold comes first.
 */
export function resourcePayments(needed: (ResourceType | 'any')[], here: ResourceCounts): ResourceType[][] {
    const found = new Map<string, ResourceType[]>();
    const walk = (i: number, left: ResourceCounts, paid: ResourceType[]) => {
        if (i == needed.length) {
            const mix = RESOURCE_ORDER.flatMap(r => paid.filter(p => p == r));
            found.set(mix.join(), mix);
            return;
        }
        const need = needed[i]!;
        for (const r of RESOURCE_ORDER) {
            if ((left[r] ?? 0) > 0 && (need == 'any' || r == need || r == 'gold')) {
                walk(i + 1, { ...left, [r]: left[r]! - 1 }, [...paid, r]);
            }
        }
    };
    walk(0, here, []);
    const gold = (mix: ResourceType[]) => mix.filter(r => r == 'gold').length;
    return [...found.values()].sort((a, b) => gold(a) - gold(b));
}

export interface UpgradeSetup {
    /** Your village's tiles, with what was on them when the turn started (a copy: the plan counts from there). */
    tiles: { tile_id: number, resources?: ResourceType[] }[];
    /** For each tile, those a resource can go to in one move. */
    adjacencies: Record<number, number[]>;
    /** Your tiles that aren't upgraded yet, with what each costs. */
    upgradable: Record<number, UpgradeCost>;
    /** Your tools. */
    skills: SkillType[];
    /** What the tile you're using gives. */
    moves: number;
    upgrades: number;
}

/** This turn's moves and upgrades, not confirmed. */
export class UpgradePlan {
    public readonly routes: ResourceRoute[] = [];
    public readonly upgrades: UpgradeRequest[] = [];

    public constructor(private readonly setup: UpgradeSetup) {}

    public get movesLeft(): number { return this.setup.moves - this.routes.reduce((n, r) => n + r.cost, 0); }
    public get upgradesLeft(): number { return this.setup.upgrades - this.upgrades.length; }
    public get isEmpty(): boolean { return !this.routes.length && !this.upgrades.length; }

    /** What was on a tile when the turn started. */
    public before(tileId: number): ResourceCounts {
        const counts: ResourceCounts = {};
        this.setup.tiles.find(t => t.tile_id == tileId)?.resources?.forEach(r => { counts[r] = (counts[r] ?? 0) + 1; });
        return counts;
    }

    /** What's on a tile with this turn's moves and upgrades. */
    public now(tileId: number): ResourceCounts {
        const counts = this.before(tileId);
        const add = (r: ResourceType, n: number) => { counts[r] = (counts[r] ?? 0) + n; };
        this.routes.forEach(route => {
            if (route.start == tileId) { add(route.resource, -1); }
            if (route.end == tileId) { add(route.resource, 1); }
        });
        this.upgrades.filter(u => u.tile_id == tileId).forEach(u => u.payment.resources.forEach(r => add(r, -1)));
        return counts;
    }

    /** The route that brought a resource like this one here, the last if there are several. */
    public arrival(tileId: number, resource: ResourceType): ResourceRoute | undefined {
        return [...this.routes].reverse().find(r => r.resource == resource && r.end == tileId);
    }

    /** Whether a resource here can go somewhere: on with the moves left, or back the way it came. */
    public canMove(tileId: number, resource: ResourceType): boolean {
        return (this.now(tileId)[resource] ?? 0) > 0 && this.destinations(tileId, resource).size > 0;
    }

    /**
     * Where a resource can go, with its whole way there. One that moved this turn continues its route:
     * going back along it gives those moves back, so the moves count from where it started. The shortest
     * way from any tile it has crossed is offered, so it never retraces a step or goes round a loop.
     */
    public destinations(tileId: number, resource: ResourceType): Map<number, number[]> {
        const so = this.arrival(tileId, resource), path = so?.path ?? [tileId], budget = this.movesLeft + (so?.cost ?? 0);
        const found = new Map<number, number[]>();
        const offer = (to: number, way: number[]) => {
            if (to != tileId && way.length - 1 <= budget && way.length < (found.get(to)?.length ?? Infinity)) { found.set(to, way); }
        };
        path.forEach((id, k) => {
            const sofar = path.slice(0, k + 1);
            offer(id, sofar);
            this.ways(id, budget).forEach((way, to) => offer(to, [...sofar, ...way.slice(1)]));
        });
        return found;
    }

    /** The shortest way from a tile to each one it connects to, within this many moves. */
    private ways(from: number, moves: number): Map<number, number[]> {
        const ways = new Map([[from, [from]]]);
        for (const [id, way] of ways) {   // a Map's loop takes in what's added on the way
            if (way.length > moves) { continue; }
            (this.setup.adjacencies[id] ?? []).filter(n => !ways.has(n)).forEach(n => ways.set(n, [...way, n]));
        }
        ways.delete(from);
        return ways;
    }

    /** Moves a resource to one of its destinations; back where it started, its route is gone. */
    public move(tileId: number, resource: ResourceType, to: number): void {
        const path = this.destinations(tileId, resource).get(to), so = this.arrival(tileId, resource);
        if (!path) { throw new Error(`no way from ${tileId} to ${to} for ${resource}`); }
        if (so) { this.routes.splice(this.routes.indexOf(so), 1); }
        if (path.length > 1) { this.routes.push(new ResourceRoute(resource, path)); }
    }

    /** The tools you could pay an upgrade with: none needed ([null]), or the kinds that would do. */
    public toolOptions(tileId: number): (SkillType | null)[] {
        const skill = this.setup.upgradable[tileId]?.skill;
        if (!skill) { return [null]; }
        const left = [...this.setup.skills];
        this.upgrades.forEach(u => { const i = left.indexOf(u.payment.skill as SkillType); if (i >= 0) { left.splice(i, 1); } });
        return [...new Set(left)].filter(s => skill == 'any' || s == skill).sort();
    }

    /** The mixes of resources on the tile that would pay for its upgrade ([[]] when it costs none). */
    public resourceOptions(tileId: number): ResourceType[][] {
        return resourcePayments(this.setup.upgradable[tileId]?.resources ?? [], this.now(tileId));
    }

    public isUpgraded(tileId: number): boolean {
        return this.upgrades.some(u => u.tile_id == tileId);
    }

    public canUpgrade(tileId: number): boolean {
        return !!this.setup.upgradable[tileId] && !this.isUpgraded(tileId) && this.upgradesLeft > 0
            && this.toolOptions(tileId).length > 0 && this.resourceOptions(tileId).length > 0;
    }

    /** The tiles you could upgrade now. */
    public upgradableNow(): number[] {
        return this.setup.tiles.map(t => t.tile_id).filter(id => this.canUpgrade(id));
    }

    public upgrade(tileId: number, payment: UpgradePayment): void {
        if (!this.canUpgrade(tileId)) { throw new Error(`can't upgrade ${tileId}`); }
        this.upgrades.push({ tile_id: tileId, payment });
    }

    /** Whether you could still move something, to say so before you confirm. */
    public canStillMove(): boolean {
        return this.movesLeft > 0 && this.setup.tiles.some(t => (this.setup.adjacencies[t.tile_id] ?? []).length > 0
            && Object.values(this.now(t.tile_id)).some(n => n > 0));
    }

    /**
     * The moves for the server, one tile at a time. They all come before the upgrades: an upgrade only
     * uses what's still on its tile at the end, so that order never leaves one short.
     */
    public steps(): ResourceMove[] {
        return this.routes.flatMap(r => r.moves());
    }
}

/** Moves as the server reports them, back into routes: a move that takes on the last one's resource continues it. */
export function routesOf(moves: ResourceMove[]): ResourceRoute[] {
    const out: ResourceRoute[] = [];
    for (const m of moves) {
        const last = out[out.length - 1];
        if (last && last.resource == m.resource && last.end == m.from_tile_id) { out[out.length - 1] = new ResourceRoute(m.resource, [...last.path, m.to_tile_id]); }
        else { out.push(new ResourceRoute(m.resource, [m.from_tile_id, m.to_tile_id])); }
    }
    return out;
}

/** Takes a resource off a tile; false, and an error in the console, if it isn't there. */
function takeResourceOffTile(tiles: VillageTile[], tileId: number, resource: ResourceType): boolean {
    const t = tiles.find(x => x.tile_id == tileId), i = t?.resources.indexOf(resource) ?? -1;
    if (!t || i < 0) { console.error(`upgrades: no ${resource} on tile ${tileId}`); return false; }
    t.resources = t.resources.filter((_r, k) => k != i);
    return true;
}

/** Makes confirmed moves in a village's tiles (the game data the village is drawn from). */
export function applyConfirmedMoves(tiles: VillageTile[], moves: ResourceMove[]): void {
    moves.forEach(m => {
        const to = tiles.find(t => t.tile_id == m.to_tile_id);
        if (to && takeResourceOffTile(tiles, m.from_tile_id, m.resource)) { to.resources = [...to.resources, m.resource]; }
    });
}

/** Makes confirmed upgrades in a village's tiles: what was paid leaves them, and they turn over. */
export function applyConfirmedUpgrades(tiles: VillageTile[], upgrades: UpgradeRequest[]): void {
    upgrades.forEach(u => {
        u.payment.resources.forEach(r => takeResourceOffTile(tiles, u.tile_id, r));
        const t = tiles.find(x => x.tile_id == u.tile_id);
        if (t) { t.tiletype = upgradedType(t.tiletype); }
    });
}
