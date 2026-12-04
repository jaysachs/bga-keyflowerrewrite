import { AnimationManager } from "../bgalibs/bga-animations";
import { DockComponent } from "../components/dock";
import { MarketComponent } from "../components/market";
import { PanelsComponent } from "../components/panels";
import { TranslationComponent } from "../components/translation";
import { VillageComponent } from "../components/village";
import { Boat, KFGameDatas, KFPlayer, PlacementArgs, Skill, WonTilePlacement, Worker } from "../kfdata";
import { andList, chooseTile, fromPendingUnplaced, fromPossible, isPlaced, nextOrientation, PossiblePlacement, placementText, returnNote, returning, stillToPlace } from "../libs/placement";
import { playingPlayerId } from "../libs/players";
import { Html } from "../libs/html";
import { hexMark } from "../libs/hexmark";
import { MoreAnimations } from "../libs/more-animations";
import { panelRect } from "../libs/panel-rect";
import { BaseState } from "./base";

/**
 * Gives workers and tools to a player. Only your own stock is sent to you, so only yours changes;
 * the others' panels show no stock.
 */
function giveToStock(bga: Bga<KFPlayer, KFGameDatas>, playerId: number, workers: Worker[], skills: Skill[] = []): void {
    const village = bga.gameui.gamedatas.villages[playerId];
    if (village?.workers) {
        const have = new Set(village.workers.map(w => w.id));
        village.workers = [...village.workers, ...workers.filter(w => !have.has(w.id))];
    }
    if (village?.skills) {
        const have = new Set(village.skills.map(s => s.id));
        village.skills = [...village.skills, ...skills.filter(s => !have.has(s.id))];
    }
}

/** Where a player's workers of this color (or tools) show in their panel. */
const workersRect = (playerId: number, workers: Worker[]) =>
    panelRect(playerId, workers[0] ? `.kf_worker[data-kf-color="${workers[0].color}"]` : undefined);

/**
 * The end of the season (#68), as in the mockup, one step after the other: losing bids go back to
 * their players, tiles nobody bid on leave, won tiles go to their winners' "Won this season" strip
 * (the workers used on them to the winner), then workers come off the village tiles to their owners.
 * Each notification only sends ids: the client already has the bids, the uses and who owns what.
 */
export class EndOfSeasonState extends BaseState<any> {

    constructor(bga: Bga<KFPlayer, KFGameDatas>, animationManager: AnimationManager,
        private market: MarketComponent, private villages: VillageComponent, private panels: PanelsComponent,
        private animations: MoreAnimations) {
        super(bga, animationManager);
    }

    async notif_losingBidsReturned(args: { losing_bids: { lot_id: number, player_ids: number[] }[] }) {
        const flights: Promise<void>[] = [];
        for (const { lot_id, player_ids } of args.losing_bids) {
            for (const pid of player_ids) {
                const workers = this.market.bidWorkers(lot_id, pid);
                const el = this.market.shownBid(lot_id, pid);
                // The copy flies from where the bid is drawn; the bid itself leaves its tile at once.
                if (el) { flights.push(this.animations.flyAway(el, workersRect(pid, workers))); }
                giveToStock(this.bga, pid, workers);
                this.market.removeBid(lot_id, pid);
            }
        }
        await Promise.all(flights);
        this.panels.updatePrivateRow();
    }

    async notif_discardingUnbidLots(args: { discarded_lot_ids: number[] }) {
        // Workers used on them go to the bag: nothing to show for them but the tile leaving.
        await Promise.all(args.discarded_lot_ids.map(id => {
            const el = this.market.lotElement(id);
            return el ? this.animations.fadeOut(el) : Promise.resolve();
        }));
        args.discarded_lot_ids.forEach(id => this.market.removeLot(id));
    }

    async notif_wonTilesAwarded(args: { awarded_tiles: { lot_id: number, player_id: number }[] }) {
        // First the workers used on each tile go to its winner, and the winning bid to the bag.
        await Promise.all(args.awarded_tiles.map(async ({ lot_id, player_id }) => {
            const used = this.market.usedWorkers(lot_id);
            const uses = this.market.usesElement(lot_id);
            const bid = this.market.shownBid(lot_id, player_id);
            giveToStock(this.bga, player_id, used);
            await Promise.all([
                uses ? this.animations.flyAway(uses, workersRect(player_id, used)) : Promise.resolve(),
                bid ? this.animations.fadeOut(bid) : Promise.resolve(),
            ]);
        }));
        this.panels.updatePrivateRow();
        // Then each tile moves to its winner's strip.
        await Promise.all(args.awarded_tiles.map(async ({ lot_id, player_id }) => {
            const tiletype = this.market.tile(lot_id)?.tiletype;
            const from = document.getElementById(`kf_tile_${lot_id}`)?.getBoundingClientRect();
            this.market.removeLot(lot_id);
            if (!tiletype) { console.error(`wonTilesAwarded: no market tile ${lot_id}`); return; }
            const el = this.villages.addWonTile(player_id, { tile_id: lot_id, tiletype });
            if (el && from) { await this.animations.animateMove(el, from); }
        }));
    }

    async notif_collectActivatedWorkers(args: { tiles_with_workers: { player_id: number, tile_ids: number[] }[] }) {
        const flights: Promise<void>[] = [];
        for (const { player_id, tile_ids } of args.tiles_with_workers) {
            for (const id of tile_ids) {
                const workers = this.villages.usedWorkers(id);
                const el = this.villages.usesElement(id);
                if (el) { flights.push(this.animations.flyAway(el, workersRect(player_id, workers))); }
                giveToStock(this.bga, player_id, workers);
                this.villages.clearUses(id);
            }
        }
        await Promise.all(flights);
        this.panels.updatePrivateRow();
    }
}


type SelectBoatStateArgs = { available_boat_ids: number[] };

/**
 * Choosing a boat (#68's SelectBoat), as the bid picker does: tap a boat, then Take or Cancel in the
 * status bar. The boats you can take get an outline; the boats unfold if you'd folded them away.
 */
export class SelectBoatState extends BaseState<SelectBoatStateArgs> {

    private chosen: Boat | null = null;
    private onBoat = (boat: Boat) => this.choose(boat);

    constructor(bga: Bga<KFPlayer, KFGameDatas>, animationManager: AnimationManager,
        private dock: DockComponent, private panels: PanelsComponent, private translations: TranslationComponent,
        private animations: MoreAnimations) {
        super(bga, animationManager);
    }

    override onEnteringState(args: SelectBoatStateArgs, isCurrentPlayerActive: boolean): void {
        this.panels.showSeats(false);   // boats are chosen in another order
        if (!isCurrentPlayerActive) { return; }
        this.dock.addHandler(this.onBoat);
        this.dock.setSelectable(args.available_boat_ids ?? []);
    }

    override onLeavingState(args: any, isCurrentPlayerActive: boolean): void {
        this.panels.showSeats(true);
        this.dock.removeHandler(this.onBoat);
        this.dock.setSelectable([]);
        this.dock.setSelected(null);
        this.chosen = null;
    }

    private choose(boat: Boat): void {
        this.chosen = boat;
        this.dock.setSelected(boat.id);
        this.bga.statusBar.setTitle(_('Take ${boat}'), { boat: this.translations.tileName(boat.boattype) });
        this.bga.statusBar.removeActionButtons();
        this.bga.statusBar.addActionButton(_('Take'), () => this.bga.actions.performAction('actSelectBoat', { tile_id: boat.id }));
        this.bga.statusBar.addActionButton(_('Cancel'), () => this.cancel(), { color: 'alert', classes: 'kf_cancel' });
    }

    private cancel(): void {
        this.chosen = null;
        this.dock.setSelected(null);
        const gs = this.bga.gameui.gamedatas.gamestate as any;
        this.bga.statusBar.setTitle(gs.descriptionmyturn ?? '', gs.args);
        this.bga.statusBar.removeActionButtons();
    }

    /** A boat taken: its passengers and tools fly to the player, and it stays, empty, with them under it. */
    async notif_boatSelected(args: { player_id: number, boat_id: number, passengers: Worker[], cargo: Skill[] }) {
        const to = workersRect(args.player_id, args.passengers);
        const flights = this.dock.cargoElements(args.boat_id).map(el => this.animations.flyAway(el, to));
        giveToStock(this.bga, args.player_id, args.passengers ?? [], args.cargo ?? []);
        this.dock.takeBoat(args.boat_id, args.player_id);
        await Promise.all(flights);
        this.panels.updatePrivateRow();
    }
}

/**
 * Turn order tiles are worked out on the server, in their printed order (#81): each one's winner
 * chooses a boat next. The winning bid goes to the bag, as on the other won tiles; the tile stays.
 */
export class TurnOrderAndUnloadBoatsState extends BaseState<any> {

    constructor(bga: Bga<KFPlayer, KFGameDatas>, animationManager: AnimationManager,
        private market: MarketComponent, private panels: PanelsComponent, private animations: MoreAnimations) {
        super(bga, animationManager);
    }

    async notif_turnOrderTileWon(args: { winning_player_id: number, tile_id: number }) {
        const bid = this.market.shownBid(args.tile_id, args.winning_player_id);
        if (bid) { await this.animations.fadeOut(bid); }
        this.market.removeBid(args.tile_id, args.winning_player_id);
    }

    /**
     * A turn order tile made its winner start player, or, if none did, the token passed clockwise once
     * the boats were taken: the meeple and the turn order chips follow.
     */
    async notif_startPlayerMoved(args: { player_id: number }) {
        Object.values(this.bga.gameui.gamedatas.villages).forEach(v => v.has_start_player = v.player_id == args.player_id);
        this.panels.setStartPlayer(args.player_id);
    }
}

/**
 * Placing won tiles, the public part (#91): everyone places at once, each in their own private
 * PlaceWonTiles step; this is where players wait, before and after theirs ("Players are placing their
 * won tiles", from the server).
 */
export class ExpandVillagesState extends BaseState<any> {
}

/**
 * Placing won tiles (#73, #91), your private step, as in the mockup's "Placing tiles" step: the server
 * sends you your won tiles with where each fits, in the args and again after each of your actions, and
 * the client draws what it's told. Choose a won tile, then a spot ("Place here"); a placed tile stays
 * chosen, to turn it (only to orientations that fit), move it or return it, once the server offers those.
 * Return names every tile that goes back with it. Confirm needs every tile placed; then you're back in
 * the public step, waiting for the others.
 */
export class PlaceWonTilesState extends BaseState<any> {

    private tiles: WonTilePlacement[] = [];
    private selected: number | null = null;
    private flash = '';
    /** Tiles you've placed, as #91's tilePlaced messages say (its args only list the tiles still to place). */
    private placed: WonTilePlacement[] = [];
    /** Whether the server lets you take a placed tile back (#73's returns_with, #92); #91's first version doesn't. */
    private canReturn = false;
    /** #92 names taking a tile back "unplace"; #73 called it return. */
    private returnAction = 'actReturnTile';

    constructor(bga: Bga<KFPlayer, KFGameDatas>, animationManager: AnimationManager,
        private villages: VillageComponent, private translations: TranslationComponent) {
        super(bga, animationManager);
    }

    override onEnteringState(args: any, isCurrentPlayerActive: boolean): void {
        this.load(args);
        this.show();
    }

    override onLeavingState(args: any, isCurrentPlayerActive: boolean): void {
        this.joinVillage();
    }

    /** Your placed tiles join your village, confirmed (on placementsConfirmed, or when the step ends). */
    private joinVillage(): void {
        const me = playingPlayerId(this.bga), village = me == null ? undefined : this.bga.gameui.gamedatas.villages[me];
        if (village && this.tiles.some(isPlaced)) {
            const have = new Set(village.tiles.map(t => t.tile_id));
            const placedIds = new Set(this.tiles.filter(isPlaced).map(t => t.tile_id));
            village.tiles = [...village.tiles.map(t => placedIds.has(t.tile_id) ? { ...t, pending: false } : t),
                ...this.tiles.filter(t => isPlaced(t) && !have.has(t.tile_id)).map(t => ({
                tile_id: t.tile_id, tiletype: t.tiletype, rowcol: t.rowcol!, orientation: t.orientation ?? 1, activations: [], resources: [], pending: false }))];
            village.won_tiles = (village.won_tiles ?? []).filter(t => !placedIds.has(t.tile_id));
        }
        this.tiles = [];
        this.placed = [];
        this.selected = null;
        this.villages.setPlacement(null);
        document.getElementById('kf_wonbar')?.remove();
    }

    /** After each of your actions, the server's fresh copy (#73): replace ours, keep the chosen tile. */
    async notif_placementsUpdated(args: PlacementArgs) {
        this.flash = '';   // a message about the last attempt no longer applies
        this.load(args);
        this.show();
    }

    /**
     * A tile placed (#91, #92). #92 sends it to everyone with the placer's fresh args: yours replace ours;
     * another player's tile appears in their village, dashed until they confirm.
     */
    async notif_tilePlaced(args: any) {
        if (args.pending !== undefined) { this.placementNews(args); return; }
        const placedNow = this.tiles.find(t => !isPlaced(t) && !args.possible.some(p => p.tile_id == t.tile_id));
        if (placedNow) {
            this.placed = [...this.placed, { ...placedNow, rowcol: args.rowcol, orientation: args.orientation, spots: [] }];
            this.selected = null;   // it can't be moved or turned yet: on to the next tile
        }
        this.flash = '';
        this.load(args);
        this.show();
    }

    /** #92: a tile turned. Taking back currently comes under the same name (with `others`, and no rowcol). */
    async notif_tileRotate(args: any) { this.placementNews(args); }
    async notif_tileRotated(args: any) { this.placementNews(args); }
    async notif_tileUnplaced(args: any) { this.placementNews(args); }
    async notif_tileUnplace(args: any) { this.placementNews(args); }

    /** #92: a player confirmed their placements; their dashed outlines go. */
    async notif_placementsConfirmed(args: { player_id: number, tile_ids: number[] }) {
        if (args.player_id == playingPlayerId(this.bga)) {
            this.joinVillage();
            return;
        }
        this.villages.updatePlacements(Number(args.player_id), { confirmed: args.tile_ids });
    }

    /** One of #92's public placement messages: yours update your placing; another player's, their village. */
    private placementNews(args: any): void {
        const pid = Number(args.player_id);
        if (pid == playingPlayerId(this.bga)) {
            this.flash = '';
            this.load(args);
            if (this.tiles.length) { this.show(); }
            return;
        }
        if (args.rowcol !== undefined && args.rowcol !== null) {
            this.villages.updatePlacements(pid, { placed: { tile_id: args.tile_id, tiletype: args.tiletype, rowcol: args.rowcol, orientation: args.orientation, activations: [], resources: [] } });
        } else {
            const others = (args.others ?? []).map((o: any) => Number(o.tile_id ?? o));
            this.villages.updatePlacements(pid, { removed: [Number(args.tile_id), ...others] });
        }
    }

    /** Your won tiles: as #73 agreed (won_tiles), as #92 sends them (pending, unplaced), or as #91 did (possible). */
    private load(args: any): void {
        const data = args?._private ?? args;
        if (data?.pending !== undefined && data?.unplaced !== undefined) {
            this.tiles = fromPendingUnplaced(data.pending, data.unplaced);
            this.canReturn = true;
            this.returnAction = 'actUnplaceTile';
            this.placed = [];
        } else if (data?.won_tiles) {
            this.tiles = (data as PlacementArgs).won_tiles;
            this.canReturn = true;
        } else if (data?.possible) {
            const me = playingPlayerId(this.bga);
            const won = me == null ? [] : this.bga.gameui.gamedatas.villages[me]?.won_tiles ?? [];
            this.tiles = fromPossible(data.possible, won, this.placed);
            this.canReturn = false;
        }
        this.selected = chooseTile(this.tiles, this.selected);
    }

    private name = (t: WonTilePlacement) => this.translations.tileName(t.tiletype);

    private show(): void {
        const me = playingPlayerId(this.bga);
        if (me == null) { return; }
        this.villages.setPlacement({
            playerId: me, tiles: this.tiles, selected: this.selected, done: false, canChange: this.canReturn,
            onPickWon: id => this.choose(id),
            onPickPlaced: id => this.choose(id),
            onSpot: rowcol => this.place(rowcol),
            onTurn: id => this.turn(id),
        });
        this.showButtons();
    }

    private choose(tileId: number): void {
        this.selected = tileId;
        this.flash = '';
        this.show();
    }

    private showButtons(): void {
        this.bga.statusBar.removeActionButtons();
        const text = this.flash || placementText(this.tiles, this.selected, this.name, this.canReturn);
        const note = this.canReturn && this.selected != null ? returnNote(this.tiles, this.selected, this.name) : '';
        if (text) { this.bga.statusBar.setTitle([text, note].filter(x => x).join(' ')); }
        this.bga.statusBar.addActionButton(_('Confirm'), () => this.confirm());
        const goes = this.canReturn && this.selected != null ? returning(this.tiles, this.selected) : [];
        if (goes.length) {
            this.bga.statusBar.addActionButton(_('Return ${tiles}').replace('${tiles}', andList(goes.map(this.name))),
                () => this.giveBack(this.selected!), { color: 'alert', classes: 'kf_return' });
        }
        this.showWonBar();
    }

    /**
     * Phones, as in the mockup: your won tiles to place, as small buttons in the status bar, so you don't
     * scroll between the strip above your village and the spots. The CSS shows it on phones only.
     */
    private showWonBar(): void {
        document.getElementById('kf_wonbar')?.remove();
        if (!this.tiles.length) { return; }   // nothing won this season
        const left = this.tiles.filter(t => !isPlaced(t));
        const bar = Html.div({ id: 'kf_wonbar', classes: 'kf_wonbar', attrs: { role: 'group', 'aria-label': _('Won this season') } },
            Html.span({ classes: 'kf_wonbar_label', text: left.length ? _('Won:') : _('All placed') }),
            ...left.map(t => {
                const chosen = this.selected == t.tile_id;
                const b = Html.button({ classes: ['kf_won_pick', 'kf_selectable'], title: this.name(t),
                        attrs: { type: 'button', 'aria-pressed': chosen, 'aria-label': this.name(t) } },
                    Html.div({ classes: 'kf_tile', attrs: { 'data-kf-tile': t.tiletype, 'aria-hidden': 'true' } }),
                    hexMark(chosen));
                b.addEventListener('click', () => this.choose(t.tile_id));
                return b;
            }));
        document.getElementById('generalactions')?.append(bar);
    }

    private async place(rowcol: number): Promise<void> {
        const t = this.tiles.find(x => x.tile_id == this.selected);
        const spot = t?.spots.find(sp => sp.rowcol == rowcol);
        if (!t || !spot) { return; }
        // Moving a placed tile: back to the strip, then to its new spot (#73: no separate move)
        if (isPlaced(t)) { await this.bga.actions.performAction(this.returnAction, { tile_id: t.tile_id }); }
        await this.bga.actions.performAction('actPlaceTile', { tile_id: t.tile_id, rowcol, orientation: spot.orientations[0] });
        this.villages.focus(`kf_tile_${t.tile_id}`);
    }

    private turn(tileId: number): void {
        const t = this.tiles.find(x => x.tile_id == tileId);
        const next = t ? nextOrientation(t) : null;
        if (t && next != null) {
            this.bga.actions.performAction('actRotateTile', { tile_id: tileId, orientation: next });
        }
    }

    private giveBack(tileId: number): void {
        this.bga.actions.performAction(this.returnAction, { tile_id: tileId });
    }

    private confirm(): void {
        const left = stillToPlace(this.tiles);
        if (left.length) {
            this.flash = _('Place ${tiles} before confirming.').replace('${tiles}', andList(left.map(this.name)));
            this.selected = left[0]!.tile_id;
            this.show();
            return;
        }
        this.bga.actions.performAction('actConfirm');
    }
}
