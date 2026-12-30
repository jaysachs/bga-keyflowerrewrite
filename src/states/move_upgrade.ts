import { AnimationManager } from "../bgalibs/bga-animations";
import { PendingUse } from "../components/activations";
import { askToConfirm } from "../components/dialogs";
import { MarketComponent } from "../components/market";
import { PanelsComponent } from "../components/panels";
import { TileRulesComponent } from "../components/tilerules";
import { TranslationComponent } from "../components/translation";
import { UpgradeChange, UpgradeView, VillageComponent } from "../components/village";
import { KFGameDatas, KFPlayer, ResourceType, SkillType, VillageTile } from "../kfdata";
import { andList } from "../libs/placement";
import { resourceCounts } from "../libs/resources";
import { ResourceMove, upgradedType, UpgradePayment, UpgradePlan, UpgradeRequest, UpgradeSetup } from "../libs/upgrades";
import { focusInView } from "../libs/utils";
import { BaseState } from "./base";

/** BGA wants "client" in the name of a client state. */
export const MOVE_AND_UPGRADE = 'ClientMoveAndUpgrade';

/** A use that lets you move and upgrade (Home, Stable, Farrier, Wainwright), its workers chosen but not sent. */
export interface MoveAndUpgradeArgs {
    player_id: number;
    /** The tile you're using, and the workers chosen for it. */
    use: PendingUse;
    setup: UpgradeSetup;
    /** What actActivate takes for the use, to send with its moves and upgrades. */
    activate_args: Record<string, unknown>;
}

/**
 * Moving resources and upgrading, the second part of your turn when the tile you use allows it (#78), as
 * in the mockup's "Move, upgrade" step. A client state: the server is still in PlayerTurn, and nothing is
 * sent until you confirm. Tap a resource and then a tile to move it, or an outlined tile to upgrade it, in
 * any order. Going back the way it came gives a resource its moves back. An upgrade you can pay for in
 * more than one way asks how.
 */
export class MoveAndUpgradeState extends BaseState<MoveAndUpgradeArgs> {

    private plan!: UpgradePlan;
    private selected: { tileId: number, resource: ResourceType } | null = null;
    /** The tile being upgraded while you choose how to pay: a tool first, if there's a choice, then resources. */
    private choosing: { tileId: number, skill?: SkillType | null } | null = null;
    private last: number | null = null;
    /** Confirmed and on its way to the server: the plan stays as it is, unless the server refuses it. */
    private sent = false;
    private readonly onTile = (t: VillageTile) => this.tapTile(t.tile_id);
    private readonly onKey = (e: KeyboardEvent) => {
        const typing = (e.target as Element | null)?.closest('input, textarea, [contenteditable="true"]');
        if (e.key == 'Escape' && !typing && !e.defaultPrevented && (this.selected || this.choosing)) { e.preventDefault(); this.stepBack(); }
    };

    constructor(bga: Bga<KFPlayer, KFGameDatas>, animationManager: AnimationManager, private market: MarketComponent, private villages: VillageComponent,
        private translations: TranslationComponent, private panels: PanelsComponent, private tileRules: TileRulesComponent, private say: (text: string) => void) {
        super(bga, animationManager, { player_id: 0, use: { tileId: 0, workers: [] }, setup: { tiles: [], adjacencies: {}, upgradable: {}, skills: [], moves: 0, upgrades: 0 }, activate_args: {} });
    }

    override onEnteringState(args: MoveAndUpgradeArgs, isCurrentPlayerActive: boolean): void {
        this.plan = new UpgradePlan(args.setup);
        this.selected = null;
        this.choosing = null;
        this.last = null;
        this.sent = false;
        this.showUse(args.use);
        this.villages.addHandler(this.onTile);
        document.addEventListener('keydown', this.onKey);
        this.render();
        const village = document.getElementById(`kf_village_${args.player_id}`);
        village?.scrollIntoView({ block: 'nearest' });
        // The picker's button is gone: the keyboard goes to the first thing to do here, not to the top of the page
        focusInView(village?.querySelector<HTMLElement>('button.kf_res_pill') ?? village?.querySelector<HTMLElement>('.kf_tile.kf_selectable')
            ?? document.querySelector<HTMLElement>('#generalactions .bgabutton'));
    }

    /** The turn is over, or restarted: nothing planned is shown any more. */
    override onLeavingState(args: MoveAndUpgradeArgs, isCurrentPlayerActive: boolean): void {
        this.villages.removeHandler(this.onTile);
        document.removeEventListener('keydown', this.onKey);
        void this.villages.setUpgrade(null);
        this.showUse(null);
    }

    // --- once confirmed: everyone gets these, in this state or not (in another window of yours too) ---

    /** The resources moved with a use like Farrier's, one tile at a time (#78). It follows tileActivated. */
    async notif_resourcesMoved(args: { player_id: number, moves: ResourceMove[] }) {
        await this.villages.showMoves(args.player_id, args.moves);
    }

    /** The tiles upgraded with it, and what was paid: resources on the tile, and a tool (yours leaves your stock). */
    async notif_tilesUpgraded(args: { player_id: number, upgrades: UpgradeRequest[] }) {
        await this.villages.showUpgrades(args.player_id, args.upgrades);
        const village = this.bga.gameui.gamedatas.villages[args.player_id];
        if (village?.skills) {
            const left = [...village.skills];
            args.upgrades.forEach(u => { const i = left.findIndex(s => s == u.payment.skill); if (i >= 0) { left.splice(i, 1); } });
            village.skills = left;
            this.panels.updatePrivateRow();
        }
    }

    /** The tile you use shows its workers instead of the outline of a choice: it may not be one to upgrade. */
    private showUse(use: PendingUse | null): void {
        this.market.setPendingUse(use);
        this.villages.setPendingUse(use);
    }

    /** Back to choosing what to do this turn, with the keyboard on the tile you were using. */
    private restart(): void {
        this.bga.states.restoreServerGameState();
        this.focusUsedTile();
    }

    private focusUsedTile(options?: FocusOptions): void {
        const id = this.args.use.tileId;
        document.querySelector<HTMLElement>(`#kf_lot_${id} .kf_lot_tile, #kf_tile_${id}`)?.focus(options);
    }

    private render(change: UpgradeChange = {}): void {
        const view: UpgradeView = { player_id: this.args.player_id, plan: this.plan, upgrading_tile_id: this.choosing?.tileId ?? null, previously_changed_tile_id: this.last,
            selected_resource: this.selected && { tile_id: this.selected.tileId, resource: this.selected.resource },
            onResource: (tileId, resource) => this.tapResource(tileId, resource), onConfirm: () => { void this.confirm(); } };
        void this.villages.setUpgrade(view, change);
        this.bga.statusBar.removeActionButtons();
        const text = this.statusText();
        this.bga.statusBar.setTitle(text);
        this.say(text);
        if (this.choosing) { this.showPayments(); return; }
        // A tap upgrades at once, so this is where to read what the upgraded side does
        if (this.plan.upgrades.length == 1 && !this.selected) {
            document.getElementById('pagemaintitletext')?.append(' ', this.tileRules.button(upgradedType(this.villages.tile(this.plan.upgrades[0]!.tile_id)!.tiletype)));
        }
        this.bga.statusBar.addActionButton(_('Confirm'), () => this.confirm());
        this.bga.statusBar.addActionButton(_('Restart turn'), () => this.restart(), { color: 'alert', classes: 'kf_cancel' });
    }

    // --- what you tap ---

    private tapResource(tileId: number, resource: ResourceType): void {
        if (this.sent) { return; }
        const same = this.selected?.tileId == tileId && this.selected.resource == resource;
        this.selected = same ? null : { tileId, resource };
        this.render();
    }

    private tapTile(tileId: number): void {
        if (this.sent) { return; }
        if (this.selected) {
            const { tileId: from, resource } = this.selected;
            if (!this.plan.destinations(from, resource).has(tileId)) { return; }
            this.plan.move(from, resource, tileId);
            this.selected = null;
            this.last = tileId;
            this.render({ resource_moved: { resource, from_tile_id: from, to_tile_id: tileId } });
            // The keyboard goes with the resource, to move it on or back; Confirm comes just after
            (document.getElementById(`kf_res_${tileId}_${resource}`) ?? document.getElementById(`kf_tile_${tileId}`))?.focus({ preventScroll: true });
        } else if (this.plan.canUpgrade(tileId)) {
            this.choosing = { tileId };
            this.payOrAsk();
        }
    }

    /** Upgrades the tile if there's one way left to pay for it, else asks for the next choice. */
    private payOrAsk(): void {
        const { tileId, skill } = this.choosing!;
        const tools = this.plan.toolOptions(tileId), mixes = this.plan.resourceOptions(tileId);
        const tool = skill !== undefined ? skill : tools.length == 1 ? tools[0]! : undefined;
        if (tool !== undefined) { this.choosing!.skill = tool; }
        if (tool !== undefined && mixes.length == 1) { this.upgrade({ resources: mixes[0]!, skill: tool }); return; }
        this.render();
        document.querySelector<HTMLElement>('#generalactions .kf_pay')?.focus();
    }

    private upgrade(payment: UpgradePayment): void {
        const { tileId } = this.choosing!;
        this.plan.upgrade(tileId, payment);
        this.choosing = null;
        this.last = tileId;
        this.render({ tile_upgraded: tileId });
        document.getElementById(`kf_tile_${tileId}`)?.focus({ preventScroll: true });
    }

    /** Escape or Cancel: out of the choice being made, with the keyboard back where it started. */
    private stepBack(): void {
        const at = this.selected ? `kf_res_${this.selected.tileId}_${this.selected.resource}` : `kf_tile_${this.choosing?.tileId}`;
        this.selected = null;
        this.choosing = null;
        this.render();
        focusInView(document.getElementById(at));
    }

    /** One button for each way to pay, and Cancel. */
    private showPayments(): void {
        const { tileId, skill } = this.choosing!;
        const pay = (text: string, choose: () => void) => this.bga.statusBar.addActionButton(text, choose, { classes: 'kf_pay' });
        if (skill === undefined) {
            this.plan.toolOptions(tileId).forEach(s => pay(`1 ${this.translations.skill(s!)}`, () => { this.choosing!.skill = s; this.payOrAsk(); }));
        } else {
            this.plan.resourceOptions(tileId).forEach(mix => pay(this.counts(mix).join(', '), () => this.upgrade({ resources: mix, skill })));
        }
        this.bga.statusBar.addActionButton(_('Cancel'), () => this.stepBack(), { color: 'alert', classes: 'kf_cancel' });
    }

    private async confirm(): Promise<void> {
        if (this.sent) { return; }
        const left = this.leftText(this.plan.canStillMove() ? this.plan.movesLeft : 0, this.plan.upgradableNow().length ? this.plan.upgradesLeft : 0);
        if (left && !await askToConfirm(this.bga.gameui.format_string(_('${left} left'), { left }), _('Confirm anyway?'))) { return; }
        this.sent = true;
        try {
            await this.bga.actions.performAction('actActivateUpgrade',
                { ...this.args.activate_args,
                  resource_moves: JSON.stringify(this.plan.steps()),
                  tile_upgrades: JSON.stringify(this.plan.upgrades.map(u => { return { tile_id: u.tile_id, resources: u.payment.resources, skill: u.payment.skill } })) });
            this.focusUsedTile({ preventScroll: true });
        } catch (e) {
            this.sent = false;
            throw e;
        }
    }

    // --- what the status bar says ---

    private tileName(tileId: number): string {
        return this.translations.tileName(this.villages.tile(tileId)!.tiletype);
    }

    /** "1 wood", "1 stone" */
    private counts(resources: ResourceType[]): string[] {
        return resourceCounts(resources).map(([r, n]) => `${n} ${this.translations.resource(r)}`);
    }

    /** "2 moves and 1 upgrade", or empty when there's neither. */
    private leftText(moves: number, upgrades: number): string {
        return andList([moves == 1 ? _('1 move') : moves ? this.bga.gameui.format_string(_('${n} moves'), { n: String(moves) }) : '',
            upgrades == 1 ? _('1 upgrade') : upgrades ? this.bga.gameui.format_string(_('${n} upgrades'), { n: String(upgrades) }) : ''].filter(x => x));
    }

    private statusText(): string {
        const plan = this.plan, moves = plan.movesLeft, use = this.args.use.tileId;
        const name = this.translations.tileName((this.market.tile(use) ?? this.villages.tile(use))!.tiletype);
        if (this.choosing) { return this.bga.gameui.format_string(_('Upgrade ${tile}: pay with'), { tile: this.tileName(this.choosing.tileId) }); }
        if (this.selected) {
            const { tileId, resource } = this.selected, so = plan.arrival(tileId, resource), what = this.translations.resource(resource);
            return so
                ? this.bga.gameui.format_string(_('Moving ${resource} from ${tile}: choose a tile. Numbers are moves from there; ${n} left'), { resource: what, tile: this.tileName(so.path[0]!), n: String(moves + so.path.length - 1) })
                : this.bga.gameui.format_string(_('Moving ${resource}: choose a tile. Numbers are moves; ${n} left'), { resource: what, n: String(moves) });
        }
        const left = this.leftText(plan.canStillMove() ? moves : 0, plan.upgradableNow().length ? plan.upgradesLeft : 0);
        if (plan.upgrades.length) {
            // Costs in brackets: "Wainwright (1 stone, 1 iron) and Quarryman (1 pickaxe)"
            const paid = plan.upgrades.map(u => this.bga.gameui.format_string(_('${tile} (${cost})'), { tile: this.tileName(u.tile_id),
                cost: [...this.counts(u.payment.resources), ...(u.payment.skill ? [`1 ${this.translations.skill(u.payment.skill)}`] : [])].join(', ') }));
            return [this.bga.gameui.format_string(_('Not confirmed: upgrade ${tiles}'), { tiles: andList(paid) }), left ? this.bga.gameui.format_string(_('${left} left'), { left }) : ''].filter(x => x).join('. ');
        }
        // Short: BGA keeps the status bar in view only while it's under a fifth of the window's height (phones)
        if (moves > 0) {
            return this.bga.gameui.format_string(plan.upgradesLeft > 1 ? _('${tile}: move resources (${left} left) and upgrade up to ${n} tiles') : _('${tile}: move resources (${left} left) and upgrade a tile'),
                { tile: name, left: this.leftText(moves, 0), n: String(plan.upgradesLeft) });
        }
        return this.bga.gameui.format_string(plan.upgradableNow().length ? _('${tile}: choose an outlined tile to upgrade, or confirm') : _('${tile}: confirm your moves'), { tile: name });
    }
}
