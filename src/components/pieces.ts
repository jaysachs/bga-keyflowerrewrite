import { ResourceType, SkillType, WorkerColor } from "../kfdata";
import { Html } from "../libs/html";
import { FlyingPiece } from "../libs/more-animations";
import { panelRect } from "../libs/panel-rect";

/** One worker, tool or resource as drawn on the board, for a piece flying from one place to another. */

export function workerPiece(color: WorkerColor): HTMLElement {
    return Html.span({ classes: 'kf_worker', attrs: { 'data-kf-color': color } });
}

export function toolPiece(type: SkillType): HTMLElement {
    return Html.span({ classes: 'kf_boat_tool', attrs: { 'data-kf-kind': type } });
}

export function resourcePiece(type: ResourceType): HTMLElement {
    return Html.span({ classes: 'kf_icon_resource', attrs: { 'data-kf-kind': type } });
}

/** The workers shown on a tile (`uses`), each flying from where it's drawn to its color in a player's panel. */
export function workersToPanel(uses: HTMLElement | undefined, playerId: number): FlyingPiece[] {
    return Array.from(uses?.querySelectorAll<HTMLElement>('.kf_worker') ?? []).map(w => {
        const color = w.dataset['kfColor'] as WorkerColor;
        return { el: workerPiece(color), from: w.getBoundingClientRect(), to: panelRect(playerId, `.kf_worker[data-kf-color="${color}"]`) };
    });
}
