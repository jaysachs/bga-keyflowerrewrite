import { ANNOUNCER_ID } from "../libs/announcer";
import { Html } from "../libs/html";

/**
 * Makes a BGA dialog, just shown, a modal one named by its title: BGA's popin isn't announced as a
 * dialog and lets you out to the page behind it. Tab goes round `controls`, the page behind can't be
 * reached, and Escape calls `onEscape`. Returns what closes it and puts the focus back where it was.
 */
export function modalDialog(dialog: PopinDialog, box: HTMLElement, role: 'dialog' | 'alertdialog', controls: HTMLElement[], onEscape: () => void): () => void {
    const opener = document.activeElement as HTMLElement | null;
    box.setAttribute('role', role);
    box.setAttribute('aria-modal', 'true');
    box.setAttribute('aria-labelledby', `${box.id}_title`);
    // Everything behind it, apart from the announcer (moves are still said)
    const behind = Array.from(document.body.children).filter((el): el is HTMLElement =>
        el instanceof HTMLElement && el != box && !el.inert && el.id != ANNOUNCER_ID);
    behind.forEach(el => { el.inert = true; });
    box.addEventListener('keydown', e => {
        if (e.key == 'Escape') { e.preventDefault(); onEscape(); }
        // BGA's page is around the game's, so inert alone lets Tab out. From the text, Tab goes to the first control, Shift+Tab to the last
        if (e.key == 'Tab') {
            e.preventDefault();
            const at = controls.indexOf(document.activeElement as HTMLElement), n = controls.length;
            controls[e.shiftKey ? (at <= 0 ? n - 1 : at - 1) : (at + 1) % n]?.focus();
        }
    });
    return () => {
        behind.forEach(el => { el.inert = false; });
        dialog.destroy();
        // What opened it may have been drawn again meanwhile (another player's move)
        const back = opener?.isConnected ? opener : opener?.id ? document.getElementById(opener.id) : null;
        back?.focus({ preventScroll: true });
    };
}

/**
 * Asks before something you may not have meant: what it's about as the title, the question, and Cancel
 * and Confirm. BGA's own (dialogs.confirmation) always says "Are you sure ?", "Please, no" and "I confirm".
 * Escape cancels, and the keyboard starts on Cancel.
 */
export function askToConfirm(title: string, question: string): Promise<boolean> {
    return new Promise(resolve => {
        const dialog = new ebg.popindialog();
        dialog.create('kf_confirm_dialog');
        dialog.setTitle(title);
        dialog.setContent(Html.div({ classes: 'kf_confirm_dialog' },
            Html.p({ id: 'kf_confirm_question', text: question }),
            Html.div({ classes: 'kf_confirm_buttons' },
                Html.button({ id: 'kf_confirm_no', classes: ['bgabutton', 'bgabutton_gray'], attrs: { type: 'button' }, text: _('Cancel') }),
                Html.button({ id: 'kf_confirm_yes', classes: ['bgabutton', 'bgabutton_blue'], attrs: { type: 'button' }, text: _('Confirm') }))).outerHTML);
        dialog.hideCloseIcon();
        dialog.show();
        const no = document.getElementById('kf_confirm_no')!, yes = document.getElementById('kf_confirm_yes')!;
        const box = document.getElementById('popin_kf_confirm_dialog')!;
        box.setAttribute('aria-describedby', 'kf_confirm_question');
        const answer = (sure: boolean) => { close(); resolve(sure); };
        const close = modalDialog(dialog, box, 'alertdialog', [no, yes], () => answer(false));
        no.addEventListener('click', () => answer(false));
        yes.addEventListener('click', () => answer(true));
        no.focus({ preventScroll: true });
    });
}
