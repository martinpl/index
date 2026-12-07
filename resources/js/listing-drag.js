/**
 * The type of the drag data holding the keys of the dragged records, as JSON.
 */
const LISTING_KEYS = "application/x-listing-keys";

/**
 * Drags a record of a listing onto the drop targets of the page, with the selected records when it is selected,
 * showing how many records are dragged when there are several.
 *
 * @param {string} key The key of the record.
 * @param {string} label The label of several dragged records, with `:count` replaced by their number, like `:count selected`.
 */
export function listingDrag(key, label) {
    return {
        /** @param {DragEvent} event */
        start(event) {
            const keys = this.$wire.selected.includes(key) ? [...this.$wire.selected] : [key];

            event.dataTransfer.effectAllowed = "move";
            event.dataTransfer.setData(LISTING_KEYS, JSON.stringify(keys));
            this.$root.dataset.dragging = "";

            if (keys.length > 1) {
                const preview = document.createElement("div");
                preview.className = "bg-primary text-primary-foreground fixed -top-96 rounded-md px-3 py-1.5 text-sm font-medium shadow-md";
                preview.textContent = label.replace(":count", keys.length);
                document.body.append(preview);
                event.dataTransfer.setDragImage(preview, 0, 0);
                setTimeout(() => preview.remove());
            }
        },

        end() {
            delete this.$root.dataset.dragging;
        },
    };
}

/**
 * Receives the records of a listing dropped on it, calling the Livewire method with the given arguments followed by the keys of
 * the records, and tells with `over` whether records are dragged over it.
 *
 * @param {string} method The Livewire method, like `dropFiles`.
 * @param {...*} args The arguments given to the method before the keys, like the folder the records are dropped into.
 */
export function listingDropTarget(method, ...args) {
    return {
        /** How many of the target and its children records are dragged over, as dragging over a child leaves its parent. */
        entered: 0,

        get over() {
            return this.entered > 0;
        },

        /** @param {DragEvent} event */
        accepts(event) {
            return event.dataTransfer?.types.includes(LISTING_KEYS) ?? false;
        },

        /** @param {DragEvent} event */
        enter(event) {
            if (this.accepts(event)) {
                event.preventDefault();
                this.entered++;
            }
        },

        /** @param {DragEvent} event */
        move(event) {
            if (this.accepts(event)) {
                event.preventDefault();
                event.dataTransfer.dropEffect = "move";
            }
        },

        /** @param {DragEvent} event */
        leave(event) {
            if (this.accepts(event)) {
                this.entered = Math.max(0, this.entered - 1);
            }
        },

        /** @param {DragEvent} event */
        drop(event) {
            if (!this.accepts(event)) {
                return;
            }

            event.preventDefault();
            this.entered = 0;
            this.$wire.call(method, ...args, JSON.parse(event.dataTransfer.getData(LISTING_KEYS)));
        },
    };
}
