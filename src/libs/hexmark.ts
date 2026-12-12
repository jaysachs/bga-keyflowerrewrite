/** The hex's corners in a 100 x 100 box, from the top-left clockwise: side `dir` (1 north, clockwise) starts at corner `dir - 1`. */
const CORNERS = ['25,0', '75,0', '100,50', '75,100', '25,100', '0,50'];

/**
 * The line's path: the whole hex, or without its `open` sides (directions, 1 north then clockwise). With
 * every side open there would be nothing left to show that the tile is chosen or unconfirmed, so then it's whole.
 */
export function hexPath(open: number[] = []): string {
    const drawn = [0, 1, 2, 3, 4, 5].filter(side => !open.includes(side + 1));
    if (drawn.length == 0 || drawn.length == 6) { return `M${CORNERS.join('L')}Z`; }
    // From a side after an open one, so sides next to each other make one line
    const first = drawn.find(side => !drawn.includes((side + 5) % 6))!;
    return [0, 1, 2, 3, 4, 5].map(i => (first + i) % 6).filter(side => drawn.includes(side))
        .map(side => `${drawn.includes((side + 5) % 6) ? '' : `M${CORNERS[side]}`}L${CORNERS[(side + 1) % 6]}`).join('');
}

/**
 * The line around a tile you can choose, or have chosen, as in the mockup: blue (#1d5ea8, 3px; 6px when
 * chosen) over a white edge, on the hex's own edge. An SVG over the tile (the tile itself is clipped
 * to its hex, which would cut a line or glow off), drawn at the same width whatever the tile's size.
 * `open` sides are left out (hexPath).
 */
export function hexMark(selected: boolean, open: number[] = []): SVGSVGElement {
    const ns = 'http://www.w3.org/2000/svg';
    const svg = document.createElementNS(ns, 'svg');
    svg.setAttribute('class', selected ? 'kf_hexmark kf_selected' : 'kf_hexmark');
    svg.setAttribute('viewBox', '0 0 100 100');
    svg.setAttribute('preserveAspectRatio', 'none');
    svg.setAttribute('aria-hidden', 'true');
    for (const cls of ['kf_hexmark_under', 'kf_hexmark_line']) {
        const p = document.createElementNS(ns, 'path');
        p.setAttribute('d', hexPath(open));
        p.setAttribute('class', cls);
        svg.append(p);
    }
    return svg;
}
