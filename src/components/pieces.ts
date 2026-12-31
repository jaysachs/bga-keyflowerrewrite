import { ResourceType, SkillType, WorkerColor } from "../kfdata";
import { Html } from "../libs/html";
import { FlyingPiece } from "../libs/more-animations";
import { panelRect, playerRect } from "../libs/panel-rect";

/** Workers, tools and resources as drawn on the board, for a piece flying from one place to another. */
export class Pieces {
    /** The look of a piece while it flies (MoreAnimations.flyPieces). */
    static readonly FLYING = 'kf_flying';

    /** A worker; 'any' is one whose color only its owner knows. */
    static workerEl(color: WorkerColor | 'any'): HTMLElement {
        return Html.span({ classes: 'kf_worker', attrs: { 'data-kf-color': color } });
    }

    static toolEl(type: SkillType): HTMLElement {
        return Html.span({ classes: 'kf_boat_tool', attrs: { 'data-kf-kind': type } });
    }

    static resourceEl(type: ResourceType): HTMLElement {
        return Html.span({ classes: 'kf_icon_resource', attrs: { 'data-kf-kind': type } });
    }

    /** The workers shown on a tile (`uses`), each flying from where it's drawn to its color in a player's panel. */
    static workersToPanel(uses: HTMLElement | undefined, playerId: number): FlyingPiece[] {
        return Array.from(uses?.querySelectorAll<HTMLElement>('.kf_worker') ?? []).map(w => {
            const color = w.dataset['kfColor'] as WorkerColor;
            return { el: Pieces.workerEl(color), from: w.getBoundingClientRect(), to: panelRect(playerId, `.kf_worker[data-kf-color="${color}"]`) };
        });
    }

    /** Workers a boat in a village gives, each flying from its place on the tile (`from`) to its color in the player's panel, or their village's heading. */
    static passengersToPlayer(workers: (WorkerColor | 'any')[], from: DOMRect[], playerId: number): FlyingPiece[] {
        return workers.map((w, i) => ({ el: Pieces.workerEl(w), from: from[i], to: playerRect(playerId, `.kf_worker[data-kf-color="${w}"]`) }));
    }
}
