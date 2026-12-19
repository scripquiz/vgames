// The picture board: tiles, tap / swipe / arrow keys. Rules live in engine.js.

const h = (tag, className) => {
    const el = document.createElement(tag);
    el.className = className;

    return el;
};

const ARROWS = {
    ArrowUp: [0, -1],
    ArrowDown: [0, 1],
    ArrowLeft: [-1, 0],
    ArrowRight: [1, 0],
};

/**
 * @param on   registers a listener that is removed with the game
 * @param onSlide  called with the tapped position; the caller applies the rules
 */
export function createBoard({ on, onSlide, isActive }) {
    const el = h('div', 'sp-board');
    const grid = h('div', 'sp-grid');
    el.appendChild(grid);

    let cols = 3;
    let rows = 3;
    let tiles = [];
    let pieces = [];
    let goldenId = null;
    let pointer = null;

    function render({ flash = false } = {}) {
        tiles.forEach((id, pos) => {
            const piece = pieces[id];
            const x = pos % cols;
            const y = Math.floor(pos / cols);
            const wasHome = piece.dataset.home === '1';
            const home = id === pos;
            piece.style.transform = `translate(${x * 100}%, ${y * 100}%)`;
            piece.dataset.home = home ? '1' : '0';
            if (flash && home && !wasHome && id !== tiles.length - 1) {
                const face = piece.firstElementChild;
                face.classList.remove('sp-face--home');
                void face.offsetWidth;
                face.classList.add('sp-face--home');
            }
        });
        el.classList.toggle('sp-board--golden-off', goldenId === null);
    }

    function set(board) {
        ({ cols, rows } = board);
        tiles = board.tiles;
        goldenId = board.golden ?? null;
        el.classList.remove('sp-board--solved');
        el.style.setProperty('--sp-cols', cols);
        el.style.setProperty('--sp-rows', rows);
        el.style.aspectRatio = `${cols} / ${rows}`;
        grid.textContent = '';

        pieces = tiles.map((_, id) => {
            const piece = h('div', 'sp-tile');
            piece.style.width = `${100 / cols}%`;
            piece.style.height = `${100 / rows}%`;
            const face = h('div', 'sp-face');
            const img = document.createElement('img');
            img.src = board.image;
            img.alt = '';
            img.draggable = false;
            img.style.width = `${cols * 100}%`;
            img.style.height = `${rows * 100}%`;
            img.style.left = `${-(id % cols) * 100}%`;
            img.style.top = `${-Math.floor(id / cols) * 100}%`;
            const number = h('span', 'sp-number');
            number.textContent = id + 1;
            face.append(img, number);
            piece.appendChild(face);
            piece.classList.toggle('sp-tile--gap', id === tiles.length - 1);
            piece.classList.toggle('sp-tile--golden', id === goldenId);
            grid.appendChild(piece);

            return piece;
        });
        render();
    }

    const cellAt = (event) => {
        const box = grid.getBoundingClientRect();
        const x = Math.min(cols - 1, Math.max(0, Math.floor(((event.clientX - box.left) / box.width) * cols)));
        const y = Math.min(rows - 1, Math.max(0, Math.floor(((event.clientY - box.top) / box.height) * rows)));

        return y * cols + x;
    };

    /** The position whose tile would move one step in direction (dx, dy). */
    const behindGap = (dx, dy) => {
        const gap = tiles.indexOf(tiles.length - 1);
        const x = (gap % cols) - dx;
        const y = Math.floor(gap / cols) - dy;

        return x >= 0 && x < cols && y >= 0 && y < rows ? y * cols + x : null;
    };

    on(grid, 'pointerdown', (event) => {
        if (!isActive() || !event.isPrimary) {
            return;
        }
        event.preventDefault();
        pointer = { x: event.clientX, y: event.clientY, cell: cellAt(event) };
        grid.setPointerCapture?.(event.pointerId);
    });
    on(grid, 'pointercancel', () => (pointer = null));
    on(grid, 'pointerup', (event) => {
        const start = pointer;
        pointer = null;
        if (!start || !isActive()) {
            return;
        }

        const mx = event.clientX - start.x;
        const my = event.clientY - start.y;
        if (Math.hypot(mx, my) < 20) {
            onSlide(start.cell);

            return;
        }

        const [dx, dy] = Math.abs(mx) > Math.abs(my) ? [Math.sign(mx), 0] : [0, Math.sign(my)];
        const gap = tiles.indexOf(tiles.length - 1);
        const towardGap = dx
            ? Math.floor(start.cell / cols) === Math.floor(gap / cols) && Math.sign((gap % cols) - (start.cell % cols)) === dx
            : start.cell % cols === gap % cols && Math.sign(Math.floor(gap / cols) - Math.floor(start.cell / cols)) === dy;
        const target = towardGap ? start.cell : behindGap(dx, dy);
        if (target !== null) {
            onSlide(target);
        }
    });

    on(window, 'keydown', (event) => {
        const direction = ARROWS[event.key];
        if (!direction || !isActive() || event.target.closest?.('input, select, textarea')) {
            return;
        }
        event.preventDefault();
        const target = event.repeat ? null : behindGap(...direction);
        if (target !== null) {
            onSlide(target);
        }
    });

    return {
        el,
        set,
        render,
        solve: () => el.classList.add('sp-board--solved'),
        dropGolden: () => {
            pieces[goldenId]?.classList.remove('sp-tile--golden');
            goldenId = null;
        },
        numbers: (show) => el.classList.toggle('sp-board--numbers', show),
    };
}
