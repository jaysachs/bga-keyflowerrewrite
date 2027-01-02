/**
 *------
 * BGA framework: © Gregory Isabelli <gisabelli@boardgamearena.com> & Emmanuel Colin <ecolin@boardgamearena.com>
 * Keyflower implementation : © Adam Dewbery adam.dewbery@gmail.com & Radu Stefan <radu124@gmail.com>
 *
 * This code has been produced on the BGA studio platform for use on http://boardgamearena.com.
 * See http://en.boardgamearena.com/#!doc/Studio for more information.
 * -----
 */

import { DockComponent } from "./components/dock";
import { MarketComponent } from "./components/market";
import { PanelsComponent } from "./components/panels";
import { TileInfoCardComponent, TileContents } from "./components/tileinfocard";
import { TranslationComponent } from "./components/translation";
import { VillageComponent } from "./components/village";
import { WordsComponent } from "./components/words";
import { KFGameDatas, KFPlayer } from "./kfdata";
import { BaseGame } from "./libs/basegame";
import { Html } from "./libs/html";
import { ACTIVE_PLAYERS_CHANGED, activePlayersChanged } from "./states/base";
import { Announcer, isArchive, logWords } from "./libs/announcer";
import { MOVE_AND_UPGRADE, MoveAndUpgradeState } from "./states/move_upgrade";
import { PlayerTurnState } from "./states/player_turn";
import { EndOfSeasonState, PlaceWonTilesState, SelectBoatState, TurnOrderAndUnloadBoatsState } from "./states/end_of_season";
import { SeasonSetupState } from "./states/season_setup";
import { playingPlayerId } from "./libs/players";

/** Our own drawings. BGA preloads only the images directly in img/, so these are preloaded by name. */
const DRAWINGS = [
    'background.webp',
    'meeple-red.svg', 'meeple-yellow.svg', 'meeple-blue.svg', 'meeple-green.svg', 'start-player.svg',
    'season-spring.svg', 'season-summer.svg', 'season-autumn.svg', 'winter.svg',
    'victory-points.svg',
].map(file => `drawings/${file}`);

/** Your steps of tapping small things on tiles, or spots beside them, where a tap that misses isn't about the tile. */
const AIMING_STATES = [MOVE_AND_UPGRADE, 'PlaceWonTiles'];

export class Game extends BaseGame<KFPlayer, KFGameDatas> {

    private translationComponent: TranslationComponent;
    private wordsComponent: WordsComponent;
    private marketComponent: MarketComponent;
    private dockComponent: DockComponent;
    private villageComponent: VillageComponent;
    private panelsComponent: PanelsComponent;
    private tileInfoCardComponent: TileInfoCardComponent;
    private announcer = new Announcer();
    /** Whether you were active when last checked, to say so once when a turn of yours starts. */
    private wasActive = false;

    constructor(bga: Bga<KFPlayer, KFGameDatas>) {
        super(bga);

        this.translationComponent = new TranslationComponent();
        this.wordsComponent = new WordsComponent(this.translationComponent);
        this.wordsComponent.registerFormatters(this.textFormatter);
        this.marketComponent = new MarketComponent(bga, this.translationComponent, this.moreAnimations);
        this.dockComponent = new DockComponent(bga, this.translationComponent);
        this.villageComponent = new VillageComponent(bga, this.translationComponent, this.moreAnimations);
        this.tileInfoCardComponent = new TileInfoCardComponent(bga, this.translationComponent, this.wordsComponent, id => this.tileContents(id), text => this.announcer.say(text));
        this.panelsComponent = new PanelsComponent(bga, this.translationComponent, this.tooltipManager, this.tileInfoCardComponent);
    }

    override async setup(gamedatas: KFGameDatas) {
        super.setup(gamedatas);
        this.bga.images.preloadImages(DRAWINGS);

        this.registerStates();

        this.bga.notifications.setupPromiseNotifications({
            // logger: console.log,
            handlers: [this, ...this.bga.states.getStateClasses()],
            // Each move is said as it starts, in its log line's words (only moves made while you watch)
            onStart: (name: string, msg: string, args: any) => {
                if (msg && !isArchive()) { this.announcer.say(logWords(this.bga.gameui.format_string_recursive(_(msg), args))); }
            },
            onEnd: () => this.logManager.processLogs()
        });

        this.translationComponent.setup(gamedatas.translations);
        const mainElem = this.makeHtml(
            this.marketComponent.setup(),
            this.dockComponent.setup(),
            this.villageComponent.setup());
        this.bga.gameArea.getElement().appendChild(mainElem);
        this.panelsComponent.setup();
        this.showRulesOnTap(mainElem);
        this.tileInfoCardComponent.showOnHover(mainElem);
        this.showSeason(gamedatas.season);
        this.announcer.attach();
        document.addEventListener(ACTIVE_PLAYERS_CHANGED, () => this.announceTurn());
    }

    /**
     * "Your turn", with the status bar's prompt, when a turn of yours starts (or a step where you act, as
     * placing). Read once the state has set the prompt.
     */
    private announceTurn(): void {
        const active = playingPlayerId(this.bga) != null && this.bga.gameui.isCurrentPlayerActive();
        if (active && !this.wasActive) {
            setTimeout(() => {
                const prompt = document.getElementById('pagemaintitletext')?.textContent ?? '';
                this.announcer.say([_('Your turn'), prompt].filter(x => x).join('. '));
            }, 0);
        }
        this.wasActive = active;
    }

    /**
     * A line in the season's color along the status bar's bottom, as in the mockup. The season is named
     * once, in the market's heading. The season the page loaded in, like that heading.
     */
    private showSeason(season: KFGameDatas['season']): void {
        const bar = document.getElementById('page-title');
        if (bar) { bar.dataset['kfSeason'] = season; }
    }

    /**
     * Tapping a tile you can't choose right now (in the market, a village or the boats) shows its card
     * (tileinfocard.ts); a choosable one (.kf_selectable) does what it did. A click of the mouse doesn't:
     * resting it there shows the card already, unless tooltips are off in BGA's preferences. Enter and
     * Space do the same as a tap on village tiles and boats (market tiles are buttons already). Not a tap while you upgrade or place
     * tiles: one that just misses a resource or a spot would cover what you're doing. Resting the mouse on
     * a tile, or holding a finger on it, still shows its card then.
     */
    private showRulesOnTap(main: HTMLElement): void {
        const tileOf = (e: Event) => {
            // The tile itself, or the market button or boat it's in (Enter on the button, a tap on cargo)
            const hit = (e.target as Element | null)?.closest<HTMLElement>('[data-kf-tile], .kf_lot_tile, .kf_boat');
            const tile = hit?.matches('[data-kf-tile]') ? hit : hit?.querySelector<HTMLElement>('[data-kf-tile]');
            return tile && main.contains(tile) && !tile.closest('.kf_selectable') && !hit!.classList.contains('kf_selectable') ? tile : null;
        };
        const aiming = () => this.bga.gameui.isCurrentPlayerActive() && AIMING_STATES.includes(this.bga.gameui.gamedatas.gamestate.name);
        // What pressed: a click by itself doesn't say in every browser. None before the keyboard's or a screen reader's
        let pressed: string | undefined;
        main.addEventListener('pointerdown', e => { pressed = e.pointerType; });
        main.addEventListener('click', e => {
            const tile = tileOf(e), keyboard = e.detail == 0 || !pressed, rests = pressed == 'mouse' && !(this.bga.gameui as any).bHideTooltips;
            pressed = undefined;
            if (tile && (keyboard || !rests && !aiming())) { this.tileInfoCardComponent.toggleCard(tile, keyboard); }
        });
        main.addEventListener('keydown', e => {
            const tile = tileOf(e);
            if (tile && (e.target as Element).getAttribute('role') == 'button' && (e.key == 'Enter' || e.key == ' ')) {
                e.preventDefault();
                this.tileInfoCardComponent.toggleCard(tile, true);
            }
        });
    }

    /** What's on a tile now, for its card: a boat's workers and skills, or a market or village tile's uses and resources. */
    private tileContents(id: number): TileContents {
        const me = playingPlayerId(this.bga), boat = this.dockComponent.boat(id);
        return {
            passengers: boat?.passengers,
            cargo: boat?.cargo,
            uses: (this.marketComponent.tile(id) ?? this.villageComponent.tile(id))?.activations ?? [],
            resources: this.villageComponent.resourceCountsOnTile(id),
            bidColor: this.marketComponent.bidColor(id),
            anyColors: me != null && this.villageComponent.hasTile(me, 'boat4b'),
        };
    }

    /**
     * BGA calls this when a turn starts (before the state's onEnteringState), so the active player may
     * have changed. Changes within a state come to BaseState.onPlayerActivationChange instead.
     */
    onUpdateActionButtons(stateName: string, args: any): void {
        activePlayersChanged();
    }

    private registerStates(): void {
        this.bga.states.register('PlayerTurn', new PlayerTurnState(this.bga, this.animationManager, this.marketComponent, this.villageComponent, this.translationComponent, this.panelsComponent, this.tileInfoCardComponent, this.moreAnimations));
        this.bga.states.register(MOVE_AND_UPGRADE, new MoveAndUpgradeState(this.bga, this.animationManager, this.marketComponent, this.villageComponent, this.translationComponent, this.panelsComponent, this.tileInfoCardComponent, text => this.announcer.say(text)));
        this.bga.states.register('SeasonSetup', new SeasonSetupState(this.bga, this.animationManager, this.marketComponent, this.dockComponent, this.panelsComponent));
        this.bga.states.register('EndOfSeason', new EndOfSeasonState(this.bga, this.animationManager, this.marketComponent, this.villageComponent, this.panelsComponent, this.moreAnimations));
        this.bga.states.register('TurnOrderAndUnloadBoats', new TurnOrderAndUnloadBoatsState(this.bga, this.animationManager, this.marketComponent, this.villageComponent, this.panelsComponent, this.wordsComponent, this.moreAnimations));
        this.bga.states.register('SelectBoat', new SelectBoatState(this.bga, this.animationManager, this.dockComponent, this.panelsComponent, this.translationComponent, this.moreAnimations));
        this.bga.states.register('PlaceWonTiles', new PlaceWonTilesState(this.bga, this.animationManager, this.villageComponent, this.translationComponent));
    }

    private makeHtml(marketEl: HTMLElement, dockEl: HTMLElement, villagesEl: HTMLElement): HTMLElement {
        return Html.div({ id: 'kf_main',
            classes: playingPlayerId(this.bga) == null ? ['kf_is_spectator'] : []},
                marketEl, dockEl, villagesEl
        );
    }
}
