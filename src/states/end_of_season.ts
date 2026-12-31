import { AnimationManager } from "../bgalibs/bga-animations";
import { DockComponent } from "../components/dock";
import { MarketComponent } from "../components/market";
import { PanelsComponent } from "../components/panels";
import { Pieces } from "../components/pieces";
import { TranslationComponent } from "../components/translation";
import { VillageComponent } from "../components/village";
import { WordsComponent } from "../components/words";
import { Boat, KFGameDatas, KFPlayer, SkillType, WonTilePlacement, WorkerColor } from "../kfdata";
import { andList, chooseTile, isPlaced, nextOrientation, PlacementsConfirmedNotif, placementText, PlaceWonTilesArgs, returnNote, returning, stillToPlace, TilePlacedNotif, TileReturnedNotif } from "../libs/placement";
import { playingPlayerId } from "../libs/players";
import { Html } from "../libs/html";
import { hexMark } from "../libs/hexmark";
import { MoreAnimations } from "../libs/more-animations";
import { isOnScreen, panelRect } from "../libs/panel-rect";
import { BaseState } from "./base";

/**
 * Gives workers and tools to a player. Only your own stock is sent to you, so only yours changes;
 * the others' panels show no stock.
 */
function giveToStock(bga: Bga<KFPlayer, KFGameDatas>, playerId: number, workers: WorkerColor[], skills: SkillType[] = []): void {
    const village = bga.gameui.gamedatas.villages[playerId];
    if (village?.workers) {
        village.workers = [...village.workers, ...workers];
    }
    if (village?.skills) {
        village.skills = [...village.skills, ...skills];
    }
}

/** Boats 1a and 1b: how long their message stays at least, and how long the workers wait on the boat before they fly. */
const READ_MS = 2500, HOLD_MS = 500;

/** Where a player's workers of this color (or tools) show in their panel. */
const workersRect = (playerId: number, workers: WorkerColor[]) =>
    panelRect(playerId, workers[0] ? `.kf_worker[data-kf-color="${workers[0]}"]` : undefined);

/**
 * The end of the season (#68), as in the mockup, one step after the other: losing bids go back to
 * their players, tiles nobody bid on leave, won tiles go to their winners' "Won this season" strip
 * (the workers used on them to the winner), then workers come off the village tiles to their owners.
 * Each notification only sends ids: the client already has the bids, the uses and who owns what.
 */
export class EndOfSeasonState extends BaseState<{}> {

    constructor(bga: Bga<KFPlayer, KFGameDatas>, animationManager: AnimationManager,
        private market: MarketComponent, private villages: VillageComponent, private panels: PanelsComponent,
        private animations: MoreAnimations) {
        super(bga, animationManager, {});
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
            const leaving = Pieces.workersToPanel(uses, player_id);
            if (uses) { uses.style.visibility = 'hidden'; }   // they leave the tile
            const bid = this.market.shownBid(lot_id, player_id);
            giveToStock(this.bga, player_id, used);
            await Promise.all([
                this.animations.flyPieces(leaving, Pieces.FLYING),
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
                flights.push(this.animations.flyPieces(Pieces.workersToPanel(this.villages.usesElement(id), player_id), Pieces.FLYING));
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

    private onBoat = (boat: Boat) => this.choose(boat);

    constructor(bga: Bga<KFPlayer, KFGameDatas>, animationManager: AnimationManager,
        private dock: DockComponent, private panels: PanelsComponent, private translations: TranslationComponent,
        private animations: MoreAnimations) {
        super(bga, animationManager, { available_boat_ids: [] });
    }

    override onEnteringState(args: SelectBoatStateArgs, isCurrentPlayerActive: boolean): void {
        this.panels.showSeats(false);   // boats are chosen in another order
        if (!isCurrentPlayerActive) { return; }
        this.dock.addHandler(this.onBoat);
        this.dock.setSelectable(args.available_boat_ids);
    }

    override onLeavingState(args: any, isCurrentPlayerActive: boolean): void {
        this.panels.showSeats(true);
        this.dock.removeHandler(this.onBoat);
        this.dock.setSelectable([]);
        this.dock.setSelected(null);
    }

    private choose(boat: Boat): void {
        this.dock.setSelected(boat.id);
        this.bga.statusBar.setTitle(_('Take ${boat}'), { boat: this.translations.tileName(boat.boattype) });
        this.bga.statusBar.removeActionButtons();
        this.bga.statusBar.addActionButton(_('Take'), () => this.bga.actions.performAction('actSelectBoat', { tile_id: boat.id }));
        this.bga.statusBar.addActionButton(_('Cancel'), () => this.cancel(), { color: 'alert', classes: 'kf_cancel' });
    }

    private cancel(): void {
        this.dock.setSelected(null);
        const gs = this.bga.gameui.gamedatas.gamestate as any;
        this.bga.statusBar.setTitle(gs.descriptionmyturn ?? '', gs.args);
        this.bga.statusBar.removeActionButtons();
    }

    /** A boat taken: its passengers and tools fly to the player, and it stays, empty, with them under it. */
    async notif_boatSelected(args: { player_id: number, boat_id: number, passengers: WorkerColor[], cargo: SkillType[] }) {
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
export class TurnOrderAndUnloadBoatsState extends BaseState<{}> {

    constructor(bga: Bga<KFPlayer, KFGameDatas>, animationManager: AnimationManager,
        private market: MarketComponent, private villages: VillageComponent, private panels: PanelsComponent,
        private words: WordsComponent, private animations: MoreAnimations) {
        super(bga, animationManager, {});
    }

    async notif_turnOrderTileWon(args: { winning_player_id: number, tile_id: number }) {
        const bid = this.market.shownBid(args.tile_id, args.winning_player_id);
        if (bid) { await this.animations.fadeOut(bid); }
        this.market.removeBid(args.tile_id, args.winning_player_id);
    }

    /**
     * Boats 1a and 1b, in a village, give their owner extra workers. The status bar says so, as it's always in
     * view. If the boat is on screen, they also fly from the ones printed on it to their owner. Boat 1a's come
     * from the bag, so the others get 'any' instead of their colors.
     */
    async notif_boatUnloaded(args: { player_id: number, boat_id: number, passengers: (WorkerColor | 'any')[] }) {
        const boat = this.villages.tile(args.boat_id), workers = args.passengers;
        if (!workers.length) { return; }   // none left to give
        this.bga.statusBar.setTitle(_('${player_name} gets ${workers} from ${tile}'), {
            player_name: this.bga.players.getFormattedPlayerName(args.player_id),
            workers: this.words.workers(workers),
            tile: boat ? this.villages.tileName(boat) : '',
        });
        const read = this.animations.timeToRead(READ_MS);
        // The message can take another line, which moves the page: measured once that's done
        await this.animations.timeToRead(100);
        const from = this.villages.passengerRects(args.boat_id, workers.length);
        if (from.every(isOnScreen)) {
            await this.animations.flyPieces(Pieces.passengersToPlayer(workers, from, args.player_id), Pieces.FLYING, HOLD_MS);
        }
        giveToStock(this.bga, args.player_id, workers.filter(w => w != 'any'));
        this.panels.updatePrivateRow();
        await read;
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
 * Placing won tiles (#73, #92), your private step, as in the mockup's "Placing tiles" step: the server
 * sends you your won tiles with where each fits, in the args and again with each of your placement
 * messages, and the client draws what it's told. Choose a won tile, then a spot ("Place here"); a placed
 * tile stays chosen, to turn it (only to orientations that fit) or return it. Return names every tile that
 * goes back with it, and the returned tile stays chosen, so placing it again moves it. Confirm needs every tile placed; then you're back in the public step,
 * waiting for the others.
 */
export class PlaceWonTilesState extends BaseState<PlaceWonTilesArgs> {

    private wonPlacements: WonTilePlacement[] = [];
    private selected: number | null = null;
    private flash = '';
    /**
     * Where the keyboard goes once the server's answer is drawn: a tile just placed (to turn or return it),
     * or a tile just returned, still chosen in your strip (to place it again).
     */
    private refocus: { tileId: number, placed: boolean } | null = null;

    constructor(bga: Bga<KFPlayer, KFGameDatas>, animationManager: AnimationManager,
        private villages: VillageComponent, private translations: TranslationComponent) {
        super(bga, animationManager, { tiles: [], player_id: 0 });
    }

    override onEnteringState(args: PlaceWonTilesArgs, isCurrentPlayerActive: boolean): void {
        this.setWonPlacements(args);
        this.renderWonPlacements();
    }

    override onLeavingState(args: PlaceWonTilesArgs, isCurrentPlayerActive: boolean): void {
        this.finish();
    }

    /** Your placed tiles join your village, confirmed (on placementsConfirmed, or when the step ends). */
    private finish(): void {
        const me = playingPlayerId(this.bga);
        if (me != null) { this.villages.endPlacement(me, this.wonPlacements.filter(isPlaced)); }
        this.wonPlacements = [];
        this.selected = null;
        document.getElementById('kf_wonbar')?.remove();
    }

    /**
     * #92's placement messages go to everyone, with the placer's fresh args: yours replace ours; another
     * player's tile appears, turns or goes back in their village (dashed until they confirm). A take-back
     * lists in `others` the tiles that go back with it.
     */
    async notif_tilePlaced(args: TilePlacedNotif) { return this.placed(args); }
    async notif_tileRotate(args: TilePlacedNotif) { return this.placed(args); }

    async notif_tileReturned(args: TileReturnedNotif) {
        if (this.updatePlacementsIfMine(args)) { return; }
        return this.villages.showReturned(args.player_id, [args.tile_id, ...args.others.map(o => o.tile_id)]);
    }

    /** #92: a player confirmed their placements; their dashed outlines go. */
    async notif_placementsConfirmed(args: PlacementsConfirmedNotif) {
        if (args.player_id == playingPlayerId(this.bga)) {
            this.finish();
            return;
        }
        return this.villages.showConfirmed(args.player_id, args.tile_ids);
    }

    private placed(args: TilePlacedNotif) {
        if (this.updatePlacementsIfMine(args)) { return Promise.resolve(); }
        return this.villages.showPlaced(args.player_id, { tile_id: args.tile_id, tiletype: args.tiletype, rowcol: args.rowcol, orientation: args.orientation, activations: [], resources: [] });
    }

    /** A placement message about your own tiles: its args replace ours. False if it's another player's. */
    private updatePlacementsIfMine(args: PlaceWonTilesArgs): boolean {
        if (args.player_id != playingPlayerId(this.bga)) { return false; }
        this.flash = ''; // a message about the last attempt no longer applies
        this.setWonPlacements(args);
        if (this.wonPlacements.length) { this.renderWonPlacements(); }
        if (this.refocus) { this.focusTile(this.refocus.tileId, this.refocus.placed); }
        return true;
    }

    /** Your won tiles from the server's args; keeps the chosen one if it's still there. */
    private setWonPlacements(args: PlaceWonTilesArgs): void {
        this.wonPlacements = args.tiles;
        this.selected = chooseTile(this.wonPlacements, this.selected);
    }

    private name = (wtp: WonTilePlacement) => this.translations.tileName(wtp.tiletype);

    /** Draws your won tiles over your village, the status bar's buttons and, on phones, the won tiles bar. */
    private renderWonPlacements(): void {
        const me = playingPlayerId(this.bga);
        if (me == null) { return; }
        this.villages.setPlacement({
            playerId: me, wonPlacements: this.wonPlacements, selected: this.selected,
            onPickWon: id => this.choose(id),
            onPickPlaced: id => this.choose(id),
            onSpot: rowcol => this.savePlacementAt(rowcol),
            onTurn: id => this.turn(id),
            onReturn: id => this.giveBack(id),
            onConfirm: () => this.confirm(),
            returnText: this.returnText(),
        });
        this.showButtons();
    }

    private choose(tileId: number): void {
        this.selected = tileId;
        this.flash = '';
        this.renderWonPlacements();
    }

    /** "Return Brewer and Carpenter": every tile that goes back with the chosen one; empty if it isn't placed. */
    private returnText(): string {
        const tiles = this.selected != null ? returning(this.wonPlacements, this.selected) : [];
        return tiles.length ? _('Return ${tiles}').replace('${tiles}', andList(tiles.map(this.name))) : '';
    }

    private showButtons(): void {
        this.bga.statusBar.removeActionButtons();
        const text = this.flash || placementText(this.wonPlacements, this.selected, this.name);
        const note = this.selected != null ? returnNote(this.wonPlacements, this.selected, this.name) : '';
        if (text) { this.bga.statusBar.setTitle([text, note].filter(x => x).join(' ')); }
        this.bga.statusBar.addActionButton(_('Confirm'), () => this.confirm());
        const returnText = this.returnText();
        if (returnText) {
            this.bga.statusBar.addActionButton(returnText,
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
        if (!this.wonPlacements.length) { return; }   // nothing won this season
        const left = this.wonPlacements.filter(wtp => !isPlaced(wtp));
        const bar = Html.div({ id: 'kf_wonbar', classes: 'kf_wonbar', attrs: { role: 'group', 'aria-label': _('Won this season') } },
            Html.span({ classes: 'kf_wonbar_label', text: left.length ? _('Won:') : _('All placed') }),
            ...left.map(wtp => {
                const chosen = this.selected == wtp.tile_id;
                const b = Html.button({ id: `kf_wonbar_${wtp.tile_id}`, classes: ['kf_won_pick', 'kf_selectable'], title: this.name(wtp),
                        attrs: { type: 'button', 'aria-label': this.villages.wonLabel(wtp.tiletype, chosen) } },
                    Html.div({ classes: 'kf_tile', attrs: { 'data-kf-tile': wtp.tiletype, 'aria-hidden': 'true' } }),
                    hexMark(chosen));
                b.addEventListener('click', e => {
                    this.choose(wtp.tile_id);
                    if (e.detail == 0) { this.villages.focusFirstSpot(); }   // keyboard or screen reader, as in the strip
                });
                return b;
            }));
        document.getElementById('generalactions')?.append(bar);
    }

    /*
     * The actions return the action's promise, so a refusal reaches the caller (BGA shows its message).
     * Placing and returning say where the keyboard goes once the answer is drawn; if refused, it stays put.
     */
    private async savePlacementAt(rowcol: number): Promise<void> {
        const wtp = this.wonPlacements.find(x => x.tile_id == this.selected);
        const spot = wtp?.placements.find(sp => sp.rowcol == rowcol);
        if (!wtp || isPlaced(wtp) || !spot) { return; }
        await this.withRefocus(wtp.tile_id, true,
            () => this.bga.actions.performAction('actPlaceTile', { tile_id: wtp.tile_id, rowcol, orientation: spot.orientations[0] }));
    }

    private async turn(tileId: number): Promise<void> {
        const wtp = this.wonPlacements.find(x => x.tile_id == tileId);
        const next = wtp ? nextOrientation(wtp) : null;
        if (wtp && next != null) {
            await this.bga.actions.performAction('actRotateTile', { tile_id: tileId, orientation: next });
        }
    }

    private async giveBack(tileId: number): Promise<void> {
        await this.withRefocus(tileId, false, () => this.bga.actions.performAction('actUnplaceTile', { tile_id: tileId }));
    }

    private async withRefocus(tileId: number, placed: boolean, action: () => Promise<unknown>): Promise<void> {
        this.refocus = { tileId, placed };
        try {
            await action();
        } catch (e) {
            this.refocus = null;
            throw e;
        }
    }

    /** Focuses the tile just placed, or the one just returned (in your strip, or the status bar's on phones). */
    private focusTile(tileId: number, placed: boolean): void {
        this.refocus = null;
        const candidates = placed
            ? [document.getElementById(`kf_tile_${tileId}`)]
            : [document.getElementById(`kf_won_tile_${tileId}`), document.getElementById(`kf_wonbar_${tileId}`)];
        candidates.find(el => el && el.offsetParent != null)?.focus({ preventScroll: true });
    }

    private async confirm(): Promise<void> {
        const left = stillToPlace(this.wonPlacements);
        if (left.length) {
            this.flash = _('Place ${tiles} before confirming.').replace('${tiles}', andList(left.map(this.name)));
            this.selected = left[0]!.tile_id;
            this.renderWonPlacements();
            return;
        }
        await this.bga.actions.performAction('actConfirm');
    }
}
