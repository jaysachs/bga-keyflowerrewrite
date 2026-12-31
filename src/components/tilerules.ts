import { Activations, ResourceType, SkillType, TileType, WorkerColor } from "../kfdata";
import { logWords } from "../libs/announcer";
import { Child, Html } from "../libs/html";
import { activationRows, activationSummary, nextUse } from "./activations";
import { modalDialog } from "./dialogs";
import { TranslationComponent } from "./translation";
import { COLORS, countsOf, SKILLS, WordsComponent } from "./words";

/**
 * Makes a BGA dialog of rules, just shown, usable with a screen reader and the keyboard: a modal one
 * (modalDialog), with a name for its close icon. Focus moves to its text, so it's read with the title;
 * Escape or Close closes it.
 */
export function accessibleDialog(dialog: PopinDialog, id: string): void {
    const box = document.getElementById(`popin_${id}`);
    if (!box) { return; }
    // Around the text, a short name: VoiceOver says the nearest named group around what gets the focus, which
    // was BGA's frame, "Table #1025910", before any of the rules
    const contents = document.getElementById(`popin_${id}_contents`);
    contents?.setAttribute('role', 'group');
    contents?.setAttribute('aria-label', _('Rules'));
    // The text as the focused group's name, so it's read at once; its lines are still there to go through
    const text = contents?.firstElementChild as HTMLElement | null | undefined;
    text?.setAttribute('role', 'group');
    text?.setAttribute('aria-label', Array.from(text.querySelectorAll('p, h3, li')).map(el => logWords(el.innerHTML)).map(t => /[.!?]$/.test(t) ? t : `${t}.`).join(' '));
    if (text) { text.tabIndex = -1; }
    const x = document.getElementById(`popin_${id}_close`);
    x?.setAttribute('role', 'button');
    x?.setAttribute('aria-label', _('Close'));
    const close = modalDialog(dialog, box, 'dialog', x ? [x] : [], () => close());
    dialog.replaceCloseCallback(close);
    // Space too: it's a link, which only Enter activates
    x?.addEventListener('keydown', e => { if (e.key == ' ') { e.preventDefault(); close(); } });
    text?.focus({ preventScroll: true });
}

/** What's on a tile now, for its card: its uses this season, its resources, and a boat's passengers and cargo. */
export interface TileContents {
    uses?: Activations;
    resources?: [ResourceType, number][];
    passengers?: WorkerColor[] | undefined;
    cargo?: SkillType[] | undefined;
    /** The color its bids give a market tile. */
    bidColor?: WorkerColor | null;
    /** Whether you may use it with any colors (your boat 4b). */
    anyColors?: boolean;
}

/** How long the mouse rests on a tile before its card shows. */
const HOVER_MS = 500;

/**
 * A tile's rules, from the server's descriptions (`translations.tile_descriptions`): what it does, how
 * it's upgraded, how it scores, and notes, whichever it has, one list item each. The `${…}` names in
 * the text become the word and its icon, as in the log ("1 stone", then the stone), so the text
 * teaches the icons on the tiles (WordsComponent).
 */
export class TileRulesComponent {
    private dialog: PopinDialog | undefined;
    private card: HTMLElement | undefined;
    private hoverTimer: number | undefined;
    /** By its id: a redrawn tile under the mouse is still the same one. */
    private hovered: Element | string | null = null;
    /** The tile last clicked: its card stays away until the mouse rests on another, as you're acting on it. */
    private clicked: Element | string | null = null;

    /** `contents` says what's on a tile now, by its id. */
    public constructor(private bga: Bga, private translations: TranslationComponent, private words: WordsComponent, private contents: (tileId: number) => TileContents) {}

    /** The rules as a list, in the order the tile reads: what it does, upgrade, scoring, notes. */
    public list(tiletype: TileType): HTMLElement {
        const d = this.translations.tileDescription(tiletype);
        const parts = [d.summary, d.upgrade, d.scoring, d.notes].filter((s): s is string => !!s);
        return Html.ul({ classes: 'kf_rules' }, ...parts.map(s => Html.li({}, ...this.words.format(s))));
    }

    /**
     * What's on the tile now, one line each: how it's been used this season, what the next use takes, and
     * its resources, or a boat's workers and skills. Each in words too. Undefined when there's nothing to say.
     */
    private renderedContents(tileId: number | undefined): HTMLElement | undefined {
        const s = tileId ? this.contents(tileId) : {};
        const line = (label: string, ...value: Child[]) => Html.li({}, Html.span({ classes: 'kf_state_label', text: label }), Html.span({ classes: 'kf_sr_only', text: ': ' }), Html.span({ classes: 'kf_state_value' }, ...value));
        const lines: HTMLElement[] = [];
        if (s.uses?.length) {
            const next = nextUse(s.uses, s.anyColors ?? false, s.bidColor);
            const colors = new Set(s.uses.flat());
            // The color in words too, beside the workers (for screen readers, the whole sentence instead)
            const word = colors.size == 1 ? Html.span({ text: this.translations.color([...colors][0]!), attrs: { 'aria-hidden': 'true' } }) : undefined;
            lines.push(line(_('Used'), activationRows(s.uses), word, Html.span({ classes: 'kf_sr_only', text: activationSummary(s.uses, c => this.translations.color(c)).replace(`${_('Used')} `, '') })));
            lines.push(line(_('Next use'), ...(next ? this.nextText(next) : [_('None: 6 workers at most')])));
        }
        const on: Child[][] = [
            ...(s.resources ?? []).map(([r, n]) => [`${n} `, this.words.resource(r)]),
            ...countsOf(s.passengers ?? [], COLORS).map(([c, n]) => [`${n} `, this.words.color(c)]),
            ...countsOf(s.cargo ?? [], SKILLS).map(([k, n]) => [this.words.skillCount(n, k)]),
        ];
        if (on.length) {
            lines.push(line(_('On it'), ...on.flatMap((item, i) => [i ? ' ' : '', Html.span({ classes: 'kf_nowrap' }, ...item, i < on.length - 1 ? ',' : '')])));
        }
        return lines.length ? Html.ul({ classes: 'kf_tile_state' }, ...lines) : undefined;
    }

    /** "3–4 red" with the red meeple, or "3–4" with the white one for any colors. */
    private nextText(next: { min: number, max: number, color: WorkerColor | null }): Child[] {
        return [Html.span({ classes: 'kf_nowrap' }, next.min == next.max ? `${next.min} ` : `${next.min}–${next.max} `,
            next.color ? this.words.color(next.color) : this.words.anyWorkers())];
    }

    /**
     * Resting the mouse on a tile shows its card beside it: the name, the rules and what's on it. The same
     * as its dialog, which the keyboard, screen readers and touch use, so it's hidden from screen readers.
     * It goes when the mouse leaves, and on a click, a key or scrolling. Not when tooltips are off in BGA's preferences.
     */
    public showOnHover(main: HTMLElement): void {
        const hide = () => { window.clearTimeout(this.hoverTimer); this.card?.remove(); this.card = undefined; };
        main.addEventListener('pointerover', e => {
            if (e.pointerType != 'mouse') { return; }
            const target = e.target as Element;
            const tile = target.closest<HTMLElement>('.kf_tile[data-kf-tile]') ?? target.closest('.kf_lot_tile')?.querySelector<HTMLElement>('[data-kf-tile]') ?? null;
            const key = tile?.id || tile;
            if (key == this.hovered) { return; }
            hide();
            this.hovered = key;
            if (key && key != this.clicked) { this.clicked = null; }
            if (tile && key != this.clicked && !(this.bga.gameui as any).bHideTooltips) {
                this.hoverTimer = window.setTimeout(() => { if (tile.isConnected) { this.showCard(tile); } }, HOVER_MS);
            }
        });
        main.addEventListener('pointerdown', () => { this.clicked = this.hovered; });
        main.addEventListener('pointerleave', () => { hide(); this.hovered = null; });
        ['pointerdown', 'keydown', 'scroll'].forEach(type => window.addEventListener(type, hide, { capture: true, passive: true }));
    }

    private showCard(tile: HTMLElement): void {
        const type = tile.dataset['kfTile']!;
        const card = this.card = Html.div({ classes: 'kf_tile_card', attrs: { 'aria-hidden': 'true' } },
            Html.h3({ text: this.translations.tileName(type) }), this.list(type), this.renderedContents(tileIdOf(tile)));
        document.body.append(card);
        // Beside the tile, on the side with more room, and within the window
        const at = tile.getBoundingClientRect(), box = card.getBoundingClientRect(), gap = 10;
        const width = document.documentElement.clientWidth, height = window.innerHeight;
        const left = width - at.right >= at.left ? at.right + gap : at.left - gap - box.width;
        card.style.left = `${Math.max(gap, Math.min(left, width - box.width - gap))}px`;
        card.style.top = `${Math.max(gap, Math.min(at.top + (at.height - box.height) / 2, height - box.height - gap))}px`;
    }

    /** A "Rules" button that shows the tile with its rules in a dialog, and what's on it when `tileId` is given. */
    public button(tiletype: TileType, tileId?: number): HTMLButtonElement {
        // BGA's grey button, as for Pass: a secondary action beside the picker's Bid
        const b = Html.button({ classes: ['bgabutton', 'bgabutton_gray', 'kf_rules_button'], text: _('Rules') });
        b.addEventListener('click', () => this.show(tiletype, tileId));
        return b;
    }

    /**
     * The tile large, with its name as the title and its rules beside it (under it on phones), then
     * what's on this tile in particular now, when `tileId` is given.
     */
    public show(tiletype: TileType, tileId?: number): void {
        const name = this.translations.tileName(tiletype);
        const content = Html.div({ classes: 'kf_rules_dialog' },
            Html.div({ classes: 'kf_tile', attrs: { 'data-kf-tile': tiletype, 'aria-hidden': 'true' } }),
            Html.div({}, this.list(tiletype), this.renderedContents(tileId)));
        this.dialog?.destroy();
        this.dialog = new ebg.popindialog();
        this.dialog.create('kf_rules_dialog');
        this.dialog.setTitle(name);
        this.dialog.setContent(content.outerHTML);
        this.dialog.show();
        accessibleDialog(this.dialog, 'kf_rules_dialog');
    }
}

/** The id of a tile drawn in the market, a village or the boats; a picture of a kind of tile has none. */
export function tileIdOf(tile: HTMLElement): number | undefined {
    return Number(tile.dataset['kfTileId']) || undefined;
}
