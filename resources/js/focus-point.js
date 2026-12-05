/**
 * Picks the focus point of an image, the point kept in view when it is cropped, by clicking or dragging on the image, or with the
 * arrow keys, setting the Livewire property in percents of its width and height without a request until the form is saved.
 *
 * @param {string} property The Livewire property of the focus point, like `focus`.
 */
export function focusPoint(property) {
    return {
        x: 50,
        y: 50,

        /** Whether the focus point follows the pointer, from pressing it on the image until releasing it. */
        dragging: false,

        init() {
            ({ x: this.x, y: this.y } = this.$wire.$get(property) ?? { x: 50, y: 50 });
        },

        /**
         * Move the focus point under the pointer.
         *
         * @param {PointerEvent} event
         */
        point(event) {
            const area = this.$refs.area.getBoundingClientRect();

            this.set(((event.clientX - area.left) / area.width) * 100, ((event.clientY - area.top) / area.height) * 100);
        },

        /** @param {PointerEvent} event */
        start(event) {
            if (event.button !== 0) {
                return;
            }

            this.dragging = true;
            this.$refs.area.setPointerCapture(event.pointerId);
            this.$refs.marker.focus({ preventScroll: true });
            this.point(event);
        },

        /** @param {PointerEvent} event */
        drag(event) {
            if (this.dragging) {
                this.point(event);
            }
        },

        stop() {
            this.dragging = false;
        },

        /**
         * Move the focus point with the arrow keys, by a percent, or ten with Shift.
         *
         * @param {KeyboardEvent} event
         */
        nudge(event) {
            const moves = { ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1] };

            if (!(event.key in moves)) {
                return;
            }

            event.preventDefault();
            const step = event.shiftKey ? 10 : 1;
            this.set(this.x + moves[event.key][0] * step, this.y + moves[event.key][1] * step);
        },

        /**
         * @param {number} x
         * @param {number} y
         */
        set(x, y) {
            this.x = Math.round(Math.min(100, Math.max(0, x)));
            this.y = Math.round(Math.min(100, Math.max(0, y)));
            this.$wire.$set(property, { x: this.x, y: this.y }, false);
        },
    };
}
