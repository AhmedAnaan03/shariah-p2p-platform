/**
 * The three contract diagrams (PB-64), as data: boxes, straight paths and captions, once for
 * wide screens (left to right, `h`) and once for phones (top to bottom, `v`). FlowDiagram draws
 * them; the words come from copy.json, so the specs only hold geometry and copy keys.
 *
 * A node is { id, x, y, w, h, icon, key? } (key: the highlighted box). A link is
 * { tone, points, dots? }: `points` is a straight polyline, and `dots` is how many dots travel
 * along it (0 for a link that carries no money, such as the asset's pricing). A caption is
 * { x, y, text, tone?, anchor?, wrap? }: `text` names a key in the diagram's `captions` copy.
 * `parts` draws the price bar (capital and return, or cost and markup).
 *
 * They follow the app (issue #97): the conventional loan is held in escrow, released once
 * funded, and repaid monthly with interest; the Murabahah prices a named asset at cost plus a
 * markup fixed once funded, with no purchase or ownership step (none is modelled); the Mudarabah
 * shares profit from approved period reports and lets a loss fall on capital unless it came from
 * negligence or misconduct.
 */

export const DIAGRAMS = {
    conventional: {
        h: {
            width: 1000,
            height: 330,
            nodes: [
                { id: 'investors', x: 20, y: 70, w: 190, h: 64, icon: 'users' },
                { id: 'platform', x: 410, y: 70, w: 190, h: 64, icon: 'lock' },
                { id: 'business', x: 800, y: 70, w: 190, h: 64, icon: 'storefront', key: true },
            ],
            links: [
                {
                    tone: 'capital',
                    points: [
                        [210, 102],
                        [410, 102],
                    ],
                    dots: 1,
                },
                {
                    tone: 'capital',
                    points: [
                        [600, 102],
                        [800, 102],
                    ],
                    dots: 1,
                },
                {
                    tone: 'return',
                    points: [
                        [895, 134],
                        [895, 282],
                        [115, 282],
                        [115, 134],
                    ],
                    dots: 3,
                },
            ],
            captions: [
                { x: 222, y: 58, text: 'capital', tone: 'capital' },
                { x: 612, y: 58, text: 'released', tone: 'capital' },
                { x: 500, y: 316, text: 'returns', tone: 'return', anchor: 'middle' },
            ],
            parts: { x: 330, y: 168, w: 340, h: 40, split: 0.66, labels: ['capitalPart', 'returnPart'] },
        },
        v: {
            width: 360,
            height: 560,
            nodes: [
                { id: 'investors', x: 90, y: 20, w: 180, h: 64, icon: 'users' },
                { id: 'platform', x: 90, y: 156, w: 180, h: 64, icon: 'lock' },
                { id: 'business', x: 90, y: 292, w: 180, h: 64, icon: 'storefront', key: true },
            ],
            links: [
                {
                    tone: 'capital',
                    points: [
                        [180, 84],
                        [180, 156],
                    ],
                    dots: 1,
                },
                {
                    tone: 'capital',
                    points: [
                        [180, 220],
                        [180, 292],
                    ],
                    dots: 1,
                },
                {
                    tone: 'return',
                    points: [
                        [270, 324],
                        [338, 324],
                        [338, 52],
                        [270, 52],
                    ],
                    dots: 3,
                },
            ],
            captions: [
                { x: 196, y: 124, text: 'capital', tone: 'capital' },
                { x: 196, y: 260, text: 'released', tone: 'capital', wrap: 12 },
                { x: 180, y: 470, text: 'returns', tone: 'return', anchor: 'middle', wrap: 40 },
            ],
            parts: { x: 60, y: 388, w: 240, h: 40, split: 0.66, labels: ['capitalPart', 'returnPart'] },
        },
    },
    murabahah: {
        h: {
            width: 1000,
            height: 300,
            nodes: [
                { id: 'asset', x: 20, y: 64, w: 200, h: 76, icon: 'package', key: true },
                { id: 'investors', x: 270, y: 70, w: 190, h: 64, icon: 'users' },
                { id: 'platform', x: 530, y: 70, w: 190, h: 64, icon: 'lock' },
                { id: 'business', x: 790, y: 70, w: 190, h: 64, icon: 'storefront' },
            ],
            links: [
                {
                    tone: 'link',
                    points: [
                        [220, 102],
                        [270, 102],
                    ],
                    dots: 0,
                },
                {
                    tone: 'capital',
                    points: [
                        [460, 102],
                        [530, 102],
                    ],
                    dots: 1,
                },
                {
                    tone: 'capital',
                    points: [
                        [720, 102],
                        [790, 102],
                    ],
                    dots: 1,
                },
                {
                    tone: 'return',
                    points: [
                        [885, 134],
                        [885, 226],
                        [365, 226],
                        [365, 134],
                    ],
                    dots: 3,
                },
            ],
            captions: [
                { x: 120, y: 40, text: 'priced', anchor: 'middle' },
                { x: 472, y: 58, text: 'capital', tone: 'capital' },
                { x: 732, y: 40, text: 'released', tone: 'capital', wrap: 12 },
                { x: 625, y: 262, text: 'returns', tone: 'return', anchor: 'middle' },
            ],
            parts: { x: 30, y: 164, w: 180, h: 36, split: 0.68, labels: ['costPart', null], lock: true, caption: 'fixed' },
        },
        v: {
            width: 360,
            height: 680,
            nodes: [
                { id: 'asset', x: 80, y: 20, w: 200, h: 76, icon: 'package', key: true },
                { id: 'investors', x: 90, y: 168, w: 180, h: 64, icon: 'users' },
                { id: 'platform', x: 90, y: 304, w: 180, h: 64, icon: 'lock' },
                { id: 'business', x: 90, y: 440, w: 180, h: 64, icon: 'storefront' },
            ],
            links: [
                {
                    tone: 'link',
                    points: [
                        [180, 96],
                        [180, 168],
                    ],
                    dots: 0,
                },
                {
                    tone: 'capital',
                    points: [
                        [180, 232],
                        [180, 304],
                    ],
                    dots: 1,
                },
                {
                    tone: 'capital',
                    points: [
                        [180, 368],
                        [180, 440],
                    ],
                    dots: 1,
                },
                {
                    tone: 'return',
                    points: [
                        [270, 472],
                        [338, 472],
                        [338, 200],
                        [270, 200],
                    ],
                    dots: 3,
                },
            ],
            captions: [
                { x: 196, y: 132, text: 'priced', wrap: 14 },
                { x: 196, y: 272, text: 'capital', tone: 'capital' },
                { x: 196, y: 408, text: 'released', tone: 'capital', wrap: 12 },
                { x: 180, y: 640, text: 'returns', tone: 'return', anchor: 'middle', wrap: 44 },
            ],
            parts: { x: 90, y: 532, w: 180, h: 36, split: 0.68, labels: ['costPart', null], lock: true, caption: 'fixed' },
        },
    },
    mudarabah: {
        h: {
            width: 1000,
            height: 400,
            nodes: [
                { id: 'investors', x: 20, y: 40, w: 190, h: 64, icon: 'users' },
                { id: 'business', x: 20, y: 200, w: 190, h: 64, icon: 'storefront' },
                { id: 'venture', x: 360, y: 120, w: 190, h: 64, icon: 'handshake', key: true },
                { id: 'split', x: 640, y: 120, w: 160, h: 64, icon: 'chart-pie-slice' },
                { id: 'investorsShare', x: 850, y: 40, w: 140, h: 64, icon: 'users' },
                { id: 'businessShare', x: 850, y: 200, w: 140, h: 64, icon: 'storefront' },
                { id: 'capital', x: 360, y: 290, w: 190, h: 64, icon: 'coins' },
            ],
            links: [
                {
                    tone: 'capital',
                    points: [
                        [210, 72],
                        [285, 72],
                        [285, 140],
                        [360, 140],
                    ],
                    dots: 1,
                },
                {
                    tone: 'work',
                    points: [
                        [210, 232],
                        [285, 232],
                        [285, 164],
                        [360, 164],
                    ],
                    dots: 1,
                },
                {
                    tone: 'return',
                    points: [
                        [550, 152],
                        [640, 152],
                    ],
                    dots: 1,
                },
                {
                    tone: 'capital',
                    points: [
                        [800, 140],
                        [825, 140],
                        [825, 72],
                        [850, 72],
                    ],
                    dots: 1,
                },
                {
                    tone: 'return',
                    points: [
                        [800, 164],
                        [825, 164],
                        [825, 232],
                        [850, 232],
                    ],
                    dots: 1,
                },
                {
                    tone: 'loss',
                    points: [
                        [455, 184],
                        [455, 290],
                    ],
                    dots: 1,
                },
            ],
            captions: [
                { x: 222, y: 58, text: 'capital', tone: 'capital' },
                { x: 222, y: 258, text: 'work', tone: 'work' },
                { x: 562, y: 108, text: 'profit', tone: 'return', wrap: 12 },
                { x: 850, y: 28, text: 'investorsShare', tone: 'capital' },
                { x: 850, y: 290, text: 'businessShare', tone: 'return' },
                { x: 572, y: 316, text: 'loss', tone: 'loss', wrap: 34 },
            ],
        },
        v: {
            width: 360,
            height: 740,
            nodes: [
                { id: 'investors', x: 10, y: 20, w: 160, h: 64, icon: 'users' },
                { id: 'business', x: 190, y: 20, w: 160, h: 64, icon: 'storefront' },
                { id: 'venture', x: 90, y: 160, w: 180, h: 64, icon: 'handshake', key: true },
                { id: 'split', x: 90, y: 300, w: 180, h: 64, icon: 'chart-pie-slice' },
                { id: 'investorsShare', x: 10, y: 450, w: 160, h: 64, icon: 'users' },
                { id: 'businessShare', x: 190, y: 450, w: 160, h: 64, icon: 'storefront' },
                { id: 'capital', x: 90, y: 590, w: 180, h: 64, icon: 'coins' },
            ],
            links: [
                {
                    tone: 'capital',
                    points: [
                        [90, 84],
                        [90, 122],
                        [150, 122],
                        [150, 160],
                    ],
                    dots: 1,
                },
                {
                    tone: 'work',
                    points: [
                        [270, 84],
                        [270, 122],
                        [210, 122],
                        [210, 160],
                    ],
                    dots: 1,
                },
                {
                    tone: 'return',
                    points: [
                        [180, 224],
                        [180, 300],
                    ],
                    dots: 1,
                },
                {
                    tone: 'capital',
                    points: [
                        [150, 364],
                        [150, 407],
                        [90, 407],
                        [90, 450],
                    ],
                    dots: 1,
                },
                {
                    tone: 'return',
                    points: [
                        [210, 364],
                        [210, 407],
                        [270, 407],
                        [270, 450],
                    ],
                    dots: 1,
                },
                {
                    tone: 'loss',
                    points: [
                        [270, 192],
                        [354, 192],
                        [354, 622],
                        [270, 622],
                    ],
                    dots: 1,
                },
            ],
            captions: [
                { x: 10, y: 114, text: 'capital', tone: 'capital' },
                { x: 290, y: 114, text: 'work', tone: 'work' },
                { x: 196, y: 260, text: 'profit', tone: 'return', wrap: 12 },
                { x: 10, y: 440, text: 'investorsShare', tone: 'capital' },
                { x: 190, y: 440, text: 'businessShare', tone: 'return' },
                { x: 180, y: 690, text: 'loss', tone: 'loss', anchor: 'middle', wrap: 40 },
            ],
        },
    },
};
