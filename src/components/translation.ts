import type { KFGameDatas, ResourceType, Season, SkillType, TileType, WorkerColor } from "../kfdata";
import { TileDescription, tileDescriptions } from "./tiledescs";

/**
 * Names in the player's language, from the server's tables (`gamedatas.translations`). It has no
 * HTML of its own; components that show names are constructed with it. Gets the tables in
 * setup(), so it can be created before the game data arrives. Each name falls back to the raw value
 * (e.g. "keystonequarry", "blue") if the server sent none for it.
 */
export class TranslationComponent {

    private translations: KFGameDatas['translations'] = {
        tiles: {},
        resources: {},
        skills: {},
        colors: {},
        seasons: {}
    };

    public setup(translations: KFGameDatas['translations']): void {
        this.translations = translations;
    }

    public tileDescription(tiletype: TileType): TileDescription {
        // Already translated: tileDescriptions() calls _() when it builds them
        const desc = tileDescriptions()[tiletype];
        return { summary: desc?.summary ?? '', upgrade: desc?.upgrade ?? '', scoring: desc?.scoring ?? '', notes: desc?.notes ?? '' };
    }

    /** A tile's name, e.g. "Keystone quarry". */
    public tileName(tiletype: TileType): string {
        return this.translated(this.translations.tiles[tiletype], tiletype);
    }

    /** What a tile is called as a button, e.g. "Keystone quarry tile": without the word, a screen reader only says "Keystone quarry, button". */
    public tileLabel(tiletype: TileType): string {
        return _('${tile} tile').replace('${tile}', this.tileName(tiletype));
    }

    /**
     * A control's name for screen readers, its parts as sentences: what it is, then what there is to know
     * ("Home 3 tile. Road north-east to Quarryman. Opens its rules."). All in the name, not in
     * aria-describedby: after a description, VoiceOver also tells you to press a shortcut for more content.
     */
    public spoken(...parts: string[]): string {
        return parts.filter(x => x).map(x => /[.!?]$/.test(x) ? x : `${x}.`).join(' ');
    }

    /** Part of a tile's name while it's the chosen one (aria-pressed says "toggle button", and that choosing it again deselects it). */
    public chosen(): string {
        return _('Chosen');
    }

    /** The last part of a tile's name when choosing it opens its rules. */
    public opensRules(): string {
        return _('Opens its rules');
    }

    /** A worker color, e.g. "blue". */
    public color(color: WorkerColor): string {
        return this.translated(this.translations.colors[color], color);
    }

    /** A season, e.g. "Autumn" (the server's "fall"). */
    public season(season: Season): string {
        return this.translated(this.translations.seasons[season], season);
    }

    /** A resource, e.g. "stone". */
    public resource(resource: ResourceType): string {
        return this.translated(this.translations.resources[resource], resource);
    }

    /** A tool (skill tile), e.g. "pickaxe". */
    public skill(skill: SkillType): string {
        return this.translated(this.translations.skills[skill], skill);
    }

    private translated(s: string | undefined, fallback: string = ""): string {
        return s ? _(s) : fallback;
    }
}
