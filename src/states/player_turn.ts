import { AnimationManager } from "../bgalibs/bga-animations";
import { MarketComponent, workerIcons } from "../components/market";
import { PanelsComponent } from "../components/panels";
import { Pieces } from "../components/pieces";
import { TranslationComponent } from "../components/translation";
import { TileRulesComponent } from "../components/tilerules";
import { VillageComponent } from "../components/village";
import { KFGameDatas, KFPlayer, MarketLot, ResourceType,SkillType, Village, VillageTile, WorkerColor } from "../kfdata";
import { Child, Html } from "../libs/html";
import { MoreAnimations } from "../libs/more-animations";
import { panelRect } from "../libs/panel-rect";
import { PendingUse } from "../components/activations";
import { ResourceMove, Upgrade, UpgradeCost } from "../libs/upgrades";
import { BaseState } from "./base";
import { MoveAndUpgrade } from "./move_upgrade";
import { playingPlayerId } from "../libs/players";

/** What the active player may bid on one market tile (PlayerTurn args, in market order). */
interface BidInfo {
    /** The market tile this is about. */
    tile_id: number;
    /** The color a bid must be, or 'any' (null, as sent now, means the same). */
    color: WorkerColor | 'any' | null;
    /** The smallest total that would be the high bid. */
    min: number;
    /** Whether the player has an outbid bid here that could be moved to another tile. */
    moveable: boolean;
    current_bid: { color: WorkerColor; num: number; workers: Worker[] } | null;
    /** Whether bids on this tile must match the current color (reflects boat4a) */
    must_match: boolean;
}

interface ActivationReward {
    upgrades?: number;
    resource_moves?: number;
    chooseable_resources?: number;
}

/** A tile the active player may use, in the market or any village (PlayerTurn args). */
interface ActivationInfo {
    tile_id: number;
    /** The tile's color so far (its bids or first use), or 'any' (null, as sent now, means the same). */
    color: WorkerColor | 'any' | null;
    /** Whether a use must be in `color` (false with boat 4b). */
    must_match: boolean;
    /** The smallest and largest number of workers for the next use. */
    min: number;
    max: number;
    skill_cost?: SkillType | 'any';
    worker_cost?: WorkerColor | 'any'; // will never be 'multi'
    reward: ActivationReward;
}

interface PlayerTurnArgs {
    // for each tile in the market, the current bidding information
    bidding_info: Record<number,BidInfo>;

    // for each tile in the market or a player's village, information on activating that tile
    activation_info: { [tileId: number]: ActivationInfo };

    // for each tile in your village, the set of neighboring tiles directly connected by roads
    tile_adjacencies: Record<number,number[]>;

    // the tiles in your village that are not yet upgraded mapped to the cost to upgrade
    upgradeable_tiles: Record<number,UpgradeCost>;
}

const BASIC_RESOURCES: ResourceType[] = ['iron', 'stone', 'wood'];
const COLORS: WorkerColor[] = ['red', 'yellow', 'blue', 'green'];
const SKILLS: SkillType[] = ['anvil', 'pickaxe', 'saw'];

/** The bid or use being chosen in the status bar. */
interface Pick {
    tileId: number;
    /** Bid on a market tile, or use a tile (in the market or a village). */
    mode: 'bid' | 'use';
    /** Whether the tile can be both bid on and used (a market tile), so the picker offers the switch. */
    both: boolean;
    color: WorkerColor | null;
    /** Workers from your stock. */
    fromStock: number;
    /** Tiles whose outbid workers move onto this bid or use. */
    moved: number[];
    /** For a use that costs any worker or any tool: what you pay with. */
    payWith: WorkerColor | SkillType | null;
    /** For a use that produces a resource of your choice. */
    resource: ResourceType | null;
    /** A use that may mix colors (boat 4b: the server sends must_match false), counted per color in mix. */
    mixing: boolean;
    mix: Partial<Record<WorkerColor, number>>;
}

/**
 * Your turn: bid on a market tile, use a tile (in the market or any village), or pass.
 * Tap a tile and the status bar asks for workers, as in the mockup: one row per color you
 * can use, where tapping the third worker takes three, and your outbid bids elsewhere as
 * extra buttons in their color's row. A market tile you could both bid on and use offers a
 * switch; a use also asks what to pay with (when it costs any worker or tool) and which
 * resource to take (Workshop). Your bid shows on the tile as you choose; Bid or Use sends it.
 */
export class PlayerTurnState extends BaseState<PlayerTurnArgs> {

    private pick: Pick | null = null;
    /** The moves and upgrades of the use you've chosen, until you confirm them with it. */
    private upgrading: MoveAndUpgrade | null = null;
    private readonly onTile = (mt: MarketLot) => this.startPick(mt.id);
    private readonly onVillageTile = (t: VillageTile) => this.startPick(t.tile_id);

    constructor(bga: Bga<KFPlayer, KFGameDatas>, animationManager: AnimationManager, private market: MarketComponent,
        private villages: VillageComponent, private translations: TranslationComponent, private panels: PanelsComponent, private tileRules: TileRulesComponent,
        private animations: MoreAnimations, private say: (text: string) => void) {
        super(bga, animationManager, { activation_info: {}, bidding_info: {}, tile_adjacencies: {}, upgradeable_tiles: {} });
        // Escape cancels the picker, as it closes dialogs; not while typing (BGA's chat), and not when a
        // dialog has already used it (it calls preventDefault)
        document.addEventListener('keydown', e => {
            const typing = (e.target as Element | null)?.closest('input, textarea, [contenteditable="true"]');
            if (e.key == 'Escape' && this.pick && !this.upgrading && !typing && !e.defaultPrevented) { e.preventDefault(); this.cancelPick(); }
        });
    }

    override onEnteringState(args: PlayerTurnArgs, isCurrentPlayerActive: boolean): void {
        if (!isCurrentPlayerActive) { return; }
        this.market.addHandler(this.onTile);
        this.villages.addHandler(this.onVillageTile);
        this.showChoices();
    }

    /** Nothing to draw (the status bar moves on by itself); handled so it's said, like the other moves (keyflower.ts). */
    async notif_playerPassed() { }

    /**
     * Workers added to a bid; moved outbid workers come with them. `moved_from` lists the tiles the
     * moved groups leave: they're taken off there here, so everything happens in this one notification.
     */
    async notif_bidMade(args: { player_id: number, marketlot_id: number, full_bid: WorkerColor[], bid_from_stock: WorkerColor[], moved_from: number[] }) {
        // Your bid is now on the tile: stop showing it as pending, or it's counted twice
        // until the turn moves on.
        if (args.player_id == playingPlayerId(this.bga)) {
            this.market.setPending(null);
        }

        // The bid flies to its tile from where a moved group was drawn, or, with workers from
        // stock only, from the player's panel. Read before the moved groups leave their tiles.
        const from = args.moved_from.map(id => this.market.bidRect(id, args.player_id)).find(r => r)
            ?? panelRect(args.player_id, `.kf_worker[data-kf-color="${args.full_bid[0]}"]`);
        args.moved_from.forEach(id => this.market.removeBid(id, args.player_id));
        this.market.addToBid(args.marketlot_id, args.player_id, args.full_bid);
        // Without any visible origin (no panel shown) the bid just appears.
        if (from) {
            await this.market.flyBid(args.marketlot_id, args.player_id, from);
        }
        // Your stock is only sent to you: take out the workers that are now on the tile.
        const village = this.bga.gameui.gamedatas.villages[args.player_id];
        if (village?.workers) {
            this.removeVillageWorkers(village, args.bid_from_stock);
            this.panels.updatePrivateRow();   // your workers' counts
        }
    }

    private removeVillageWorkers(village: Village, workersToRemove: WorkerColor[]) {
        workersToRemove.forEach(w => {
            const i = village.workers!.indexOf(w);
            if (i >= 0) {
                village.workers!.splice(i, 1);
            }
        })
    }

    /**
     * A tile used (in the market or a village): its workers become a new row on the tile, flying from
     * where they were (an outbid bid they leave, or the player's panel). `moved_from` lists the tiles the
     * moved bids leave, as in bidMade. Then what it produced leaves the tile: resources fly to the
     * destination tile (the tile itself, or Home for a market tile), workers and tools to your panel. Only
     * you see those: what another player draws is theirs to know. Its moves and upgrades come next
     * (resourcesMoved, tilesUpgraded).
     */
    async notif_tileActivated(args: {
        tile_id: number, player_id: number, workers: WorkerColor[], from_stock: WorkerColor[], moved_from: number[],
        produced: { workers: WorkerColor[], resources: ResourceType[], skills: SkillType[], upgrades: number, dest_tile_id: number | null },
        worker_pmt: WorkerColor | null, skill_pmt: SkillType | null,
    }) {
        const produced = { workers: args.produced?.workers ?? [], skills: args.produced?.skills ?? [] };

        // Read before the moved bids leave their tiles.
        const from = args.moved_from.map(id => this.market.bidRect(id, args.player_id)).find(r => r)
            ?? panelRect(args.player_id, `.kf_worker[data-kf-color="${args.workers[0]}"]`);

        args.moved_from.forEach(id => this.market.removeBid(id, args.player_id));
        const inMarket = !!this.market.tile(args.tile_id);
        // Your workers are on the tile now: no longer shown as not confirmed, or they're there twice
        if (args.player_id == playingPlayerId(this.bga)) { this.showPendingUse(null); }
        if (inMarket) { this.market.addUse(args.tile_id, args.workers); } else { this.villages.addUse(args.tile_id, args.workers); }
        if (from) {
            await (inMarket ? this.market.flyUse(args.tile_id, from) : this.villages.flyUse(args.tile_id, from));
        }
        // Your stock is only sent to you: take out the workers that are now on the tile.
        const village = this.bga.gameui.gamedatas.villages[args.player_id];
        if (village?.workers) {
            this.removeVillageWorkers(village, args.from_stock.concat(args.worker_pmt ?? []));
            if (args.skill_pmt) {
                const i = village.skills!.indexOf(args.skill_pmt);
                if (i >= 0) {
                    village.skills!.splice(i, 1);
                }
            }
            this.panels.updatePrivateRow();
        }
        const used = document.getElementById(`kf_tile_${args.tile_id}`)?.getBoundingClientRect();
        const dest = args.produced?.dest_tile_id, resources = args.produced?.resources ?? [];
        if (dest != null && resources.length) {
            await this.villages.addResources(dest, resources, dest == args.tile_id ? undefined : used);
        }
        if (village?.workers && (produced.workers.length || produced.skills.length)) {
            await this.animations.flyPieces([
                ...produced.workers.map(w => ({ el: Pieces.workerEl(w), from: used, to: panelRect(args.player_id, `.kf_worker[data-kf-color="${w}"]`) })),
                ...produced.skills.map(s => ({ el: Pieces.toolEl(s), from: used, to: panelRect(args.player_id, `.kf_icon_skill[data-kf-kind="${s}"]`) })),
            ], Pieces.FLYING);
            village.workers = [...village.workers, ...produced.workers];
            village.skills = [...(village.skills ?? []), ...produced.skills];
            this.panels.updatePrivateRow();
        }
    }

    /** The resources moved with a use like Farrier's, one tile at a time (#78). It follows tileActivated. */
    async notif_resourcesMoved(args: { player_id: number, moves: ResourceMove[] }) {
        await this.villages.showMoves(args.player_id, args.moves);
    }

    /** The tiles upgraded with it, and what was paid: resources on the tile, and a tool (yours leaves your stock). */
    async notif_tilesUpgraded(args: { player_id: number, upgrades: Upgrade[] }) {
        await this.villages.showUpgrades(args.player_id, args.upgrades);
        const village = this.bga.gameui.gamedatas.villages[args.player_id];
        if (village?.skills) {
            const left = [...village.skills];
            args.upgrades.forEach(u => { const i = left.findIndex(s => s == u.payment.skill); if (i >= 0) { left.splice(i, 1); } });
            village.skills = left;
            this.panels.updatePrivateRow();
        }
    }

    /** An outbid bid moved to another tile. For the log only: bidMade or tileActivated, which follows, moves it. */
    async notif_bidMoved(args: { player_id: number, tile_id: number }) {
    }

    override onLeavingState(args: PlayerTurnArgs, isCurrentPlayerActive: boolean): void {
        this.market.removeHandler(this.onTile);
        this.villages.removeHandler(this.onVillageTile);
        this.market.setSelectable([]);
        this.market.setSelected(null);
        this.market.setPending(null);
        this.villages.setSelectable([]);
        this.villages.setSelected(null);
        document.getElementById('page-title')?.classList.remove('kf_picking');
        this.stopUpgrading();
        this.pick = null;
    }

    /** The turn's first step: tiles you can bid on or use are highlighted, and Pass. */
    private showChoices(): void {
        this.stopUpgrading();
        this.pick = null;
        document.getElementById('page-title')?.classList.remove('kf_picking');
        this.market.setSelected(null);
        this.market.setPending(null);
        this.villages.setSelected(null);
        const marketIds = this.bga.gameui.gamedatas.market.map(mt => mt.id);
        this.market.setSelectable(marketIds.filter(id => this.colorsFor(id).length > 0 || this.usable(id)));
        this.villages.setSelectable(Object.keys(this.args.activation_info ?? []).map(Number).filter(id => this.usable(id)));
        const gs = this.bga.gameui.gamedatas.gamestate as any;
        this.bga.statusBar.setTitle(gs.descriptionmyturn ?? '', gs.args);
        this.bga.statusBar.removeActionButtons();
        this.bga.statusBar.addActionButton(_('Pass'), () => this.pass(), { color: 'secondary' });
    }

    // --- what you have ---

    /** Your village's data (with your stock and tools, sent only to you), when you play. */
    private myVillage(): Village | undefined {
        const me = playingPlayerId(this.bga);
        return me == null ? undefined : this.bga.gameui.gamedatas.villages[me];
    }

    private stock(): WorkerColor[] {
        return this.myVillage()?.workers ?? [];
    }

    private stockOf(color: WorkerColor): number {
        return this.stock().filter(w => w == color).length;
    }

    private skills(): SkillType[] {
        return this.myVillage()?.skills ?? [];
    }

    /**
     * Your outbid bids, in a color, which could move onto this tile: on other tiles to bid, and also
     * the one on this tile itself to use it (the rules allow it; the designer confirmed, see #63).
     */
    private movable(tileId: number, color: WorkerColor, action: 'bid' | 'use'): { tileId: number, num: number }[] {
        const me = playingPlayerId(this.bga);
        return this.bga.gameui.gamedatas.market
            .filter(mt => (action == 'use' || mt.id != tileId) && this.args.bidding_info[mt.id]?.moveable)
            .map(mt => ({ tileId: mt.id, workers: mt.bids.find(b => b.player_id == me)?.workers ?? [] }))
            .filter(m => m.workers.length > 0 && m.workers[0] == color)
            .map(m => ({ tileId: m.tileId, num: m.workers.length }));
    }

    /** The color your workers must have to bid on this tile, or to use it: null if you can choose, or mix them. */
    private fixedColor(tileId: number, mode: 'bid' | 'use'): WorkerColor | null {
        const bid = this.args.bidding_info[tileId], use = this.args.activation_info[tileId];
        const color = mode == 'bid' ? bid?.current_bid?.color ?? bid?.color : use?.must_match ? use.color : null;
        return color && color != 'any' ? color : null;
    }

    /** How many more workers this tile needs from you to be the high bid. */
    private needed(tileId: number): number {
        const info = this.args.bidding_info[tileId];
        return info ? info.min - (info.current_bid?.num ?? 0) : 0;
    }

    /** The colors you could bid on this tile with: allowed, and enough of them. */
    private colorsFor(tileId: number): WorkerColor[] {
        const info = this.args.bidding_info[tileId];
        if (!info) { return []; }
        const fixedColor = this.fixedColor(tileId, 'bid');
        const colors: WorkerColor[] = fixedColor ? [fixedColor] : COLORS;
        return colors.filter(c =>
            this.stockOf(c) + this.movable(tileId, c, 'bid').reduce((n, m) => n + m.num, 0) >= this.needed(tileId));
    }

    // --- using a tile ---

    /** The worker color a use's cost asks for (a fixed one, or the one chosen for "any worker"). */
    private costWorker(info: ActivationInfo, p?: Pick | null): WorkerColor | null {
        if (info.worker_cost === 'any') {
            return p?.payWith && (COLORS as string[]).includes(p.payWith) ? p.payWith as WorkerColor : null;
        }
        return info.worker_cost ?? null;
    }

    /** The tool a use's cost asks for (a fixed one, or the one chosen for "any tool"). */
    private costSkill(info: ActivationInfo, p?: Pick | null): SkillType | null {
        if (info.skill_cost === 'any') {
            return p?.payWith && (SKILLS as string[]).includes(p.payWith) ? p.payWith as SkillType : null;
        }
        return info.skill_cost ?? null;
    }

    /** Whether you have what the use costs. */
    private canPay(info: ActivationInfo): boolean {
        if (info.worker_cost == 'any') {
            return this.stock().length > 0;
        }
        if (info.skill_cost == 'any') {
            return this.skills().length > 0;
        }
        const w = this.costWorker(info), k = this.costSkill(info);
        return w ? this.stockOf(w) > 0 : k ? this.skills().some(s => s == k) : true;
    }

    /** Workers of a color you can place on a use: your stock, less one if it pays the cost. */
    private usableStock(info: ActivationInfo, color: WorkerColor, p?: Pick | null): number {
        return this.stockOf(color) - (this.costWorker(info, p) == color ? 1 : 0);
    }

    /** The colors you could use this tile with: allowed, and enough of them. */
    private useColorsFor(tileId: number): WorkerColor[] {
        const info = this.args.activation_info[tileId];
        if (!info || !this.canPay(info)) { return []; }
        const has = (c: WorkerColor) => this.usableStock(info, c) + this.movable(tileId, c, 'use').reduce((n, m) => n + m.num, 0);
        // Mixing (boat 4b): every color you have counts towards the minimum together
        if (!info.must_match) { return COLORS.filter(c => has(c) > 0); }
        const fixedColor = this.fixedColor(tileId, 'use');
        const colors = fixedColor ? [fixedColor] : COLORS;
        return colors.filter(c => has(c) >= info.min);
    }

    private usable(tileId: number): boolean {
        const info = this.args.activation_info[tileId], colors = this.useColorsFor(tileId);
        if (info && !info.must_match) {
            return colors.reduce((n, c) => n + this.usableStock(info, c) + this.movable(tileId, c, 'use').reduce((k, m) => k + m.num, 0), 0) >= info.min;
        }
        return colors.length > 0;
    }

    private needsResource(tileId: number): boolean {
        return (this.args.activation_info[tileId]?.reward.chooseable_resources ?? 0) > 0;
    }

    // --- choosing a bid or use ---

    private startPick(tileId: number): void {
        if (this.pick?.tileId == tileId) { return; }
        const inMarket = !!this.market.tile(tileId);
        const canBid = inMarket && this.colorsFor(tileId).length > 0, canUse = this.usable(tileId);
        if (!canBid && !canUse) { return; }
        this.pick = { tileId, mode: canBid ? 'bid' : 'use', both: canBid && canUse, color: null, fromStock: 0, moved: [], payWith: null, resource: null, mixing: false, mix: {} };
        this.setMode(this.pick, this.pick.mode);
        this.market.setSelected(inMarket ? tileId : null);
        this.villages.setSelected(inMarket ? null : tileId);
        this.showPick();
        // Selecting redraws the tile, which loses keyboard focus: it goes to the picker's first choice
        // instead, so a screen reader reads where you are (the switch, or the first worker)
        document.querySelector<HTMLElement>('#generalactions [role="radio"][aria-checked="true"], #generalactions .kf_pick_worker')?.focus();
    }

    /** Back from the picker to the tile it was opened from (Cancel removes the button that had focus). */
    private cancelPick(): void {
        const tileId = this.pick?.tileId;
        this.showChoices();
        if (tileId != null) {
            document.querySelector<HTMLElement>(`#kf_lot_${tileId} .kf_lot_tile, #kf_tile_${tileId}`)?.focus();
        }
    }

    /** Switches between bidding and using; the choice starts over, with the only color preselected. */
    private setMode(p: Pick, mode: 'bid' | 'use'): void {
        const colors = mode == 'bid' ? this.colorsFor(p.tileId) : this.useColorsFor(p.tileId);
        const mixing = mode == 'use' && this.args.activation_info[p.tileId]?.must_match === false;
        Object.assign(p, { mode, mixing, color: !mixing && colors.length == 1 ? colors[0]! : null, fromStock: 0, moved: [], payWith: null, resource: null, mix: {} });
    }

    private total(p: Pick): number {
        return Object.values(this.colorCounts(p)).reduce((n, k) => n + k, 0);
    }

    /** The workers a pick places, per color: from your stock, and the outbid groups it moves. */
    private colorCounts(p: Pick): Partial<Record<WorkerColor, number>> {
        const counts: Partial<Record<WorkerColor, number>> = p.mixing ? { ...p.mix } : p.color ? { [p.color]: p.fromStock } : {};
        COLORS.forEach(c => this.movable(p.tileId, c, p.mode).filter(m => p.moved.includes(m.tileId)).forEach(m => { counts[c] = (counts[c] ?? 0) + m.num; }));
        return counts;
    }

    /** "1 red, 1 yellow": the colors a pick places, for the button. */
    private countsText(p: Pick): string {
        return COLORS.filter(c => (this.colorCounts(p)[c] ?? 0) > 0).map(c => `${this.colorCounts(p)[c]} ${this.translations.color(c)}`).join(', ');
    }

    private setColor(p: Pick, color: WorkerColor): void {
        if (p.color != color) {
            p.color = color;
            p.fromStock = 0;
            p.moved = [];
        }
    }

    private showPick(): void {
        const p = this.pick!;
        const use = p.mode == 'use';
        const info = use ? this.args.activation_info[p.tileId]! : null;
        const type = this.market.tile(p.tileId)?.tiletype ?? this.villages.tile(p.tileId)!.tiletype;
        const name = this.translations.tileName(type);
        const need = use ? info!.min : this.needed(p.tileId);
        const room = use ? info!.max : Infinity;
        const total = this.total(p);
        const fixedColor = this.fixedColor(p.tileId, p.mode);
        const already = use ? 0 : this.args.bidding_info[p.tileId]?.current_bid?.num ?? 0;

        this.market.setPending(!use && p.color && total > 0 ? { tileId: p.tileId, color: p.color, num: total, movedFrom: p.moved } : null);

        // As in the mockup: the title says what this is, the rule line under it what it takes.
        this.bga.statusBar.setTitle(use ? _('Use ${tile}') : _('Bid on ${tile}'), { tile: name });
        document.getElementById('page-title')?.classList.add('kf_picking');
        // The tile's rules, one tap away while choosing (as in the mockup, beside the title)
        document.getElementById('pagemaintitletext')?.append(' ', this.tileRules.button(type));
        // Every tap redraws the picker; keyboard focus returns to the button that had it.
        const focused = (document.activeElement as HTMLElement | null)?.dataset['kfKey'];
        this.bga.statusBar.removeActionButtons();
        // The rule line: what the move takes, with the color's meeple. Pressing Bid or Use too early shows
        // what's missing here instead, in red (a live region, so it's read out).
        const ruleText = p.mixing ? (need == 1 ? _('At least 1 worker, any colors. Your boat 4b lets you mix colors here')
                : this.bga.gameui.format_string(_('At least ${n} workers, any colors. Your boat 4b lets you mix colors here'), { n: String(need) }))
            : !use && already && fixedColor ? this.bga.gameui.format_string(_('At least ${n} more ${color}'), { n: String(need), color: this.translations.color(fixedColor) })
            : fixedColor ? this.bga.gameui.format_string(_('At least ${n} ${color}'), { n: String(need), color: this.translations.color(fixedColor) })
            : this.bga.gameui.format_string(_('At least ${n} of one color'), { n: String(need) });
        const msg = Html.p({ id: 'kf_pick_msg', classes: 'kf_pick_rule', attrs: { role: 'status' } },
            ruleText, fixedColor ? Html.span({ classes: 'kf_worker', attrs: { 'data-kf-color': fixedColor, 'aria-hidden': 'true' } }) : undefined);

        const modes = p.both ? Html.div({ classes: 'kf_pick_modes', attrs: { role: 'radiogroup', 'aria-label': this.bga.gameui.format_string(_('What to do with ${tile}'), { tile: name }) } },
            ...(['bid', 'use'] as const).map(m => {
                // A radio group: one Tab stop (the chosen half), the arrow keys move between the two
                const b = Html.button({ text: m == 'bid' ? _('Bid on it') : _('Use it'), attrs: { role: 'radio', 'aria-checked': p.mode == m, tabindex: p.mode == m ? 0 : -1, 'data-kf-key': `mode:${m}` } });
                const choose = (to: 'bid' | 'use') => {
                    if (p.mode != to) { this.setMode(p, to); this.showPick(); }
                    document.querySelector<HTMLElement>(`#generalactions [data-kf-key="mode:${to}"]`)?.focus();
                };
                b.addEventListener('click', () => choose(m));
                b.addEventListener('keydown', e => {
                    if (['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown'].includes(e.key)) { e.preventDefault(); choose(m == 'bid' ? 'use' : 'bid'); }
                });
                return b;
            })) : undefined;

        const colors = use ? this.useColorsFor(p.tileId) : this.colorsFor(p.tileId);
        const rows = colors.map(color => {
            const stock = use ? this.usableStock(info!, color, p) : this.stockOf(color);
            const on = p.mixing || p.color == color;
            const fromStock = p.mixing ? p.mix[color] ?? 0 : on ? p.fromStock : 0;
            return Html.div({ classes: 'kf_pick_row', attrs: { role: 'group', 'aria-label': this.translations.color(color) } },
                ...Array.from({ length: Math.max(0, stock) }, (_x, i) => {
                    const pressed = i < fromStock;
                    // The number says what a tap takes: the third worker takes three.
                    const b = Html.button({
                            classes: ['kf_pick_worker', 'kf_pick_one', pressed ? 'kf_on' : ''],
                            attrs: { 'aria-pressed': pressed, 'aria-label': `${i + 1} ${this.translations.color(color)}`, 'data-kf-key': `${color}:${i + 1}` },
                        },
                        workerIcons(color, 1),
                        Html.span({ classes: 'kf_pick_num', text: String(i + 1), attrs: { 'aria-hidden': 'true' } }));
                    // Tapping the nth worker takes n; tapping the last one taken again takes one fewer.
                    b.addEventListener('click', () => {
                        const next = fromStock == i + 1 ? i : i + 1;
                        const others = on ? this.total(p) - fromStock : 0;
                        if (next + others > room) { this.explain(msg, this.roomText(room)); return; }
                        if (p.mixing) { p.mix[color] = next; } else { this.setColor(p, color); p.fromStock = next; }
                        this.showPick();
                    });
                    return b;
                }),
                ...this.movable(p.tileId, color, p.mode).map(m => {
                    const pressed = on && p.moved.includes(m.tileId);
                    // Your outbid bid on the tile you're using says so, rather than naming it again
                    const from = m.tileId == p.tileId ? null : this.translations.tileName(this.market.tile(m.tileId)!.tiletype);
                    const where = from ? _('Outbid on ${tile}').replace('${tile}', from) : _('Outbid here');
                    const b = Html.button({
                            classes: ['kf_pick_worker', 'kf_pick_group', pressed ? 'kf_on' : ''],
                            attrs: { 'aria-pressed': pressed, 'aria-label': `${where}, ${m.num} ${this.translations.color(color)}`, 'data-kf-key': `from:${m.tileId}` },
                        },
                        workerIcons(color, m.num),
                        Html.span({ text: where }));
                    b.addEventListener('click', () => {
                        if (!pressed && (on ? this.total(p) : 0) + m.num > room) { this.explain(msg, this.roomText(room)); return; }
                        if (!p.mixing) { this.setColor(p, color); }
                        p.moved = pressed ? p.moved.filter(id => id != m.tileId) : [...p.moved, m.tileId];
                        this.showPick();
                    });
                    return b;
                }),
            );
        });
        const choices = use ? this.choices(p, info!) : [];
        // As in the mockup: the rule line and the switch under the title, the workers beside them, the
        // buttons at the right (stacked on phones; the CSS lays it out).
        // The workers, and each choice row, are one Tab stop each, moved inside with the arrow keys
        const rowsEl = Html.div({ classes: 'kf_pick_rows', attrs: { role: 'group', 'aria-labelledby': 'kf_pick_label' } }, ...rows);
        [rowsEl, ...choices].forEach(group => this.rove(group, focused));
        const workers = Html.div({ classes: 'kf_pick_workers' },
            Html.div({ id: 'kf_pick_label', classes: 'kf_pick_label', text: _('Tap the workers to use') }),
            ...choices,
            rowsEl);
        const actionsEl = Html.div({ classes: 'kf_pick_actions' });
        const pick = Html.div({ classes: 'kf_pick' }, msg, modes, workers, actionsEl);
        document.getElementById('generalactions')!.appendChild(pick);

        // Bid or Use first and Cancel after it, as in other BGA games.
        // It's never disabled: pressed too early, it says what's missing and keeps focus.

        const missing = this.missing(p, need, total);
        if (missing) {
            const go = this.bga.statusBar.addActionButton(
                use ? _('Use') : _('Bid'),
                () => this.explain(msg, missing),
                { destination: actionsEl });
            // FIXME: this (attributes) should be supported natively by `addActionButton`.
            go.setAttribute('aria-describedby', 'kf_pick_msg');
        } else {
            this.bga.statusBar.addActionButton(
                this.buttonText(p),
                use ? () => this.actActivate() : () => this.actBid(),
                { destination: actionsEl });
        }
        // Cancel in red and set apart on the right: BGA's guidelines reserve red for cancel, undo and exit
        // ("mandatory for UX consistency"), and grey for disabled.
        this.bga.statusBar.addActionButton(_('Cancel'), () => this.cancelPick(), { color: 'alert', classes: 'kf_cancel', destination: actionsEl });

        if (focused) {
            document.querySelector<HTMLElement>(`#generalactions [data-kf-key="${focused}"]`)?.focus();
        }
    }

    // FIXME: perhaps Pick should become a class with this, and total, and other functions.
    private buttonText(p: Pick): string {
        const total = this.total(p);
        if (p.mode == 'use') {
            return p.mixing
                // FIXME: this is not a great approach (countsText() produces a comma-delited string of counts/colors)
                ? this.bga.gameui.format_string(_('Use ${countsText}'), { countsText : this.countsText(p) })
                : this.bga.gameui.format_string(_('Use ${n} ${color}'), { n: String(total), color: this.translations.color(p.color!) });
        } else {
            return p.mixing
                // FIXME: this is not a great approach (countsText() produces a comma-delited string of counts/colors)
                ? this.bga.gameui.format_string(_('Bid ${countsText}'), { countsText : this.countsText(p) })
                : this.bga.gameui.format_string(_('Bid ${n} ${color}'), { n: String(total), color: this.translations.color(p.color!) });
        }
    }

    /**
     * One Tab stop for a group of buttons (the one last used, else the first chosen, else the first);
     * the arrow keys move inside it: left and right along it, up and down to the same place in the row
     * before or after (one row per color), Home and End to its ends.
     */
    private rove(group: HTMLElement, focusedKey?: string): void {
        const items = Array.from(group.querySelectorAll<HTMLButtonElement>('button'));
        if (!items.length) { return; }
        const start = items.find(b => b.dataset['kfKey'] == focusedKey) ?? items.find(b => b.getAttribute('aria-pressed') == 'true') ?? items[0]!;
        items.forEach(b => { b.tabIndex = b == start ? 0 : -1; });
        const rows = Array.from(group.querySelectorAll<HTMLElement>('.kf_pick_row'));
        group.addEventListener('keydown', e => {
            const at = e.target as HTMLButtonElement, i = items.indexOf(at);
            if (i < 0) { return; }
            let next: HTMLButtonElement | undefined;
            if (e.key == 'ArrowRight') { next = items[i + 1]; }
            else if (e.key == 'ArrowLeft') { next = items[i - 1]; }
            else if (e.key == 'Home') { next = items[0]; }
            else if (e.key == 'End') { next = items[items.length - 1]; }
            else if (e.key == 'ArrowDown' || e.key == 'ArrowUp') {
                const r = rows.findIndex(row => row.contains(at));
                if (r < 0) { next = items[i + (e.key == 'ArrowDown' ? 1 : -1)]; }
                else {
                    const to = rows[r + (e.key == 'ArrowDown' ? 1 : -1)];
                    const col = Array.from(rows[r]!.querySelectorAll('button')).indexOf(at);
                    const there = to ? Array.from(to.querySelectorAll<HTMLButtonElement>('button')) : [];
                    next = there[Math.min(col, there.length - 1)];
                }
            }
            else { return; }
            e.preventDefault();
            if (next) { items.forEach(b => { b.tabIndex = -1; }); next.tabIndex = 0; next.focus(); }
        });
    }

    private roomText(room: number): string {
        return this.bga.gameui.format_string(_('Room for ${n} more: 6 workers at most on a tile'), { n: String(room) });
    }

    /** A use's extra choices: what to pay with (when it costs any worker or tool), and which resource to take. */
    private choices(p: Pick, info: ActivationInfo): HTMLElement[] {
        const out: HTMLElement[] = [];
        const row = (label: string, options: { key: string, value: string, content: Child[], label: string }[], chosen: string | null, set: (v: string) => void) => {
            out.push(Html.div({ classes: 'kf_pick_choice', attrs: { role: 'group', 'aria-label': label } },
                Html.span({ classes: 'kf_pick_label', text: label, attrs: { 'aria-hidden': 'true' } }),
                ...options.map(o => {
                    const b = Html.button({ classes: ['kf_pick_worker', chosen == o.value ? 'kf_on' : ''], attrs: { 'aria-pressed': chosen == o.value, 'aria-label': o.label, 'data-kf-key': o.key } }, ...o.content);
                    b.addEventListener('click', () => { set(o.value); this.showPick(); });
                    return b;
                })));
        };
        if (info.worker_cost == 'any') {
            row(_('Pay with'), COLORS.filter(c => this.stockOf(c) > 0).map(c => ({ key: `pay:${c}`, value: c, content: [workerIcons(c, 1)], label: this.bga.gameui.format_string(_('Pay with 1 ${color}'), { color: this.translations.color(c) }) })),
                p.payWith, v => { p.payWith = v as WorkerColor; if (p.color == v && p.fromStock > this.usableStock(info, v as WorkerColor, p)) { p.fromStock = this.usableStock(info, v as WorkerColor, p); } });
        }
        if (info.skill_cost == 'any') {
            row(_('Pay with'), SKILLS.filter(k => this.skills().some(s => s == k)).map(k => ({ key: `pay:${k}`, value: k, content: [Html.span({ classes: 'kf_icon_skill', attrs: { 'data-kf-kind': k } }), this.translations.skill(k)], label: this.bga.gameui.format_string(_('Pay with 1 ${tool}'), { tool: this.translations.skill(k) }) })),
                p.payWith, v => { p.payWith = v as SkillType; });
        }
        if (this.needsResource(p.tileId)) {
            row(_('Take'), BASIC_RESOURCES.map(r => ({ key: `res:${r}`, value: r, content: [Html.span({ classes: 'kf_icon_resource', attrs: { 'data-kf-kind': r, 'aria-hidden': 'true' } }), this.translations.resource(r)], label: this.bga.gameui.format_string(_('Take 1 ${resource}'), { resource: this.translations.resource(r) }) })),
                p.resource, v => { p.resource = v as ResourceType; });
        }
        return out;
    }

    /** What the bid or use still needs, or null when it can be sent. */
    private missing(p: Pick, need: number, total: number): string | null {
        if (p.mode == 'use') {
            const info = this.args.activation_info[p.tileId]!;
            if ((info.worker_cost == 'any' || info.skill_cost == 'any') && !p.payWith) { return _('Choose what to pay with'); }
            if (this.needsResource(p.tileId) && !p.resource) { return _('Choose a resource to take'); }
        }
        if (p.mixing) {
            return total >= need ? null : total > 0 ? this.bga.gameui.format_string(_('Choose ${n} more'), { n: String(need - total) })
                : need == 1 ? _('Choose a worker') : this.bga.gameui.format_string(_('Choose at least ${n} workers'), { n: String(need) });
        }
        if (p.color && total >= need) { return null; }
        if (p.color && total > 0) {
            return this.bga.gameui.format_string(_('Choose ${n} more ${color}'), { n: String(need - total), color: this.translations.color(p.color) });
        }
        const color = p.color ?? this.fixedColor(p.tileId, p.mode);
        return color
            ? this.bga.gameui.format_string(_('Choose at least ${n} ${color}'), { n: String(need), color: this.translations.color(color) })
            : need == 1 ? _('Choose a worker')
            : this.bga.gameui.format_string(_('Choose at least ${n} workers of one color'), { n: String(need) });
    }

    private explain(msg: HTMLElement, text: string): void {
        // Cleared first, so pressing again reads it out again; the rule line turns red until the next tap.
        msg.textContent = '';
        msg.classList.add('kf_pick_error');
        setTimeout(() => { msg.textContent = text; }, 30);   // not requestAnimationFrame: it waits for the next frame, which a tab in the background never draws
    }

    /**
     * Pass, Bid and Use replace the status bar's buttons, so the keyboard would drop to the top of the
     * page: once the server has taken the action, it goes to the tile you bid on or used (with its new
     * bids in its name), or after a pass to the market's heading. If the server refuses, it stays put.
     */
    private async pass(): Promise<void> {
        await this.bga.actions.performAction('actPass');
        document.getElementById('kf_market_title')?.focus({ preventScroll: true });
    }

    private setFocus(p: Pick) {
        document.querySelector<HTMLElement>(`#kf_lot_${p.tileId} .kf_lot_tile, #kf_tile_${p.tileId}`)?.focus({ preventScroll: true });
    }

    /** A use that lets you move and upgrade goes on to that, before anything is sent. */
    private startUpgrading(p: Pick): boolean {
        const { tile_adjacencies: adjacencies, upgradeable_tiles: upgradable } = this.args;
        const info = this.args.activation_info[p.tileId]!, village = this.myVillage();
        if (!info.reward.upgrades || !village) { return false; }
        this.market.setSelectable([]);
        this.villages.removeHandler(this.onVillageTile);
        document.getElementById('page-title')?.classList.remove('kf_picking');
        // The tile you use shows its workers instead of the outline of a choice: it may not be one to upgrade
        const tile = this.market.tile(p.tileId) ?? this.villages.tile(p.tileId)!, counts = this.colorCounts(p);
        this.market.setSelected(null);
        this.villages.setSelected(null);
        this.showPendingUse({ tileId: p.tileId, workers: COLORS.flatMap(c => Array<WorkerColor>(counts[c] ?? 0).fill(c)) });
        this.upgrading = new MoveAndUpgrade(this.bga, this.villages, this.translations, this.tileRules, this.say, {
            playerId: village.player_id,
            name: this.translations.tileName(tile.tiletype),
            setup: { tiles: village.tiles.map(t => ({ tile_id: t.tile_id, resources: [...t.resources] })), adjacencies, upgradable, skills: this.skills(), moves: info.reward.resource_moves ?? 0, upgrades: info.reward.upgrades },
            confirm: (moves, upgrades) => this.activate(p, { moves: JSON.stringify(moves), upgrades: JSON.stringify(upgrades) }),
            restart: () => this.cancelPick(),
        });
        return true;
    }

    private stopUpgrading(): void {
        if (!this.upgrading) { return; }
        this.upgrading.stop();
        this.upgrading = null;
        this.showPendingUse(null);
        this.villages.addHandler(this.onVillageTile);
    }

    private showPendingUse(use: PendingUse | null): void {
        this.market.setPendingUse(use);
        this.villages.setPendingUse(use);
    }


    private async actBid(): Promise<void> {
        const p = this.pick;
        if (!p) { console.log("no pick?"); return; }
        await this.bga.actions.performAction('actBid', {
                market_tile_id: p.tileId,
                moved_bid_ids: p.moved,
                num_workers_from_stock: p.fromStock,
                color: this.pick!.color!,
            });
        this.setFocus(p);
    }

    private async actActivate(): Promise<void> {
        const p = this.pick;
        if (!p) { console.log("no pick?"); return; }
        if (this.startUpgrading(p)) { return; }
        await this.activate(p);
    }

    /** Sends the use; after moving and upgrading, with the moves and upgrades. */
    private async activate(p: Pick, more: Record<string, string> = {}): Promise<void> {
        // A use: workers per color (the server takes several colors for boat 4b), what pays the cost, and the resource taken.
        const info = this.args.activation_info[p.tileId]!;
        let fromStock : WorkerColor[] = [];
        // From your stock only: the moved groups' workers come with moved_bid_ids
        if (p.mixing) {
            COLORS.forEach(c => {
                fromStock.push(... Array(p.mix[c] ?? 0).fill(c));
            });
        } else {
            fromStock = Array(p.fromStock).fill(p.color);
        }
        await this.bga.actions.performAction('actActivate', {
            tile_id: p.tileId,
            moved_bid_ids: p.moved,
            worker_pmt: this.costWorker(info, p),
            skill_pmt: this.costSkill(info, p),
            resource_type_reward: p.resource,
            from_stock: JSON.stringify(fromStock),
            ...more,
        });
        this.setFocus(p);
    }
}
