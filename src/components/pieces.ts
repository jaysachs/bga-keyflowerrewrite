import { ResourceType, SkillType, WorkerColor } from "../kfdata";
import { Html } from "../libs/html";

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
