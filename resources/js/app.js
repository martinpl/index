import { registerBlatUI } from "./blatui-core.js";
import { imageSizes } from "./image-sizes.js";

document.addEventListener("alpine:init", () => {
    registerBlatUI(window.Alpine);
    window.Alpine.data("imageSizes", imageSizes);
});

document.addEventListener("livewire:navigated", () => {
    window.Alpine?.store("theme")?.apply();
});
