import { registerBlatUI } from "./blatui-core.js";
import { focusPoint } from "./focus-point.js";
import { imageSizes } from "./image-sizes.js";
import { listingDrag, listingDropTarget } from "./listing-drag.js";

document.addEventListener("alpine:init", () => {
    registerBlatUI(window.Alpine);
    window.Alpine.data("focusPoint", focusPoint);
    window.Alpine.data("imageSizes", imageSizes);
    window.Alpine.data("listingDrag", listingDrag);
    window.Alpine.data("listingDropTarget", listingDropTarget);
});

document.addEventListener("livewire:navigated", () => {
    window.Alpine?.store("theme")?.apply();
});
