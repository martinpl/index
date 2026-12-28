import laravel from "laravel-vite-plugin";
import { defineConfig } from "vite";

export default defineConfig({
    plugins: [
        laravel({
            input: ["resources/css/theme.css"],
            refresh: ["blocks/**", "components/**", "src/**"],
        }),
    ],
    server: {
        cors: true,
    },
});
