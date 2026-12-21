import { createViteConfig } from "vite-config-factory";

const entries = {
        'js/Front/jsonParser': './source/js/Front/jsonParser.ts',
        'css/modularity-json-render-front': './source/sass/modularity-json-render-front.scss'
};

export default createViteConfig(entries, {
	outDir: "assets/dist",
	manifestFile: "manifest.json",
});
