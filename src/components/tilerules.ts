import { TileType } from "../kfdata";
import { logWords } from "../libs/announcer";
import { Html } from "../libs/html";
import { modalDialog } from "./dialogs";
import { TranslationComponent } from "./translation";
import { WordsComponent } from "./words";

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
    text?.setAttribute('aria-label', Array.from(text.querySelectorAll('p, h3, li')).map(el => logWords(el.innerHTML)).join(' '));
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

/**
 * A tile's rules, from the server's descriptions (`translations.tile_descriptions`): what it does, how
 * it's upgraded, how it scores, and notes, whichever it has, one list item each. The `${…}` names in
 * the text become the word and its icon, as in the log ("1 stone", then the stone), so the text
 * teaches the icons on the tiles (WordsComponent).
 */
export class TileRulesComponent {
    private dialog: PopinDialog | undefined;

    public constructor(private translations: TranslationComponent, private words: WordsComponent) {}

    /** The rules as a list, in the order the tile reads: what it does, upgrade, scoring, notes. */
    public list(tiletype: TileType): HTMLElement {
        const d = this.translations.tileDescription(tiletype);
        const parts = [d.summary, d.upgrade, d.scoring, d.notes].filter((s): s is string => !!s);
        return Html.ul({ classes: 'kf_rules' }, ...parts.map(s => Html.li({}, ...this.words.format(s))));
    }

    /** A "Rules" button that shows the tile with its rules in a dialog. */
    public button(tiletype: TileType): HTMLButtonElement {
        // BGA's grey button, as for Pass: a secondary action beside the picker's Bid
        const b = Html.button({ classes: ['bgabutton', 'bgabutton_gray', 'kf_rules_button'], text: _('Rules') });
        b.addEventListener('click', () => this.show(tiletype));
        return b;
    }

    /**
     * The tile large, with its name as the title and its rules beside it (under it on phones). `note` is
     * a line about this tile in particular, under the rules: what's on it, for a village tile.
     */
    public show(tiletype: TileType, note: string = ''): void {
        const name = this.translations.tileName(tiletype);
        const content = Html.div({ classes: 'kf_rules_dialog' },
            Html.div({ classes: 'kf_tile', attrs: { 'data-kf-tile': tiletype, 'aria-hidden': 'true' } }),
            note ? Html.div({}, this.list(tiletype), Html.p({ classes: 'kf_rules_note', text: note })) : this.list(tiletype));
        this.dialog?.destroy();
        this.dialog = new ebg.popindialog();
        this.dialog.create('kf_rules_dialog');
        this.dialog.setTitle(name);
        this.dialog.setContent(content.outerHTML);
        this.dialog.show();
        accessibleDialog(this.dialog, 'kf_rules_dialog');
    }
}
