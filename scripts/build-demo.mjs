// Builds the static storefront demo that runs on Cloudflare Pages.
// Same React store as the app, with the API answered in the browser.
import { execSync } from 'node:child_process';
import { cpSync, existsSync, mkdirSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';

const root = new URL('..', import.meta.url).pathname;
const out = join(root, 'demo-dist');

execSync('npx vite build --config vite.demo.config.ts', { cwd: join(root, 'frontend'), stdio: 'inherit' });

// Vite names the page after its input; Pages wants index.html at the root.
cpSync(join(out, 'demo.html'), join(out, 'index.html'));

// Demo product photos live in Laravel's public/demo; the static build serves them too.
const images = join(root, 'public', 'demo');
if (existsSync(images)) {
  mkdirSync(join(out, 'demo'), { recursive: true });
  cpSync(images, join(out, 'demo'), { recursive: true });
}

// Single-page app: every path serves index.html, the router reads the path.
writeFileSync(join(out, '_redirects'), '/* /index.html 200\n');
console.log('demo built into demo-dist');
