import { BgaAnimations } from "../bgalibs/bga-animations";
import { center } from "./utils";

export type AnimationList = (() => Promise<any>)[];

type AnimationManager = InstanceType<typeof BgaAnimations.Manager>;

/** A piece for flyPieces, not on the page yet, and where it goes; without a place to leave or land it doesn't fly. */
export interface FlyingPiece {
    el: HTMLElement;
    from: DOMRect | undefined;
    to: DOMRect | undefined;
}

export class MoreAnimations {

    private animationManager: AnimationManager;
    constructor(animationManager: AnimationManager) {
        this.animationManager = animationManager;
    }

    /** Animations are off in replays and fast mode (BGA), and for players who ask for reduced motion. */
    animationsActive(): boolean {
        return this.animationManager.animationsActive() && !window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    }

    /**
     * Turns a tile, already drawn at its new orientation, in from its old one: always clockwise, as the
     * server counts orientations, from 1 to `arcs`, the steps in a full circle (6 for a hex), so turning
     * from the last to 1 is one step on. Longer turns take a little longer (turnDuration).
     * Resolves at once when animations are off.
     */
    async animateTurn(el: HTMLElement, from: number, to: number, arcs = 6): Promise<void> {
        if (!this.animationsActive() || from == to) {
            return;
        }
        const step = 360 / arcs, start = (from - 1) * step, angle = ((to - from) % arcs + arcs) % arcs * step;
        const turn = el.animate([
            { transform: `rotate(${start}deg)` },
            { transform: `rotate(${start + angle}deg)` },
        ], { duration: this.turnDuration(angle), easing: 'ease-in-out' });
        await turn.finished.catch((e: unknown) => {
            // Cancelled, e.g. the tile was redrawn during the turn: it's already at its orientation.
            if (!(e instanceof DOMException && e.name === 'AbortError')) {
                throw e;
            }
        });
    }

    /**
     * Turns a tile over, already drawn with its new side: the old side (`back`, a copy of the element as it
     * was) turns away, then the new one turns in, lifting a little. Keeps the element's own rotation.
     * Resolves at once when animations are off.
     */
    async turnOver(el: HTMLElement, back: HTMLElement): Promise<void> {
        if (!this.animationsActive()) {
            return;
        }
        const own = getComputedStyle(el).transform, rest = own == 'none' ? '' : own;
        const side = (degrees: number, scale: number) => ({ transform: `perspective(500px) rotateY(${degrees}deg) scale(${scale}) ${rest}` });
        back.removeAttribute('id');
        back.setAttribute('aria-hidden', 'true');
        Object.assign(back.style, { zIndex: '1', pointerEvents: 'none' });
        el.before(back);
        const away = back.animate([side(0, 1), side(90, 1.08)], { duration: 200, easing: 'ease-in', fill: 'both' });
        const into = el.animate([side(-90, 1.08), side(0, 1)], { duration: 200, delay: 200, easing: 'ease-out', fill: 'backwards' });
        await away.finished.catch(() => { /* cancelled: nothing to wait for */ });
        back.remove();
        await into.finished.catch(() => { /* cancelled, e.g. the tile was redrawn */ });
    }

    /** 250 ms for 60 degrees, a little longer for more (a tile that fits fewer ways can turn half round at once). */
    private turnDuration(angle: number): number {
        return 200 + 50 * angle / 60;
    }

    /**
     * Moves an element, already in its new place (`to`, by default where it's drawn now), in from
     * `from`, center to center: it starts slightly larger, as if lifted, and settles. Longer moves
     * take longer, up to 0.9s. Uses the `translate` property, which applies on top of any
     * `transform` the element has (e.g. a rotation).
     */
    async animateMove(el: HTMLElement, from: DOMRect, to: DOMRect = el.getBoundingClientRect()): Promise<void> {
        if (!this.animationsActive()) {
            return;
        }
        const start = center(from), end = center(to);
        const dx = start.x - end.x, dy = start.y - end.y;
        const move = el.animate([
            { translate: `${dx}px ${dy}px`, scale: '1.15', zIndex: 10 },
            { translate: '0 0', scale: '1', zIndex: 10 },
        ], { duration: Math.min(900, 400 + Math.hypot(dx, dy) * 0.6), easing: 'cubic-bezier(.2,.7,.3,1)' });
        await move.finished.catch((e: unknown) => {
            // Cancelled, e.g. the element was redrawn during the move: it's already in its place.
            if (!(e instanceof DOMException && e.name === 'AbortError')) {
                throw e;
            }
        });
    }

    /**
     * Flies a copy of an element from where it's drawn to `to` (center to center), shrinking and fading
     * as it arrives, e.g. workers going back to a player's panel; the element itself is left as it is,
     * for the caller to remove. Resolves at once when animations are off.
     */
    async flyAway(el: Element, to: DOMRect | undefined): Promise<void> {
        const from = el.getBoundingClientRect();
        if (!to || !this.animationsActive() || from.width == 0) {
            return;
        }
        const ghost = el.cloneNode(true) as HTMLElement;
        ghost.removeAttribute('id');
        ghost.querySelectorAll('[id]').forEach(e => e.removeAttribute('id'));
        Object.assign(ghost.style, { position: 'fixed', left: `${from.left}px`, top: `${from.top}px`, width: `${from.width}px`,
            height: `${from.height}px`, margin: '0', zIndex: '10', pointerEvents: 'none', transform: 'none' });
        document.body.appendChild(ghost);
        const start = center(from), end = center(to);
        const dx = end.x - start.x, dy = end.y - start.y;
        const move = ghost.animate([
            { translate: '0 0', scale: '1', opacity: 1 },
            { translate: `${dx}px ${dy}px`, scale: '0.6', opacity: 0.2 },
        ], { duration: Math.min(900, 400 + Math.hypot(dx, dy) * 0.6), easing: 'cubic-bezier(.4,0,.6,1)' });
        await move.finished.catch(() => { /* cancelled: nothing to wait for */ });
        ghost.remove();
    }

    /**
     * Flies small pieces, one just after the other, each from its `from` to its `to` (center to center), then
     * removes them: the caller draws what they become. They fly in front of the page, so a box that scrolls
     * doesn't cut them off. `transientCssClass` is on each piece while it flies, e.g. for its size.
     * They stay where they start for `hold` milliseconds first, so you see where they come from.
     * Resolves at once when animations are off.
     */
    async flyPieces(pieces: FlyingPiece[], transientCssClass: string, hold = 0): Promise<void> {
        if (!this.animationsActive()) {
            return;
        }
        await Promise.all(pieces.map(async ({ el, from, to }, i) => {
            if (!from || from.width == 0 || !to || to.width == 0) { return; }
            el.classList.add(transientCssClass);
            el.setAttribute('aria-hidden', 'true');
            Object.assign(el.style, { position: 'fixed', zIndex: '10', pointerEvents: 'none' });
            document.body.appendChild(el);
            const size = el.getBoundingClientRect().width || to.width;
            const start = center(from), end = center(to), dx = end.x - start.x, dy = end.y - start.y;
            Object.assign(el.style, { left: `${start.x - size / 2}px`, top: `${start.y - size / 2}px` });
            const move = el.animate([
                { translate: '0 0', scale: '1.3' },
                // It lands at the size it has there; a larger place (a player's avatar) doesn't make it grow
                { translate: `${dx}px ${dy}px`, scale: String(Math.min(1, to.width / size)) },
            ], { duration: Math.min(900, 400 + Math.hypot(dx, dy) * 0.6), delay: hold + i * 100, easing: 'cubic-bezier(.4,0,.3,1)', fill: 'both' });
            await move.finished.catch(() => { /* cancelled: nothing to wait for */ });
            el.remove();
        }));
    }

    /** Keeps a message up long enough to read. Also with reduced motion, as it isn't movement; not in replays or fast mode. */
    async timeToRead(millis: number): Promise<void> {
        if (this.animationManager.animationsActive()) { await new Promise(done => setTimeout(done, millis)); }
    }

    async wait(millis: number): Promise<any> {
        return this.animationManager.base.wait(millis);
    }

    async slideAndAttach(elem: HTMLElement, newParent: HTMLElement,
        settings?: {
            bump?: number,
            duration?: number,
            toPlaceholder?: 'on' | 'grow' | 'off',
            fromPlaceholder?: 'on' | 'shrink' | 'off'
        }): Promise<any> {
        if (elem.parentElement == newParent) {
            return Promise.resolve();
        }
        return this.animationManager.slideAndAttach(elem, newParent, settings);
    }

    async slideOutAndDestroy(elem?: HTMLElement | undefined,
        toElement?: HTMLElement | undefined): Promise<any> {
        if (!elem) {
            return Promise.resolve();
        }
        return this.animationManager.slideOutAndDestroy(elem, toElement, {});
    }

    async flash(css: string, elems: (HTMLElement | undefined)[], iterations: number = 2): Promise<any> {
        const on = () => {
            elems.forEach(e => e?.classList.add(css));
            return this.wait(400);
        }
        const off = () => {
            elems.forEach(e => e?.classList.remove(css));
            return this.wait(400);
        }
        const anims: AnimationList = [];
        for (let i = 0; i < iterations; ++i) {
            anims.push(on, off);
        }
        return this.animationManager.playSequentially(anims);
    }

    private async animateAndCommit(anim: Animation): Promise<any> {
        return anim.finished.then(() => anim.commitStyles());
    }

    async rotateTo(el: HTMLElement, degrees: number): Promise<any> {
        if (!this.animationManager.animationsActive()) {
            el.style.transform = el.style.transform + ` rotate(${degrees}deg)`;
            return Promise.resolve(null);
        }
        return this.animateAndCommit(
            el.animate({ transform: [`rotate(${degrees}deg)`] }, { duration: 700 }
            ));
    }

    async slideToObject(el: HTMLElement, target: HTMLElement, duration: number = 500): Promise<any> {
        const targetRect = target.getBoundingClientRect();
        const parRect = el.parentElement!.getBoundingClientRect();
        const newX = targetRect.left - parRect.left;
        const newY = targetRect.top - parRect.top;
        if (!this.animationManager.animationsActive()) {
            el.style.left = newX + "px";
            el.style.top = newY + "px";
            return Promise.resolve(null);
        }
        return this.animateAndCommit(
            el.animate({ left: newX + "px", top: newY + "px" }, { duration: duration })
        );
    }

    async flip(front: HTMLElement, back: HTMLElement, lift: string = 'scale(1.3,1.3) translate(-2.3vw,2.3vw)'): Promise<any> {
        const noflip = ' rotate(0deg)';
        const revflip = ' rotateY(-180deg)';
        const fwdflip = ' rotateY(180deg)';
        if (!this.animationManager.animationsActive()) {
            back.style.transform = fwdflip;
            return Promise.resolve(null);
        }

        // Initial states: the back of the tile is not flipped but the front face is
        const flipStyles = {
            'z-index': 100,
            'position': 'absolute',
            'backface-visibility': 'hidden',
        };
        Object.assign(back.style, flipStyles);
        Object.assign(front.style, flipStyles);

        const liftAndFlip = (el: Element, start: string, end: string) => {
            const anim = el.animate([
                { transform: start },
                { transform: lift + start },
                { transform: lift + end },
                { transform: end },
            ], 800);
            return anim.finished.then(() => anim.commitStyles());
        };
        return this.animationManager.playParallel([
            () => liftAndFlip(front, revflip, noflip),
            () => liftAndFlip(back, noflip, fwdflip),
        ]);
    }

    async fadeOutIn(element: HTMLElement, iterations: number = 1, durationSeconds: number = 0.7): Promise<any> {
        if (!this.animationManager.animationsActive()) {
            return Promise.resolve(null);
        }
        return element.animate({ opacity: [1.0, 0.0, 1.0], offset: [0, 0.5, 1.0] }, // easing: [ "ease-in", "ease-in", "ease-in" ]},
            { duration: durationSeconds * 1000, iterations: iterations }).finished;
    }

    async fadeOut(element: HTMLElement, durationSeconds: number = 0.3): Promise<any> {
        if (!this.animationManager.animationsActive()) {
            element.style.opacity = '0.0';
            return Promise.resolve(null);
        }
        return this.animateAndCommit(
            element.animate({ opacity: [0.0], easing: 'linear' },
                { duration: durationSeconds * 1000 })
        );
    }

    async fadeIn(element: HTMLElement, durationSeconds: number = 0.3): Promise<any> {
        if (!this.animationManager.animationsActive()) {
            element.style.opacity = '';
            return Promise.resolve(null);
        }
        return this.animateAndCommit(
            element.animate({ opacity: [1.0], easing: 'linear' },
                { duration: durationSeconds * 1000 })
        );
    }

    async slideToDefaultPos(element: HTMLElement, durationSeconds: number = 0.5): Promise<any> {
        if (!this.animationManager.animationsActive()) {
            Object.assign(element.style, { left: '0', top: '0' });
            return Promise.resolve(null);
        }
        return this.animateAndCommit(
            element.animate({ left: [0.0], top: [0.0], easing: 'linear' },
                { duration: durationSeconds * 1000 })
        );
    }

    async swapFirstChildren(elem: HTMLElement, other: HTMLElement) {
        const ghost1 = elem.firstElementChild ? null : elem.appendChild(document.createElement('span'));
        const ghost2 = other.firstElementChild ? null : other.appendChild(document.createElement('span'));
        return this.animationManager.swap([elem.firstElementChild as HTMLElement,
        other.firstElementChild as HTMLElement], {})
            .then(() => { ghost1?.remove(); ghost2?.remove(); });
    }

    playInterval(animations: ((i: number) => Promise<any>)[],
        // cast to any is to get access to private field
        interval = (this.animationManager as any).animationSettings.duration / 4) {
        return new Promise<void>((resolve) => {
            if (animations.length === 0) {
                resolve();
                return;
            }
            let index = 0;
            const promises = [
                animations[index]!(index),
            ];
            index++;
            if (!this.animationManager.animationsActive()) {
                interval = 0;
            }
            const intervalId = setInterval(() => {
                if (!this.animationManager.animationsActive()) {
                    while (index < animations.length) {
                        promises.push(animations[index]!(index));
                        index++;
                    }
                }
                if (index >= animations.length) {
                    clearInterval(intervalId);
                    Promise.all(promises).then(() => resolve());
                    return;
                }
                promises.push(animations[index]!(index));
                index++;
            }, interval);
        });
    }
}