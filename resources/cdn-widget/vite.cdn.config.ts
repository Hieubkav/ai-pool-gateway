import { defineConfig } from "vite";
import react from "@vitejs/plugin-react";
import { fileURLToPath } from "node:url";

const entry = fileURLToPath(new URL("./src/cdn/index.tsx", import.meta.url));

export default defineConfig({
  plugins: [react()],

  define: {
    "process.env.NODE_ENV": JSON.stringify("production"),
  },

  preview: {
    port: 4173,
    host: true,
    strictPort: true,
    cors: true,
    headers: {
      "Cache-Control": "no-store",
      "Access-Control-Allow-Origin": "*",
    },
  },

  build: {
    outDir: "../../public/cdn",
    emptyOutDir: false,
    sourcemap: false,

    lib: {
      entry,
      name: "AIChatWidget",
      formats: ["iife"],
      fileName: () => "widget.iife.js",
    },

    cssCodeSplit: false,

    rollupOptions: {
      // Đóng gói React và React DOM vào bundle CDN.
      external: [],
      output: {
        exports: "default",
        inlineDynamicImports: true,
      },
    },
  },
});
