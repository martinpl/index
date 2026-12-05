import { registerBlatUI } from "./blatui-core.js";
import { focusPoint } from "./focus-point.js";
import { imageSizes } from "./image-sizes.js";

document.addEventListener("alpine:init", () => {
    registerBlatUI(window.Alpine);
    window.Alpine.data("focusPoint", focusPoint);
    window.Alpine.data("imageSizes", imageSizes);
});

document.addEventListener("livewire:navigated", () => {
    window.Alpine?.store("theme")?.apply();
});
