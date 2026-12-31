import { KFGameDatas, KFPlayer, PlacementSpot, ResourceType, StockTile, Village, VillageTile, WonTilePlacement, WorkerColor } from "../kfdata";
import { BaseComponent } from "../libs/basecomponent";
import { Html } from "../libs/html";
import { hexMark } from "../libs/hexmark";
import { MoreAnimations } from "../libs/more-animations";
import { RowCol } from "../rowcol";
import { activationRows, activationSummary, PendingUse } from "./activations";
import { TranslationComponent } from "./translation";
import { playingPlayerId, seatOrder } from "../libs/players";
import { START_PLAYER_CHANGED } from "./panels";
import { Pieces } from "./pieces";
import { RESOURCE_ORDER, resourceCounts } from "../libs/resources";
import { isPlaced, orientationsHere, returning } from "../libs/placement";
import * as VillageData from "../libs/villagedata";
import { VillageGrid } from "../libs/villagedata";
import { focusInView } from "../libs/utils";
import { LaidTile } from "../libs/sides";
import { SideWords } from "./sidewords";
import { applyConfirmedMoves, applyConfirmedUpgrades, ResourceCounts, ResourceMove, routesOf, upgradedType, UpgradePlan, UpgradeRequest } from "../libs/upgrades";

/**
 * While you place your won tiles (PlaceWonTilesState): your won tiles as the server last sent them,
 * which one is chosen, and what a tap does.
 */
export interface PlacementView {
    playerId: number;
    wonPlacements: WonTilePlacement[];
    selected: number | null;
    onPickWon(tileId: number): void;
    onPickPlaced(tileId: number): void;
    /** A spot for the chosen tile, which is still to place (to move a placed tile, you return it, then place it again). */
    onSpot(rowcol: number): Promise<void>;
    onTurn(tileId: number): Promise<void>;
    onReturn(tileId: number): Promise<void>;
    onConfirm(): Promise<void>;
    /** What Return says for the chosen tile: every tile that goes back ("Return Brewer and Carpenter"). */
    returnText: string;
}

/** While you move resources and upgrade tiles (MoveAndUpgrade): this turn's plan, and what a tap does. */
export interface UpgradeView {
    player_id: number;
    plan: UpgradePlan;
    /** The resource chosen to move, and its tile: the tiles it can go to can be tapped, instead of those to upgrade. */
    selected_resource: { tile_id: number, resource: ResourceType } | null;
    /** The tile you're choosing how to pay for (never while a resource is chosen). */
    upgrading_tile_id: number | null;
    /** The tile last upgraded, or moved to, where Confirm waits for the keyboard. */
    previously_changed_tile_id: number | null;
    onResource(tileId: number, resource: ResourceType): void;
    onConfirm(): void;
}

/** What just changed in an UpgradeView, to show it happening. */
export interface UpgradeChange {
    resource_moved?: ResourceMove;
    /** The tile's id. */
    tile_upgraded?: number;
}

/**
 * All players' villages, yours first, then the others in turn order.
 * Each village is a map of its tiles at their positions, turned to their orientation.
 * The CSS does the layout from each tile's row, column and orientation; sizes come from
 * --kf-tile-w and --kf-tile-h, so a zoom only has to change those.
 */
export class VillageComponent extends BaseComponent<any> {

    private selectable = new Set<number>();
    private selected: number | null = null;
    private placement: PlacementView | null = null;
    private upgradeView: UpgradeView | null = null;
    private pendingUse: PendingUse | null = null;
    private sideWords: SideWords;
    /** Each village tile's sides in words, as last drawn (they change only when a village is drawn again). */
    private sides = new Map<number, string>();

    public constructor(private bga: Bga<KFPlayer, KFGameDatas>, private translations: TranslationComponent,
        private animations: MoreAnimations) {
        super();
        this.sideWords = new SideWords(bga, translations);
    }

    /** The village tiles that can be chosen (to use them); an empty list makes the villages read-only. */
    public setSelectable(tileIds: number[]): void {
        this.selectable = new Set(tileIds);
        this.refreshMarks();
    }

    public setSelected(tileId: number | null): void {
        this.selected = tileId;
        this.refreshMarks();
    }

    /**
     * Tiles that can be chosen act as buttons and say whether they're chosen; the chosen one keeps its
     * outline (in a layer of its own over the tile, which is clipped to its hex), as on the market.
     */
    private refreshMarks(): void {
        Object.values(this.bga.gameui.gamedatas.villages).flatMap(v => v.tiles).forEach(t => {
            const el = document.getElementById(`kf_tile_${t.tile_id}`);
            // Your tiles placed and not confirmed (in the game data after a reload) are drawn, labelled and chosen by placedDivs
            if (!el || el.classList.contains('kf_placed')) { return; }
            const can = this.selectable.has(t.tile_id), chosen = this.selected == t.tile_id;
            el.classList.toggle('kf_selectable', can);
            // Every tile is a button: a choosable one is chosen, the others show their rules (keyflower.ts)
            el.setAttribute('role', 'button');
            el.tabIndex = 0;
            el.setAttribute('aria-label', this.tileLabel(t));
            if (can) {
                el.setAttribute('aria-pressed', String(chosen));
            } else {
                el.removeAttribute('aria-pressed');
            }
            document.querySelector(`#kf_mark_${t.tile_id} .kf_hexmark`)?.classList.toggle('kf_selected', chosen);
        });
    }

    /**
     * Shows your won tiles being placed over your village (or stops, with null): placed tiles not yet
     * confirmed, the spots where the chosen one fits, its Turn button, and your strip as buttons.
     */
    public setPlacement(view: PlacementView | null): void {
        const pid = view?.playerId ?? this.placement?.playerId;
        this.placement = view;
        if (pid != null) { void this.redrawVillage(pid); }
    }

    /** Shows the workers of a use you haven't confirmed on its tile, in any village (none, with null). */
    public setPendingUse(use: PendingUse | null): void {
        const ids = [this.pendingUse?.tileId, use?.tileId];
        this.pendingUse = use;
        Object.values(this.bga.gameui.gamedatas.villages).filter(v => v.tiles.some(t => ids.includes(t.tile_id)))
            .forEach(v => void this.redrawVillage(v.player_id));
    }

    /**
     * Shows this turn's moves and upgrades over your village, not confirmed (or stops, with null): what's
     * on each tile as buttons to move it, the ways it took, and the tiles you can tap now.
     */
    public async setUpgrade(view: UpgradeView | null, change: UpgradeChange = {}): Promise<void> {
        const pid = view?.player_id ?? this.upgradeView?.player_id;
        this.upgradeView = view;
        this.selectable = new Set(!view || view.upgrading_tile_id != null ? [] : view.selected_resource
            ? view.plan.destinations(view.selected_resource.tile_id, view.selected_resource.resource).keys() : view.plan.upgradableNow());
        if (pid == null) { return; }
        const { resource_moved: moved, tile_upgraded: upgraded } = change;
        const from = moved ? this.resourceTargetRect(moved.from_tile_id, moved.resource) : undefined;
        const back = upgraded != null ? document.getElementById(`kf_tile_${upgraded}`)?.cloneNode() as HTMLElement | undefined : undefined;
        void this.redrawVillage(pid);
        const el = document.getElementById(`kf_tile_${upgraded}`);
        await Promise.all([
            moved ? this.animations.flyPieces([{ el: Pieces.resourceEl(moved.resource), from, to: this.resourceTargetRect(moved.to_tile_id, moved.resource) }], Pieces.FLYING) : undefined,
            el && back ? this.animations.turnOver(el, back) : undefined,
        ]);
    }

    /**
     * Confirmed moves (resourcesMoved): in another player's village the resources fly. Yours already shows
     * them, from setUpgrade, and keeps showing the plan until its upgrades are confirmed too.
     */
    public async showMoves(playerId: number, moves: ResourceMove[]): Promise<void> {
        const planned = this.upgradeView?.player_id == playerId;
        if (!planned) {
            await this.animations.flyPieces(routesOf(moves).map(r => ({ el: Pieces.resourceEl(r.resource),
                from: this.resourceTargetRect(r.start, r.resource), to: this.resourceTargetRect(r.end, r.resource) })), Pieces.FLYING);
        }
        applyConfirmedMoves(this.village(playerId).tiles, moves);
        if (!planned) { void this.redrawVillage(playerId); }
    }

    /** Confirmed upgrades (tilesUpgraded): another player's tiles turn over; yours already did, from setUpgrade. */
    public async showUpgrades(playerId: number, upgrades: UpgradeRequest[]): Promise<void> {
        const planned = this.upgradeView?.player_id == playerId;
        if (planned) { this.upgradeView = null; this.selectable = new Set(); }
        const backs = planned ? [] : upgrades.map(u => ({ id: u.tile_id, back: document.getElementById(`kf_tile_${u.tile_id}`)?.cloneNode() as HTMLElement | undefined }));
        applyConfirmedUpgrades(this.village(playerId).tiles, upgrades);
        void this.redrawVillage(playerId);
        await Promise.all(backs.map(({ id, back }) => {
            const el = document.getElementById(`kf_tile_${id}`);
            return el && back ? this.animations.turnOver(el, back) : undefined;
        }));
    }

    /** Where a kind of resource is drawn on a tile, or the tile itself if there's none. */
    private resourceTargetRect(tileId: number, resource: ResourceType): DOMRect | undefined {
        return (document.querySelector(`#kf_res_${tileId} .kf_res_pill[data-kf-kind="${resource}"] .kf_icon_resource`)
            ?? document.getElementById(`kf_tile_${tileId}`))?.getBoundingClientRect();
    }

    /** Draws a village again, keeping the keyboard focus where it was if that element is still there. */
    private async redrawVillage(playerId: number): Promise<void> {
        const gamedatas = this.bga.gameui.gamedatas;
        const old = document.getElementById(`kf_village_${playerId}`);
        const village = gamedatas.villages[playerId], player = gamedatas.players[playerId];
        if (!old || !village || !player) { console.error(`redrawVillage: no village drawn for player ${playerId}`); return; }
        const focused = document.activeElement?.id;
        const before = this.orientations(old);
        const scrolled = old.querySelector('.kf_village_scroll')?.scrollLeft ?? 0;
        const drawn = this.villageDiv(village, player);
        old.replaceWith(drawn);
        // A village wider than the screen (phones) stays where it was scrolled to
        if (scrolled) { drawn.querySelector('.kf_village_scroll')!.scrollLeft = scrolled; }
        this.refreshMarks();
        if (focused) { document.getElementById(focused)?.focus({ preventScroll: true }); }
        return this.animateTurns(drawn, before);
    }

    /** Each tile's spot and orientation as drawn, to see which ones a redraw turned. */
    private orientations(village: HTMLElement): Map<string, { rowcol: number, orientation: number }> {
        return new Map(Array.from(village.querySelectorAll<HTMLElement>('.kf_tile[data-kf-orientation]'))
            .map(el => [el.id, { rowcol: Number(el.dataset['kfRowcol']), orientation: Number(el.dataset['kfOrientation']) }]));
    }

    /**
     * Tiles turned on the same spot (Turn, yours or another player's) turn from their old orientation, as in
     * the mockup.
     */
    private async animateTurns(village: HTMLElement, before: Map<string, { rowcol: number, orientation: number }>): Promise<void> {
        await Promise.all([...this.orientations(village)].map(([id, now]) => {
            const was = before.get(id), el = document.getElementById(id);
            return el && was?.rowcol == now.rowcol ? this.animations.animateTurn(el, was.orientation, now.orientation) : undefined;
        }));
    }

    /*
     * Another player's placements as they happen (#92: placements are public, marked pending until
     * confirmed). Your own village takes a different path while you place: it's drawn from your private
     * args (setPlacement), which also give the spots, Turn and what goes back with Return; these draw
     * only the tiles, dashed until confirmed. Each keeps the game data in step, then redraws the village.
     */

    /** A tile placed or turned in another player's village, not confirmed yet. */
    public async showPlaced(playerId: number, tile: VillageTile): Promise<void> {
        const village = this.village(playerId);
        VillageData.addVillageTile(village, { ...tile, pending: true });
        VillageData.removeWonTile(village, tile.tile_id);
        return this.redrawVillage(playerId);
    }

    /** Tiles another player took back: out of their village, into their won tiles. */
    public async showReturned(playerId: number, tileIds: number[]): Promise<void> {
        const village = this.village(playerId);
        VillageData.removeVillageTiles(village, tileIds).forEach(t => VillageData.addWonTile(village, t));
        return this.redrawVillage(playerId);
    }

    /**
     * You've confirmed your placements (or the step ended): your placed tiles join your village, confirmed,
     * and leave your won tiles; placing stops drawing over your village.
     */
    public endPlacement(playerId: number, placed: WonTilePlacement[]): void {
        const village = this.village(playerId);
        for (const wtp of placed) {
            VillageData.addVillageTile(village, { tile_id: wtp.tile_id, tiletype: wtp.tiletype, rowcol: wtp.rowcol!, orientation: wtp.orientation ?? 1,
                activations: [], resources: [], pending: false });
            VillageData.removeWonTile(village, wtp.tile_id);
        }
        this.setPlacement(null);
    }

    /** Another player confirmed their placements: the dashed outlines go. */
    public async showConfirmed(playerId: number, tileIds: number[]): Promise<void> {
        const village = this.village(playerId);
        VillageData.confirmVillageTiles(village, tileIds);
        return this.redrawVillage(playerId);
    }

    /** Every player has a village from setup. */
    private village(playerId: number): Village {
        return this.bga.gameui.gamedatas.villages[playerId]!;
    }

    /**
     * Yours (when playing) and the others', each in a wrapper: on a wide screen yours goes beside the
     * market and the others below (the CSS lays it out); narrower, the wrappers don't count and the
     * villages flow one after the other, yours first.
     */
    public setup(): HTMLElement {
        const gamedatas = this.bga.gameui.gamedatas;
        document.addEventListener(START_PLAYER_CHANGED, e => this.setStartPlayer((e as CustomEvent<number>).detail));
        const order = seatOrder(this.bga);
        const mine = playingPlayerId(this.bga);
        const div = (pid: number) => this.villageDiv(gamedatas.villages[pid]!, gamedatas.players[pid]!);
        return Html.div({ id: 'kf_villages' },
            Html.div({ classes: 'kf_villages_mine' }, ...(mine != null ? [div(mine)] : [])),
            Html.div({ classes: 'kf_villages_others' }, ...order.filter(pid => pid != mine).map(div)));
    }

    /** The start player's meeple, after their name in their village's heading (Jay's idea), as in their panel. */
    private starter(): HTMLElement {
        return Html.span({ classes: 'kf_starter', title: _('Start player'), attrs: { role: 'img', 'aria-label': _('Start player') } });
    }

    /** Moves the meeple to the new start player's village heading. */
    public setStartPlayer(playerId: number): void {
        document.querySelectorAll('.kf_village_name > .kf_starter').forEach(el => el.remove());
        document.querySelector(`#kf_village_name_${playerId} > span:not(.kf_village_you)`)?.after(this.starter());
    }

    private villageDiv(village: Village, player: KFPlayer): HTMLElement {
        // While placing: your placed (not confirmed) tiles, and the spots for the chosen tile if it's still to place
        const pv = this.placement?.playerId == village.player_id ? this.placement : null;
        const uv = this.upgradeView?.player_id == village.player_id ? this.upgradeView : null;
        const placed = pv ? pv.wonPlacements.filter(isPlaced) : [];
        const chosen = pv ? pv.wonPlacements.find(wtp => wtp.tile_id == pv.selected) : undefined;
        const spots = chosen && !isPlaced(chosen) ? chosen.placements : [];
        const goingBack = new Set(chosen ? returning(pv!.wonPlacements, chosen.tile_id).map(wtp => wtp.tile_id) : []);
        // Your placement view draws your unconfirmed tiles itself; other villages show theirs with the dashed outline
        const tiles = pv ? village.tiles.filter(t => !t.pending || !pv.wonPlacements.some(wtp => wtp.tile_id == t.tile_id)) : village.tiles;
        const grid = VillageGrid.around([...tiles.map(t => t.rowcol), ...placed.map(t => t.rowcol!), ...spots.map(sp => sp.rowcol)]);
        // What's where: says in words how spots and tiles connect, and leaves an unconfirmed tile's outline
        // open on the sides where it meets another, so the art's roads and rivers show running across
        const at = new Map<number, LaidTile>([...tiles.map(t => [t.rowcol, t] as const),
            ...placed.map(wtp => [wtp.rowcol!, { tiletype: wtp.tiletype, orientation: wtp.orientation ?? 1 }] as const)]);
        const open = (rowcol: number) => VillageData.around(rowcol, at).map(n => n.dir);

        return Html.div({
                id: `kf_village_${village.player_id}`,
                classes: 'kf_village',
                attrs: { 'data-kf-player': String(village.player_id), role: 'region', 'aria-labelledby': `kf_village_name_${village.player_id}` },
                style: `--kf-player-color: #${player.color}`,
            },
            // A heading, so screen readers can jump from village to village (it names the village's region),
            // with the player's avatar, their name, and "(you)" on yours, as in the mockup
            Html.div({ id: `kf_village_name_${village.player_id}`, classes: 'kf_village_name', attrs: { role: 'heading', 'aria-level': 3 } },
                Html.img({ classes: 'kf_avatar', attrs: { src: this.bga.players.getPlayerAvatarUrl(village.player_id, 32), alt: '' } }),
                Html.span({ text: player.name }),
                village.has_start_player ? this.starter() : undefined,
                village.player_id == playingPlayerId(this.bga) ? Html.span({ classes: 'kf_village_you', text: _('(you)') }) : undefined),
            this.wonStrip(village, pv),
            // The map scrolls sideways when the village is wider than the screen (phones); the name stays.
            Html.div({ classes: 'kf_village_scroll' },
                Html.div({
                        classes: 'kf_village_map',
                        style: [`--kf-row-span: ${grid.rowSpan}`, `--kf-col-span: ${grid.colSpan}`],
                    },
                    ...tiles.flatMap(t => { const p = grid.at(t.rowcol); return this.tileDivs(t, p.row, p.col, t.pending ? open(t.rowcol) : [], this.sideWords.laid(t.rowcol, t, at), uv); }),
                    uv && (uv.selected_resource || !uv.plan.upgrades.length) ? this.routes(village.tiles, grid, uv) : undefined,
                    ...placed.flatMap(wtp => this.placedDivs(wtp, grid.at(wtp.rowcol!), pv!, goingBack.has(wtp.tile_id), open(wtp.rowcol!), this.sideWords.laid(wtp.rowcol!, at.get(wtp.rowcol!)!, at))),
                    spots.length ? this.spotsDiv(chosen!, spots, grid, pv!, at) : undefined
                )
            )
        );
    }

    /**
     * The tile, and the workers used on it this season in a layer of their own at the same place,
     * so they stay upright while the tile turns to its orientation.
     */
    private tileDivs(tile: VillageTile, row: number, col: number, open: number[], sides: string, uv: UpgradeView | null = null): HTMLElement[] {
        if (uv?.plan.isUpgraded(tile.tile_id)) { tile = { ...tile, tiletype: upgradedType(tile.tiletype) }; }
        const unconfirmed = tile.pending || uv?.plan.isUpgraded(tile.tile_id) || uv?.upgrading_tile_id == tile.tile_id;
        const can = uv && this.selectable.has(tile.tile_id);
        // The outline, right after the tile (the CSS shows it on hover and focus of the tile before it)
        const mark = Html.div({ id: `kf_mark_${tile.tile_id}`, classes: ['kf_tile_mark', unconfirmed ? 'kf_pending_mark' : can ? 'kf_can_mark' : ''], attrs: { 'aria-hidden': 'true' },
            style: [`--kf-row: ${row}`, `--kf-col: ${col}`] }, hexMark(false, open));
        const uses = activationRows(tile.activations, [], this.pendingUse?.tileId == tile.tile_id ? this.pendingUse.workers : []);
        if (uses) {
            uses.id = `kf_uses_${tile.tile_id}`;
            uses.style.cssText = `--kf-row: ${row}; --kf-col: ${col}`;
        }
        const resources = uv ? this.resourceButtons(tile, row, col, uv) : this.resourcesDiv(tile, row, col);
        this.sides.set(tile.tile_id, sides);
        return [this.tileDiv(tile, row, col), mark, ...(uses ? [uses] : []), ...(resources ? [resources] : []), ...(uv ? this.upgradeDetails(tile, row, col, uv) : [])];
    }

    /** For screen readers: the tile, its uses this season, what's on it, its sides, and what choosing it does. */
    private tileLabel(tile: VillageTile): string {
        const upgraded = this.upgradeView?.plan.isUpgraded(tile.tile_id);
        const name = this.translations.tileLabel(upgraded ? upgradedType(tile.tiletype) : tile.tiletype);
        return this.translations.spoken(this.upgradeActionDescription(tile), upgraded ? _('${tile}, not confirmed').replace('${tile}', name) : name,
            activationSummary(tile.activations, c => this.translations.color(c)), this.resourceText(tile.tile_id),
            this.sides.get(tile.tile_id) ?? '', this.selectable.has(tile.tile_id) ? '' : this.translations.opensRules());
    }

    /** What tapping a tile does while you move and upgrade: "Move stone here, 2 moves", "Upgrade this tile". */
    private upgradeActionDescription(tile: VillageTile): string {
        const uv = this.upgradeView;
        if (!uv || !this.selectable.has(tile.tile_id)) { return ''; }
        if (!uv.selected_resource) { return _('Upgrade this tile'); }
        const { tile_id: tileId, resource } = uv.selected_resource, n = uv.plan.destinations(tileId, resource).get(tile.tile_id)!.length - 1;
        const text = n == 0 ? _('Move ${resource} back here, no moves') : n == 1 ? _('Move ${resource} here, 1 move') : _('Move ${resource} here, ${n} moves');
        return text.replace('${resource}', this.translations.resource(resource)).replace('${n}', String(n));
    }

    /** How many of each kind are on a tile, with this turn's moves and upgrades while you make them. */
    public resourceCountsOnTile(tileId: number): [ResourceType, number][] {
        const now: ResourceCounts | undefined = this.upgradeView && this.village(this.upgradeView.player_id).tiles.some(t => t.tile_id == tileId) ? this.upgradeView.plan.now(tileId) : undefined;
        return now ? RESOURCE_ORDER.map(r => [r, now[r] ?? 0] as [ResourceType, number]).filter(([, n]) => n > 0) : resourceCounts(this.tile(tileId)?.resources);
    }

    /** "On this tile: 2 wood, 1 stone", or empty when there's nothing on it. */
    public resourceText(tileId: number): string {
        const counts = this.resourceCountsOnTile(tileId);
        return counts.length
            ? _('On this tile: ${resources}').replace('${resources}', counts.map(([r, n]) => `${n} ${this.translations.resource(r)}`).join(', '))
            : '';
    }

    /**
     * What's on the tile, as in the mockup: one pill per kind, wood, stone, iron, gold, with its count,
     * in rows of two near the tile's bottom. A layer of its own, like the uses, so it doesn't turn with the tile.
     */
    private resourcesDiv(tile: VillageTile, row: number, col: number): HTMLElement | undefined {
        const pills = resourceCounts(tile.resources).map(([r, n]) => Html.span({ classes: 'kf_res_pill', attrs: { 'data-kf-kind': r } }, ...this.pillContent(r, n)));
        return this.pillRows(tile, row, col, pills, { 'aria-hidden': 'true' });
    }

    private pillContent(resource: ResourceType, n: number): HTMLElement[] {
        return [Html.span({ classes: ['kf_icon', 'kf_icon_resource'], attrs: { 'data-kf-kind': resource } }), Html.span({ text: String(n) })];
    }

    private pillRows(tile: VillageTile, row: number, col: number, pills: HTMLElement[], attrs: Record<string, string>): HTMLElement | undefined {
        if (!pills.length) { return undefined; }
        const rows = pills.length > 2 ? [pills.slice(0, -2), pills.slice(-2)] : [pills];
        return Html.div({ id: `kf_res_${tile.tile_id}`, classes: 'kf_tile_res', attrs, style: [`--kf-row: ${row}`, `--kf-col: ${col}`] },
            ...rows.map(r => Html.div({ classes: 'kf_res_row' }, ...r)));
    }

    /**
     * What's on a tile while you move and upgrade: each kind that can go somewhere is a button that chooses
     * it, and a count this turn changed is blue, as in the mockup (0 when the last one left).
     */
    private resourceButtons(tile: VillageTile, row: number, col: number, uv: UpgradeView): HTMLElement | undefined {
        const before = uv.plan.before(tile.tile_id), now = uv.plan.now(tile.tile_id);
        const pills = RESOURCE_ORDER.filter(r => before[r] || now[r]).map(r => {
            const n = now[r] ?? 0, name = this.translations.resource(r);
            const classes = ['kf_res_pill', n != (before[r] ?? 0) ? 'kf_res_changed' : ''];
            if (uv.upgrading_tile_id != null || !uv.plan.canMove(tile.tile_id, r)) {
                return Html.span({ classes, attrs: { 'data-kf-kind': r, 'aria-hidden': 'true' } }, ...this.pillContent(r, n));
            }
            const chosen = uv.selected_resource?.tile_id == tile.tile_id && uv.selected_resource.resource == r;
            const b = Html.button({ id: `kf_res_${tile.tile_id}_${r}`, classes, attrs: { type: 'button', 'data-kf-kind': r, 'aria-pressed': chosen,
                'aria-label': _('Move 1 ${resource} from ${tile}; ${n} there').replace('${resource}', name)
                    .replace('${tile}', this.translations.tileName(tile.tiletype)).replace('${n}', String(n)) } }, ...this.pillContent(r, n));
            b.addEventListener('click', e => {
                uv.onResource(tile.tile_id, r);
                // Chosen with the keyboard or a screen reader: on to the first tile it can go to
                if (e.detail == 0 && !chosen) { focusInView(document.querySelector<HTMLElement>('.kf_village_map .kf_tile.kf_selectable')); }
            });
            return b;
        });
        const el = this.pillRows(tile, row, col, pills, {});
        // Where the chosen resource can go, a tap anywhere on the tile sends it there, the other resources included
        if (uv.selected_resource && this.selectable.has(tile.tile_id)) { el?.classList.add('kf_res_through'); }
        return el;
    }

    /** On a tile while you move and upgrade: how many moves away it is, and Confirm for the keyboard after the last change. */
    private upgradeDetails(tile: VillageTile, row: number, col: number, uv: UpgradeView): HTMLElement[] {
        const style = [`--kf-row: ${row}`, `--kf-col: ${col}`], out: HTMLElement[] = [];
        const way = uv.selected_resource ? uv.plan.destinations(uv.selected_resource.tile_id, uv.selected_resource.resource).get(tile.tile_id) : undefined;
        if (way) { out.push(Html.span({ classes: 'kf_move_cost', text: String(way.length - 1), attrs: { 'aria-hidden': 'true' }, style })); }
        if (uv.previously_changed_tile_id == tile.tile_id && !uv.selected_resource && uv.upgrading_tile_id == null) {
            const confirm = Html.button({ id: 'kf_confirm_upgrade', classes: ['bgabutton', 'bgabutton_blue'], text: _('Confirm') });
            confirm.addEventListener('click', () => uv.onConfirm());
            out.push(Html.div({ classes: 'kf_next_steps', style }, confirm));
        }
        return out;
    }

    /** The ways this turn's resources took, tile by tile, with a dot where each one is now. */
    private routes(tiles: VillageTile[], grid: VillageGrid, uv: UpgradeView): SVGSVGElement | undefined {
        if (!uv.plan.routes.length) { return undefined; }
        // In a tile's own measures (the CSS's column and row steps), stretched over the map
        const centre = (id: number) => { const p = grid.at(tiles.find(t => t.tile_id == id)!.rowcol); return `${(p.col * 0.75 + 0.5) * 128} ${(p.row * 0.5 + 0.5) * 112}`; };
        const ns = 'http://www.w3.org/2000/svg', svg = document.createElementNS(ns, 'svg');
        svg.setAttribute('class', 'kf_routes');
        svg.setAttribute('viewBox', `0 0 ${(grid.colSpan * 0.75 + 1) * 128} ${(grid.rowSpan * 0.5 + 1) * 112}`);
        svg.setAttribute('aria-hidden', 'true');
        const add = (name: string, attrs: Record<string, string>) => {
            const el = document.createElementNS(ns, name);
            Object.entries(attrs).forEach(([k, v]) => el.setAttribute(k, v));
            svg.append(el);
        };
        uv.plan.routes.forEach(r => {
            const d = `M${r.path.map(centre).join('L')}`, [cx, cy] = centre(r.end).split(' ');
            add('path', { d, class: 'kf_route_under' });
            add('path', { d, class: 'kf_route_line' });
            add('circle', { cx: cx!, cy: cy!, r: '6' });
        });
        return svg;
    }

    /**
     * Adds resources to a village tile (tileActivated's destination). They fly one by one from `from` (the
     * tile that was used), unless that's the tile itself, and each kind's count goes up once they're there.
     */
    public async addResources(tileId: number, resources: ResourceType[], from?: DOMRect): Promise<void> {
        const tile = this.tile(tileId);
        const tileEl = document.getElementById(`kf_tile_${tileId}`);
        if (!tile || !tileEl) { console.error(`addResources: no village tile ${tileId}`); return; }
        if (!resources.length) { return; }
        const before = new Map(resourceCounts(tile.resources));
        tile.resources = [...(tile.resources ?? []), ...resources];
        const div = this.resourcesDiv(tile, Number(tileEl.style.getPropertyValue('--kf-row')), Number(tileEl.style.getPropertyValue('--kf-col')))!;
        const old = document.getElementById(div.id);
        if (old) { old.replaceWith(div); } else { (document.getElementById(`kf_uses_${tileId}`) ?? document.getElementById(`kf_mark_${tileId}`) ?? tileEl).after(div); }
        tileEl.setAttribute('aria-label', this.tileLabel(tile));
        if (!from) { return; }
        // Until they land, the pills say what was there: the old count, or no pill yet
        const pill = (type: ResourceType) => div.querySelector<HTMLElement>(`.kf_res_pill[data-kf-kind="${type}"]`)!;
        const landing = [...new Set(resources)].map(type => {
            const el = pill(type), count = el.lastElementChild!, after = count.textContent, had = before.get(type);
            if (had) { count.textContent = String(had); } else { el.style.visibility = 'hidden'; }
            return () => { count.textContent = after; el.style.visibility = ''; };
        });
        await this.animations.flyPieces(
            resources.map(r => ({ el: Pieces.resourceEl(r), from, to: pill(r).firstElementChild!.getBoundingClientRect() })), Pieces.FLYING);
        landing.forEach(land => land());
    }

    /**
     * The tiles won this season, waiting to be placed, beside the village as in the mockup ("Won this
     * season"); always there, empty when there are none, so a won tile has somewhere to go.
     */
    private wonStrip(village: Village, pv: PlacementView | null = null): HTMLElement {
        // While you place, the server's copy counts: only the tiles not placed yet stay here, as buttons
        const won = pv ? pv.wonPlacements.filter(wtp => !isPlaced(wtp)) : village.won_tiles ?? [];
        // While you place, phones show your won tiles in the status bar instead (PlaceWonTilesState), so this one hides there
        const strip = Html.div({ id: `kf_won_${village.player_id}`, classes: ['kf_won', pv ? 'kf_won_placing' : ''], attrs: { role: 'group', 'aria-label': _('Won this season') } },
            Html.span({ classes: 'kf_won_label', text: _('Won this season') }),
            ...won.map((t: StockTile) => pv ? this.wonButton(t as WonTilePlacement, pv) : Html.div({ id: `kf_won_tile_${t.tile_id}`, classes: 'kf_tile',
                attrs: { 'data-kf-tile': t.tiletype, role: 'img', 'aria-label': this.translations.tileName(t.tiletype) } })));
        strip.hidden = won.length == 0;
        return strip;
    }

    /** A won tile you can choose, to place it: the chosen one keeps its outline, as on the market. */
    private wonButton(wtp: WonTilePlacement, pv: PlacementView): HTMLElement {
        const chosen = pv.selected == wtp.tile_id;
        const b = Html.button({ id: `kf_won_tile_${wtp.tile_id}`, classes: ['kf_won_pick', 'kf_selectable'],
                attrs: { type: 'button', 'aria-label': this.wonLabel(wtp.tiletype, chosen) } },
            Html.div({ classes: 'kf_tile', attrs: { 'data-kf-tile': wtp.tiletype, 'aria-hidden': 'true' } }),
            hexMark(chosen));
        b.addEventListener('click', e => {
            pv.onPickWon(wtp.tile_id);
            if (e.detail == 0) { this.focusFirstSpot(); }   // chosen with the keyboard or a screen reader, not a pointer
        });
        return b;
    }

    /** Takes the keyboard from a won tile just chosen to the spots where it fits, past the village's other tiles. */
    public focusFirstSpot(): void {
        document.querySelector<HTMLElement>('.kf_spot')?.focus();
    }

    /** A won tile's name for screen readers, with its sides to plan with; for the status bar's won tiles too (phones). */
    public wonLabel(tiletype: StockTile['tiletype'], chosen: boolean): string {
        return this.translations.spoken(this.translations.tileLabel(tiletype), chosen ? this.translations.chosen() : '', this.sideWords.printed(tiletype));
    }

    /**
     * A tile you've placed and not confirmed yet: at its spot and orientation, with a dashed outline
     * (solid and thicker once chosen); tap it to turn or return it. Turn sits on the chosen one
     * when it fits more than one way. Tiles that would go back with the chosen one get a mark that shows
     * while Return is hovered or focused.
     */
    private placedDivs(wtp: WonTilePlacement, at: RowCol, pv: PlacementView, goesBack: boolean, open: number[], sides: string): HTMLElement[] {
        const name = this.translations.tileName(wtp.tiletype);
        const chosen = pv.selected == wtp.tile_id;
        const pos = [`--kf-row: ${at.row}`, `--kf-col: ${at.col}`];
        const el = Html.div({ id: `kf_tile_${wtp.tile_id}`, classes: ['kf_tile', 'kf_placed', 'kf_selectable'],
            attrs: { 'data-kf-tile': wtp.tiletype, 'data-kf-tile-id': wtp.tile_id, 'data-kf-rowcol': String(wtp.rowcol), 'data-kf-orientation': String(wtp.orientation ?? 1) },
            style: pos, title: name });
        Object.entries({ role: 'button', tabindex: '0',
            'aria-label': this.translations.spoken(_('${tile}, placed, not confirmed').replace('${tile}', this.translations.tileLabel(wtp.tiletype)), chosen ? this.translations.chosen() : '', sides) }).forEach(([k, v]) => el.setAttribute(k, v));
        const pick = () => pv.onPickPlaced(wtp.tile_id);
        el.addEventListener('click', pick);
        el.addEventListener('keydown', e => { if (e.key == 'Enter' || e.key == ' ') { e.preventDefault(); pick(); } });
        const mark = Html.div({ id: `kf_mark_${wtp.tile_id}`, classes: ['kf_tile_mark', 'kf_pending_mark', goesBack ? 'kf_returning' : ''],
            attrs: { 'aria-hidden': 'true' }, style: pos }, hexMark(chosen, open));
        const out = [el, mark];
        if (chosen && orientationsHere(wtp).length > 1) {
            const turn = Html.button({ id: `kf_turn_${wtp.tile_id}`, classes: 'kf_turn',
                // Named again after each turn, with the sides as they are now
                attrs: { type: 'button', 'aria-label': this.translations.spoken(_('Turn ${tile}').replace('${tile}', name), sides) }, title: _('Turn'), style: pos }, '↻');
            turn.addEventListener('click', () => pv.onTurn(wtp.tile_id));
            out.push(turn);
        }
        if (chosen) { out.push(this.nextSteps(wtp, pv, pos)); }
        return out;
    }

    /**
     * For the keyboard and screen readers, right after the chosen placed tile and its Turn: the next won tile
     * to place, or Confirm once all are placed, and Return. The status bar has Confirm and Return too, but
     * the whole market is between it and your village. Each shows under the tile while it has the focus.
     */
    private nextSteps(wtp: WonTilePlacement, pv: PlacementView, pos: string[]): HTMLElement {
        const next = pv.wonPlacements.find(t => !isPlaced(t));
        const step = (id: string, text: string, color: string, act: () => unknown) => {
            const b = Html.button({ id, classes: ['bgabutton', `bgabutton_${color}`], text });
            b.addEventListener('click', () => { void act(); });
            return b;
        };
        const back = step(`kf_return_${wtp.tile_id}`, pv.returnText, 'red', () => pv.onReturn(wtp.tile_id));
        back.classList.add('kf_return');
        return Html.div({ classes: 'kf_next_steps', style: pos },
            next ? step('kf_place_next', _('Place ${tile} next').replace('${tile}', this.translations.tileName(next.tiletype)), 'blue',
                    () => { pv.onPickWon(next.tile_id); this.focusFirstSpot(); })
                : step('kf_confirm_placed', _('Confirm'), 'blue', () => pv.onConfirm()),
            back);
    }

    /**
     * The spots where the chosen tile fits, from the top down, in a group that says how many there are.
     * Escape goes back to the chosen tile, to pick another.
     */
    private spotsDiv(wtp: WonTilePlacement, spots: PlacementSpot[], grid: VillageGrid, pv: PlacementView, at: Map<number, LaidTile>): HTMLElement {
        const label = (spots.length == 1 ? _('1 spot for ${tile}') : _('${n} spots for ${tile}').replace('${n}', String(spots.length)))
            .replace('${tile}', this.translations.tileName(wtp.tiletype));
        const group = Html.div({ classes: 'kf_spots', attrs: { role: 'group', 'aria-label': label } },
            ...[...spots].sort((a, b) => a.rowcol - b.rowcol).map(sp => this.spotDiv(sp, grid.at(sp.rowcol), pv, this.sideWords.spot(sp.rowcol, at))));
        group.addEventListener('keydown', e => {
            if (e.key == 'Escape') { document.getElementById(`kf_won_tile_${wtp.tile_id}`)?.focus(); }
        });
        return group;
    }

    /**
     * A spot: "Place here". They all show the same words, so its name adds where it is and how a tile
     * there connects ("Place here: north of Home 2, by road").
     */
    private spotDiv(spot: PlacementSpot, at: RowCol, pv: PlacementView, where: string): HTMLElement {
        const b = Html.button({ id: `kf_spot_${spot.rowcol}`, classes: 'kf_spot',
                attrs: { type: 'button', 'aria-label': where ? _('Place here: ${where}').replace('${where}', where) : _('Place here') },
                style: [`--kf-row: ${at.row}`, `--kf-col: ${at.col}`] },
            hexMark(false),
            Html.span({ text: _('Place here') }));
        b.addEventListener('click', () => pv.onSpot(spot.rowcol));
        return b;
    }

    /** A tile won at the end of the season, added to the player's strip; returns it, to fly it there. */
    public addWonTile(playerId: number, tile: StockTile): HTMLElement | undefined {
        const village = this.village(playerId);
        VillageData.addWonTile(village, tile);
        document.getElementById(`kf_won_${playerId}`)?.replaceWith(this.wonStrip(village));
        return document.getElementById(`kf_won_tile_${tile.tile_id}`) ?? undefined;
    }

    /** The workers' rows on a village tile, if it's been used this season. */
    public usesElement(tileId: number): HTMLElement | undefined {
        return document.getElementById(`kf_uses_${tileId}`) ?? undefined;
    }

    /**
     * Where the first `n` workers printed on a boat in a village are now, however the tile is turned, for the
     * workers it gives to fly from. Measured with empty elements that the CSS places, as on the dock's boats.
     */
    public passengerRects(tileId: number, n: number): DOMRect[] {
        const spots = Array.from({ length: n }, () => Html.span({ classes: 'kf_boat_passenger' }));
        document.getElementById(`kf_tile_${tileId}`)?.append(...spots);
        const rects = spots.map(s => s.getBoundingClientRect());
        spots.forEach(s => s.remove());
        return rects;
    }

    /** The workers used on a village tile this season, all uses together. */
    public usedWorkers(tileId: number): WorkerColor[] {
        return (this.tile(tileId)?.activations ?? []).flat();
    }

    /** The end of the season: the workers leave a village tile (to its owner's stock). */
    public clearUses(tileId: number): void {
        const tile = this.tile(tileId);
        if (tile) { tile.activations = []; }
        this.usesElement(tileId)?.remove();
        const el = document.getElementById(`kf_tile_${tileId}`);
        if (tile && el) { el.setAttribute('aria-label', this.tileLabel(tile)); }
    }

    /** Whether a player's village has a tile of this type (a boat, for what it lets them do). */
    public hasTile(playerId: number, tiletype: string): boolean {
        return this.village(playerId).tiles.some(t => t.tiletype == tiletype);
    }

    /** The village tile with this id, in anyone's village. */
    public tile(tileId: number): VillageTile | undefined {
        return Object.values(this.bga.gameui.gamedatas.villages).flatMap(v => v.tiles).find(t => t.tile_id == tileId);
    }

    /** A tile's name, for a message about it. */
    public tileName(tile: VillageTile): string {
        return this.translations.tileName(tile.tiletype);
    }

    /** Adds a use of a village tile (tileActivated): its workers as a new row over the tile. */
    public addUse(tileId: number, workers: WorkerColor[]): void {
        const tile = this.tile(tileId);
        const tileEl = document.getElementById(`kf_tile_${tileId}`);
        if (!tile || !tileEl) { console.error(`addUse: no village tile ${tileId}`); return; }
        (tile.activations ??= []).push([...workers]);
        tileEl.setAttribute('aria-label', this.tileLabel(tile));
        const uses = activationRows(tile.activations)!;
        uses.id = `kf_uses_${tileId}`;
        uses.style.cssText = `--kf-row: ${tileEl.style.getPropertyValue('--kf-row')}; --kf-col: ${tileEl.style.getPropertyValue('--kf-col')}`;
        const old = document.getElementById(uses.id);
        if (old) { old.replaceWith(uses); } else { (document.getElementById(`kf_mark_${tileId}`) ?? tileEl).after(uses); }
    }

    /** Animates the newest use on a village tile from where its workers came from. */
    public async flyUse(tileId: number, from: DOMRect): Promise<void> {
        const row = document.querySelector<HTMLElement>(`#kf_uses_${tileId} .kf_use:last-child`);
        if (!row) { return; }
        const workers = Array.from(row.querySelectorAll<HTMLElement>('.kf_worker'));
        row.style.visibility = 'hidden';
        await this.animations.flyPieces(workers.map(w => ({ el: Pieces.workerEl(w.dataset['kfColor'] as WorkerColor), from, to: w.getBoundingClientRect() })), Pieces.FLYING);
        row.style.visibility = '';
    }

    /** row and col are counted from the village's top-left; data-kf-rowcol keeps the real position. */
    private tileDiv(tile: VillageTile, row: number, col: number): HTMLElement {
        const el = Html.div({
            id: `kf_tile_${tile.tile_id}`,
            classes: 'kf_tile',
            attrs: {
                'data-kf-tile': tile.tiletype,
                'data-kf-tile-id': tile.tile_id,
                'data-kf-rowcol': String(tile.rowcol),
                'data-kf-orientation': String(tile.orientation),
            },
            style: [`--kf-row: ${row}`, `--kf-col: ${col}`],
        });
        // A button from the start: until it can be chosen, a tap shows its rules (keyflower.ts)
        Object.entries({ role: 'button', tabindex: '0', 'aria-label': this.tileLabel(tile) })
            .forEach(([k, v]) => el.setAttribute(k, v));
        const choose = () => { if (this.selectable.has(tile.tile_id)) { this.dispatch(tile); } };
        el.addEventListener('click', choose);
        el.addEventListener('keydown', e => { if (e.key == 'Enter' || e.key == ' ') { e.preventDefault(); choose(); } });
        return el;
    }
}
