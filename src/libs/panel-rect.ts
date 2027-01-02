/**
 * Where a player's panel shows something, for pieces flying to or from it: the item in your own row
 * (e.g. `.kf_worker[data-kf-color="red"]`) when it's drawn, else the player's avatar, else the panel.
 * Undefined when none of them is on screen (the piece then just appears or disappears).
 */
export function panelRect(playerId: number, item?: string): DOMRect | undefined {
    const candidates = [
        item ? document.querySelector(`#overall_player_board_${playerId} .kf_private ${item}`) : null,
        document.getElementById(`avatarwrap_${playerId}`),
        document.getElementById(`overall_player_board_${playerId}`),
    ];
    return candidates.map(c => c?.getBoundingClientRect()).find(r => r && r.width > 0);
}

/** The sides of a box, as getBoundingClientRect gives them. */
export interface Box { left: number; right: number; top: number; bottom: number; }

/** Whether all of `box` can be seen: inside the window (`view`) and not behind `bar`, the status bar, which stays at the top. */
export function isInView(box: Box, view: { width: number, height: number }, bar?: Box): boolean {
    const inside = box.left >= 0 && box.right <= view.width && box.top >= 0 && box.bottom <= view.height;
    const behindBar = !!bar && box.top < bar.bottom && box.bottom > bar.top && box.left < bar.right && box.right > bar.left;
    return inside && !behindBar;
}

/** isInView, for where something is on the page now. */
export function isOnScreen(rect: DOMRect): boolean {
    return rect.width > 0 && isInView(rect, { width: document.documentElement.clientWidth, height: window.innerHeight },
        document.getElementById('page-title')?.getBoundingClientRect());
}

/**
 * As panelRect, but somewhere you can see it land: on phones the panels are far above the villages, so when
 * the panel is off screen it's the player's avatar over their village. If that's off screen too, the panel.
 */
export function playerRect(playerId: number, item?: string): DOMRect | undefined {
    const panel = panelRect(playerId, item);
    if (panel && isOnScreen(panel)) { return panel; }
    const avatar = document.querySelector(`#kf_village_name_${playerId} .kf_avatar`)?.getBoundingClientRect();
    return avatar && isOnScreen(avatar) ? avatar : panel;
}
