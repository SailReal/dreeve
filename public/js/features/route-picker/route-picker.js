import {dispatchCommand} from "../../utils";
import {showToast} from "../../components/toast";
import {createAdminLeafletMap} from "../maps/admin-leaflet-map";

// Must match the values of App\Domain\Activity\Route\Picker\RoutePickerDecision.
const LIKE = 'like';
const SUPER_LIKE = 'superLike';
const NOPE = 'nope';

const SWIPE_THRESHOLD_RATIO = 0.3;
const SUPER_LIKE_THRESHOLD_RATIO = 0.25;
const FLY_OUT_DURATION_MS = 300;
const ROUTE_COLOR = '#F26722';

const MAP_PADDING = [24, 24];
const renderedMaps = new WeakMap();

const STATIC_MAP_OPTIONS = {
    dragging: false,
    touchZoom: false,
    doubleClickZoom: false,
    scrollWheelZoom: false,
    boxZoom: false,
    keyboard: false,
    zoomControl: false,
    ctrlScrollZoom: false,
};

const renderRouteMap = async (node) => {
    if (node.hasAttribute('data-route-picker-map-rendered')) {
        return;
    }
    node.setAttribute('data-route-picker-map-rendered', '');

    const coordinates = JSON.parse(node.getAttribute('data-route') || '[]');
    if (coordinates.length < 2) {
        return;
    }

    const interactive = node.hasAttribute('data-route-picker-interactive');
    const {L, map} = await createAdminLeafletMap(node, interactive ? {} : STATIC_MAP_OPTIONS);
    const route = L.polyline(coordinates, {color: ROUTE_COLOR, weight: 4, opacity: 0.9}).addTo(map);
    renderedMaps.set(node, {map, bounds: route.getBounds()});
    fitRoute(node);
};

// Leaflet measures its container when it's created. Cards move around in the deck,
// so re-measure and re-fit whenever a card comes to the top.
const fitRoute = (node) => {
    const rendered = node ? renderedMaps.get(node) : null;
    if (!rendered) {
        return;
    }
    rendered.map.invalidateSize();
    rendered.map.fitBounds(rendered.bounds, {padding: MAP_PADDING});
};

class RoutePicker {
    constructor(root) {
        this.root = root;
        this.deck = root.querySelector('[data-route-picker-deck]');
        this.undoButton = root.querySelector('[data-route-picker-action="undo"]');
        this.shortlist = document.querySelector('[data-route-picker-shortlist]');
        this.shortlistCount = document.querySelector('[data-route-picker-shortlist-count]');
        this.shortlistEmpty = document.querySelector('[data-route-picker-shortlist-empty]');
        this.day = root.getAttribute('data-day');
        this.commandName = root.getAttribute('data-swipe-command');
        this.undoCommandName = root.getAttribute('data-undo-command');
        // In "reconsider" mode the deck is the shortlist itself, swiped again to narrow it down.
        this.isReconsidering = 'reconsider' === root.getAttribute('data-mode');
        this.canUndo = 'true' === root.getAttribute('data-can-undo');
        this.history = [];
        this.drag = null;
        this.busy = false;
    }

    init() {
        this.root.querySelectorAll('[data-route-picker-action]').forEach((button) => {
            button.addEventListener('click', () => {
                const action = button.getAttribute('data-route-picker-action');
                if ('undo' === action) {
                    this.undo();
                    return;
                }
                this.decide(action);
            });
        });

        this.deck.addEventListener('pointerdown', (event) => this.onPointerDown(event));
        this.deck.addEventListener('pointermove', (event) => this.onPointerMove(event));
        this.deck.addEventListener('pointerup', (event) => this.onPointerUp(event));
        this.deck.addEventListener('pointercancel', () => this.resetDrag());

        document.addEventListener('keydown', (event) => this.onKeyDown(event));

        this.refresh();
    }

    cards() {
        return [...this.deck.querySelectorAll('[data-route-picker-card]')];
    }

    topCard() {
        return this.cards()[0] ?? null;
    }

    // The first card in the DOM is the one on top. Only the top two get a map,
    // so a long deck doesn't load dozens of tile layers up front.
    refresh() {
        const cards = this.cards();
        cards.forEach((card, index) => {
            card.style.zIndex = String(cards.length - index);
            card.classList.toggle('route-picker__card--top', 0 === index);
            card.classList.toggle('route-picker__card--next', 1 === index);
            card.setAttribute('aria-hidden', 0 === index ? 'false' : 'true');
            const mapNode = card.querySelector('[data-route-picker-map]');
            if (index < 2) {
                renderRouteMap(mapNode);
            }
            if (0 === index) {
                fitRoute(mapNode);
            }
        });
        this.root.querySelectorAll('[data-route-picker-action]:not([data-route-picker-action="undo"])').forEach((button) => {
            button.disabled = 0 === cards.length;
        });
        this.undoButton.disabled = !this.canUndo;
    }

    onKeyDown(event) {
        if (event.defaultPrevented || event.altKey || event.ctrlKey || event.metaKey) {
            return;
        }
        if (event.target.closest('input, select, textarea, [contenteditable]')) {
            return;
        }

        const decision = {ArrowLeft: NOPE, ArrowRight: LIKE, ArrowUp: SUPER_LIKE}[event.key];
        if (decision) {
            event.preventDefault();
            this.decide(decision);
            return;
        }
        if ('Backspace' === event.key) {
            event.preventDefault();
            this.undo();
        }
    }

    onPointerDown(event) {
        const card = event.target.closest('[data-route-picker-card]');
        if (this.busy || !card || card !== this.topCard() || event.target.closest('a, button, .leaflet-control')) {
            return;
        }
        if ('mouse' === event.pointerType && 0 !== event.button) {
            return;
        }

        card.setPointerCapture(event.pointerId);
        card.classList.add('route-picker__card--dragging');
        this.drag = {card, pointerId: event.pointerId, startX: event.clientX, startY: event.clientY, dx: 0, dy: 0};
    }

    onPointerMove(event) {
        if (!this.drag || event.pointerId !== this.drag.pointerId) {
            return;
        }

        this.drag.dx = event.clientX - this.drag.startX;
        this.drag.dy = event.clientY - this.drag.startY;
        this.applyTransform(this.drag.card, this.drag.dx, this.drag.dy);
        this.showStamp(this.drag.card, this.decisionForOffset(this.drag.card, this.drag.dx, this.drag.dy), this.drag.dx, this.drag.dy);
    }

    onPointerUp(event) {
        if (!this.drag || event.pointerId !== this.drag.pointerId) {
            return;
        }

        const {card, dx, dy} = this.drag;
        const decision = this.decisionForOffset(card, dx, dy, true);
        this.drag = null;
        card.classList.remove('route-picker__card--dragging');

        if (decision) {
            this.decide(decision, card);
            return;
        }
        this.resetCard(card);
    }

    resetDrag() {
        if (!this.drag) {
            return;
        }
        this.drag.card.classList.remove('route-picker__card--dragging');
        this.resetCard(this.drag.card);
        this.drag = null;
    }

    decisionForOffset(card, dx, dy, requireThreshold = false) {
        const {width, height} = card.getBoundingClientRect();
        const horizontal = Math.abs(dx) / width;
        const upwards = -dy / height;

        if (upwards > horizontal && (!requireThreshold || upwards > SUPER_LIKE_THRESHOLD_RATIO)) {
            return upwards > 0 ? SUPER_LIKE : null;
        }
        if (requireThreshold && horizontal < SWIPE_THRESHOLD_RATIO) {
            return null;
        }
        if (0 === dx) {
            return null;
        }

        return dx > 0 ? LIKE : NOPE;
    }

    applyTransform(card, dx, dy) {
        card.style.transform = `translate(${dx}px, ${dy}px) rotate(${dx / 20}deg)`;
    }

    showStamp(card, decision, dx = 0, dy = 0) {
        const {width, height} = card.getBoundingClientRect();
        const strength = SUPER_LIKE === decision
            ? Math.min(1, -dy / (height * SUPER_LIKE_THRESHOLD_RATIO))
            : Math.min(1, Math.abs(dx) / (width * SWIPE_THRESHOLD_RATIO));

        card.querySelectorAll('[data-route-picker-stamp]').forEach((stamp) => {
            stamp.style.opacity = stamp.getAttribute('data-route-picker-stamp') === decision ? String(Math.max(0, strength)) : '0';
        });
    }

    resetCard(card) {
        card.style.transition = '';
        card.style.transform = '';
        this.showStamp(card, null);
    }

    flyOut(card, decision) {
        const distance = Math.max(window.innerWidth, 800) * 1.5;
        const target = {
            [LIKE]: [distance, 0, 30],
            [NOPE]: [-distance, 0, -30],
            [SUPER_LIKE]: [0, -window.innerHeight * 1.5, 0],
        }[decision];

        this.showStamp(card, decision, target[0], target[1]);
        card.style.transition = `transform ${FLY_OUT_DURATION_MS}ms ease-in`;
        card.style.transform = `translate(${target[0]}px, ${target[1]}px) rotate(${target[2]}deg)`;

        return new Promise((resolve) => setTimeout(resolve, FLY_OUT_DURATION_MS));
    }

    async decide(decision, card = this.topCard()) {
        if (this.busy || !card) {
            return;
        }
        this.busy = true;

        const candidateKey = card.getAttribute('data-candidate-key');
        const flown = this.flyOut(card, decision);

        try {
            await dispatchCommand(this.commandName, {day: this.day, candidateKey, decision});
        } catch (error) {
            await flown;
            this.resetCard(card);
            this.busy = false;
            showToast('error', error.message);
            return;
        }

        if (SUPER_LIKE === decision) {
            window.location.reload();
            return;
        }

        await flown;
        card.remove();
        this.resetCard(card);

        let shortlistChange = null;
        if (LIKE === decision && !this.isReconsidering) {
            shortlistChange = {added: this.addToShortlist(card)};
        }
        if (NOPE === decision && this.isReconsidering) {
            shortlistChange = this.removeFromShortlist(candidateKey);
        }
        this.history.push({card, shortlistChange});
        this.canUndo = true;

        // Once the deck runs out the server decides what comes next: more routes,
        // another round over the shortlist, or the only route that's left.
        if (0 === this.cards().length) {
            window.location.reload();
            return;
        }

        this.busy = false;
        this.refresh();
    }

    async undo() {
        if (this.busy || !this.canUndo) {
            return;
        }
        this.busy = true;

        try {
            await dispatchCommand(this.undoCommandName, {day: this.day});
        } catch (error) {
            this.busy = false;
            showToast('error', error.message);
            return;
        }

        // The swipe being undone happened before the page was loaded, so the card isn't
        // around anymore. Let the server render the restored state.
        const last = this.history.pop();
        if (!last) {
            window.location.reload();
            return;
        }

        last.shortlistChange?.added?.remove();
        if (last.shortlistChange?.removed) {
            this.shortlist.insertBefore(last.shortlistChange.removed, last.shortlistChange.nextSibling);
        }
        this.updateShortlistCount();
        this.deck.prepend(last.card);
        this.busy = false;
        this.refresh();
    }

    removeFromShortlist(candidateKey) {
        const item = this.shortlist?.querySelector(`[data-route-picker-shortlist-item="${CSS.escape(candidateKey)}"]`);
        if (!item) {
            return null;
        }

        const nextSibling = item.nextElementSibling;
        item.remove();
        this.updateShortlistCount();

        return {removed: item, nextSibling};
    }

    addToShortlist(card) {
        const template = card.querySelector('[data-route-picker-shortlist-template]');
        if (!template || !this.shortlist) {
            return null;
        }

        const item = template.content.firstElementChild.cloneNode(true);
        this.shortlist.append(item);
        this.updateShortlistCount();

        return item;
    }

    updateShortlistCount() {
        if (!this.shortlist) {
            return;
        }
        const count = this.shortlist.querySelectorAll('[data-route-picker-shortlist-item]').length;
        if (this.shortlistCount) {
            this.shortlistCount.textContent = String(count);
        }
        this.shortlistEmpty?.classList.toggle('hidden', count > 0);
    }
}

export default function initRoutePickers(rootNode = document) {
    rootNode.querySelectorAll('[data-route-picker]').forEach((root) => new RoutePicker(root).init());
    rootNode.querySelectorAll('[data-route-picker-pick] [data-route-picker-map]').forEach((node) => renderRouteMap(node));
}
