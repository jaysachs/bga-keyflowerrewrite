import { askToConfirm } from "../components/dialogs";
import { TileRulesComponent } from "../components/tilerules";
import { TranslationComponent } from "../components/translation";
import { UpgradeChange, UpgradeView, VillageComponent } from "../components/village";
import { KFGameDatas, KFPlayer, ResourceType, SkillType, VillageTile } from "../kfdata";
import { andList } from "../libs/placement";
import { resourceCounts } from "../libs/resources";
import { ResourceMove, Upgrade, upgradedType, UpgradePayment, UpgradePlan, UpgradeSetup } from "../libs/upgrades";
import { focusInView } from "../libs/utils";

/** A use that lets you move and upgrade (Home, Stable, Farrier, Wainwright), its workers chosen but not sent. */
export interface MoveAndUpgradeArgs {
    playerId: number;
    /** The tile you're using. */
    name: string;
    setup: UpgradeSetup;
    /** Sends the use with its moves and upgrades. */
    confirm(moves: ResourceMove[], upgrades: Upgrade[]): Promise<void>;
    /** Back to choosing what to do this turn. */
    restart(): void;
}

/**
 * Moving resources and upgrading, the second part of your turn when the tile you use allows it (#78), as
 * in the mockup's "Move, upgrade" step. Nothing is sent until you confirm: tap a resource and then a
 * tile to move it, or an outlined tile to upgrade it, in any order. Going back the way it came gives a
 * resource its moves back. An upgrade you can pay for in more than one way asks how.
 */
export class MoveAndUpgrade {

    private plan: UpgradePlan;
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

    constructor(private bga: Bga<KFPlayer, KFGameDatas>, private villages: VillageComponent, private translations: TranslationComponent,
        private tileRules: TileRulesComponent, private say: (text: string) => void, private args: MoveAndUpgradeArgs) {
        this.plan = new UpgradePlan(args.setup);
        villages.addHandler(this.onTile);
        document.addEventListener('keydown', this.onKey);
        this.render();
        const village = document.getElementById(`kf_village_${args.playerId}`);
        village?.scrollIntoView({ block: 'nearest' });
        // The picker's button is gone: the keyboard goes to the first thing to do here, not to the top of the page
        focusInView(village?.querySelector<HTMLElement>('button.kf_res_pill') ?? village?.querySelector<HTMLElement>('.kf_tile.kf_selectable')
            ?? document.querySelector<HTMLElement>('#generalactions .bgabutton'));
    }

    /** The turn is over, or restarted: nothing planned is shown any more. */
    public stop(): void {
        this.villages.removeHandler(this.onTile);
        document.removeEventListener('keydown', this.onKey);
        void this.villages.setUpgrade(null);
    }

    private render(change: UpgradeChange = {}): void {
        const view: UpgradeView = { player_id: this.args.playerId, plan: this.plan, upgrading_tile_id: this.choosing?.tileId ?? null, previously_changed_tile_id: this.last,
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
        this.bga.statusBar.addActionButton(_('Restart turn'), () => this.args.restart(), { color: 'alert', classes: 'kf_cancel' });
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
            await this.args.confirm(this.plan.steps(), this.plan.upgrades);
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
        const plan = this.plan, moves = plan.movesLeft, name = this.args.name;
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
