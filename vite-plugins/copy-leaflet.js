/**
 * Copy Leaflet's built files into resources/compiled so the package serves
 * them from its own content-hashed asset route.
 *
 * Leaflet is not imported by resources/js/app.js: only a page with a map field
 * asks for it. Copying keeps the output deterministic (the same node_modules
 * file, byte for byte) for CI's `npm ci && npm run build` check.
 */
import { copyFileSync, mkdirSync, rmSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const source = resolve(root, 'node_modules/leaflet/dist');
const target = resolve(root, 'resources/compiled/vendor/leaflet');

rmSync(target, { recursive: true, force: true });
mkdirSync(target, { recursive: true });

for (const file of ['leaflet.js', 'leaflet.css']) {
    copyFileSync(resolve(source, file), resolve(target, file));
}
