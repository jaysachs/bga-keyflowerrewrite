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
import { tileIdOf, TileRulesComponent, TileContents } from "./components/tilerules";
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

export class Game extends BaseGame<KFPlayer, KFGameDatas> {

    private translationComponent: TranslationComponent;
    private wordsComponent: WordsComponent;
    private marketComponent: MarketComponent;
    private dockComponent: DockComponent;
    private villageComponent: VillageComponent;
    private panelsComponent: PanelsComponent;
    private tileRulesComponent: TileRulesComponent;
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
        this.tileRulesComponent = new TileRulesComponent(bga, this.translationComponent, this.wordsComponent, id => this.tileContents(id));
        this.panelsComponent = new PanelsComponent(bga, this.translationComponent, this.tooltipManager, this.tileRulesComponent);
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
        this.tileRulesComponent.showOnHover(mainElem);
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
     * Tapping a tile you can't choose right now (in the market, a village or the boats) shows its rules,
     * as the mockup's tile dialog does; a choosable one (.kf_selectable) does what it did. Enter and
     * Space do the same on village tiles and boats (market tiles are buttons already).
     */
    private showRulesOnTap(main: HTMLElement): void {
        const tileOf = (e: Event) => {
            // The tile itself, or the market button or boat it's in (Enter on the button, a tap on cargo)
            const hit = (e.target as Element | null)?.closest<HTMLElement>('[data-kf-tile], .kf_lot_tile, .kf_boat');
            const tile = hit?.matches('[data-kf-tile]') ? hit : hit?.querySelector<HTMLElement>('[data-kf-tile]');
            return tile && main.contains(tile) && !tile.closest('.kf_selectable') && !hit!.classList.contains('kf_selectable') ? tile : null;
        };
        main.addEventListener('click', e => {
            const tile = tileOf(e);
            if (tile) { this.tileRulesComponent.show(tile.dataset['kfTile']!, tileIdOf(tile)); }
        });
        main.addEventListener('keydown', e => {
            const tile = tileOf(e);
            if (tile && (e.target as Element).getAttribute('role') == 'button' && (e.key == 'Enter' || e.key == ' ')) {
                e.preventDefault();
                this.tileRulesComponent.show(tile.dataset['kfTile']!, tileIdOf(tile));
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
        this.bga.states.register('PlayerTurn', new PlayerTurnState(this.bga, this.animationManager, this.marketComponent, this.villageComponent, this.translationComponent, this.panelsComponent, this.tileRulesComponent, this.moreAnimations));
        this.bga.states.register(MOVE_AND_UPGRADE, new MoveAndUpgradeState(this.bga, this.animationManager, this.marketComponent, this.villageComponent, this.translationComponent, this.panelsComponent, this.tileRulesComponent, text => this.announcer.say(text)));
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
