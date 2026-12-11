// Builds the WordPress theme from this repo:  npm run wp-theme
//   wp/theme/            hand-written theme code (functions, settings page, CPTs, blocks, runtime)
//   src/ + page files    compiled to PHP templates (scripts/wp/compile.mjs)
//   dist/                built CSS/JS, fonts, images
// Output: wordpress/smileawhile/ and wordpress/smileawhile.zip
import fs from 'node:fs';
import path from 'node:path';
import crypto from 'node:crypto';
import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';
import { compile, finish, expand, assetTags } from './compile.mjs';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const dist = path.join(root, 'dist');
const outDir = path.join(root, 'wordpress');
const theme = path.join(outDir, 'smileawhile');
const rel = (p) => path.relative(root, p);

fs.rmSync(theme, { recursive: true, force: true });
fs.cpSync(path.join(root, 'wp/theme'), theme, { recursive: true });

// 1 · assets
const cssFile = fs.readdirSync(path.join(dist, 'assets')).find((f) => /^style-.*\.css$/.test(f));
const jsFile = fs.readdirSync(path.join(dist, 'assets')).find((f) => /^main-.*\.js$/.test(f));
const css = fs.readFileSync(path.join(dist, 'assets', cssFile), 'utf8').replace(/url\(\/fonts\//g, 'url(../fonts/');
const js = fs.readFileSync(path.join(dist, 'assets', jsFile), 'utf8');
const ver = crypto.createHash('md5').update(css + js).digest('hex').slice(0, 10);
fs.mkdirSync(path.join(theme, 'assets'), { recursive: true });
fs.writeFileSync(path.join(theme, 'assets/site.css'), css);
fs.writeFileSync(path.join(theme, 'assets/site.js'), js);
fs.cpSync(path.join(dist, 'fonts'), path.join(theme, 'fonts'), { recursive: true });
fs.cpSync(path.join(dist, 'images'), path.join(theme, 'images'), { recursive: true });

// 2 · data (defaults; WordPress settings / CPTs / blocks override them at runtime)
fs.mkdirSync(path.join(theme, 'data'), { recursive: true });
for (const f of fs.readdirSync(path.join(root, 'src/data')).filter((x) => x.endsWith('.json'))) {
  fs.copyFileSync(path.join(root, 'src/data', f), path.join(theme, 'data', f));
}

// 3 · templates
const tplDir = path.join(theme, 'templates');
fs.mkdirSync(tplDir, { recursive: true });
const hooks = (php) => php
  .replace('</head>', '<?php wp_head(); ?></head>')
  .replace(/(<body\b(?:[^>"]|"[^"]*")*)>/, '$1 <?php body_class(); ?>><?php wp_body_open(); ?>')
  .replace('</body>', '<?php wp_footer(); ?></body>');
const write = (name, src) => {
  const php = "<?php defined( 'ABSPATH' ) || exit; ?>\n" + finish(hooks(assetTags(compile(src), ver)));
  fs.writeFileSync(path.join(tplDir, `${name}.php`), php);
};

const entries = [];
const walk = (dir) => {
  for (const f of fs.readdirSync(dir, { withFileTypes: true })) {
    if (['node_modules', 'dist', 'src', 'public', 'preview', 'assets', 'build', 'scripts', 'docs', 'wp', 'wordpress', '.git'].includes(f.name)) continue;
    const p = path.join(dir, f.name);
    if (f.isDirectory()) walk(p);
    else if (f.name === 'index.html') entries.push(p);
  }
};
walk(root);
entries.push(path.join(root, '404.html'));

const routes = {};
for (const file of entries) {
  const src = fs.readFileSync(file, 'utf8');
  const params = Object.fromEntries([...((src.match(/<!--\s*@page\s+([^>]*?)-->/) || [])[1] || 'key=home').matchAll(/(\w+)=([\w-]+)/g)].map((x) => [x[1], x[2]]));
  const dir = path.relative(root, path.dirname(file)).split(path.sep).join('/');
  const slug = file.endsWith('404.html') ? '404' : (dir.split('/').pop() || 'home');
  const name = params.service ? 'service' : params.key;
  if (!fs.existsSync(path.join(tplDir, `${name}.php`))) write(name, expand(root, src));
  routes[slug] = { template: name, key: params.key, service: params.service || null, path: dir ? `/${dir}/` : '/' };
}

// Block pages: shared page shell with the editor content in the middle
const shell = expand(root, '<!-- @include src/partials/page-start.html -->\n<!--SW:CONTENT-->\n<!-- @include src/partials/page-end.html -->\n');
write('blocks', shell);
fs.writeFileSync(path.join(tplDir, 'blocks.php'), fs.readFileSync(path.join(tplDir, 'blocks.php'), 'utf8')
  .replace('<!--SW:CONTENT-->', '<?php echo $content; // phpcs:ignore ?>'));

// Block section templates (one per homepage section; see wp/blocks.json)
const blocksCfg = JSON.parse(fs.readFileSync(path.join(root, 'wp/blocks.json'), 'utf8'));
fs.mkdirSync(path.join(tplDir, 'sections'), { recursive: true });
for (const b of blocksCfg.blocks.filter((x) => x.partial)) {
  const php = "<?php defined( 'ABSPATH' ) || exit; ?>\n" + finish(compile(expand(root, fs.readFileSync(path.join(root, b.partial), 'utf8'))));
  fs.writeFileSync(path.join(tplDir, 'sections', `${b.name}.php`), php);
}
fs.copyFileSync(path.join(root, 'wp/blocks.json'), path.join(theme, 'data/blocks.json'));
// Legal pages' bundled text → data/legal-<key>.json (seeded into the editor as core blocks)
for (const key of ['privacy', 'terms']) {
  const src = fs.readFileSync(path.join(root, `src/templates/legal-${key}.html`), 'utf8');
  const prose = src.slice(src.indexOf('legal__prose'));
  const els = [...prose.matchAll(/<(h2|p)>([\s\S]*?)<\/\1>/g)].map((m) => ({ tag: m[1], html: m[2].replace(/\s+/g, ' ').trim() }));
  fs.writeFileSync(path.join(theme, `data/legal-${key}.json`), JSON.stringify(els, null, 1));
}
// Icon sprites for the editor preview (pages print them once in page-start)
fs.writeFileSync(path.join(tplDir, 'sections', '_sprites.php'), "<?php defined( 'ABSPATH' ) || exit; ?>\n"
  + ['src/icons/glass-icons.svg', 'src/icons/ui-icons.svg'].map((f) => fs.readFileSync(path.join(root, f), 'utf8')).join('\n'));

fs.writeFileSync(path.join(tplDir, 'routes.php'), `<?php\n// GENERATED: page slug → compiled template\nreturn ${phpArray(routes)};\n`);

// 4 · style.css header
const pkg = JSON.parse(fs.readFileSync(path.join(root, 'package.json'), 'utf8'));
fs.writeFileSync(path.join(theme, 'style.css'), `/*
Theme Name: Smileawhile Dental
Description: Custom theme for Smileawhile Dental, generated from the site's source repo (npm run wp-theme). Edit content in wp-admin (Practice details, Reviews, Team, page blocks); change design in the repo and regenerate.
Version: ${pkg.version || '1.0.0'}+${ver}
Requires at least: 6.5
Requires PHP: 8.0
Text Domain: smileawhile
*/
`);

// 5 · lint + zip
for (const f of walkFiles(theme).filter((x) => x.endsWith('.php'))) {
  execFileSync('php', ['-l', f], { stdio: ['ignore', 'ignore', 'inherit'] });
}
const zip = path.join(outDir, 'smileawhile.zip');
fs.rmSync(zip, { force: true });
execFileSync('python3', ['-I', '-c', `import zipfile,os,sys
z=zipfile.ZipFile(sys.argv[1],'w',zipfile.ZIP_DEFLATED)
for d,_,fs in os.walk(sys.argv[2]):
  for f in sorted(fs): p=os.path.join(d,f); z.write(p, os.path.relpath(p, os.path.dirname(sys.argv[2])))`, zip, theme]);
console.log(`theme: ${rel(theme)}  (${Object.keys(routes).length} routes, ${blocksCfg.blocks.length} blocks)  ver ${ver}`);
console.log(`zip:   ${rel(zip)}  (${(fs.statSync(zip).size / 1048576).toFixed(1)} MB)`);

function walkFiles(d) { return fs.readdirSync(d, { withFileTypes: true }).flatMap((f) => (f.isDirectory() ? walkFiles(path.join(d, f.name)) : [path.join(d, f.name)])); }
function phpArray(v, ind = '') {
  if (v === null) return 'null';
  if (typeof v === 'string') return `'${v.replace(/\\/g, '\\\\').replace(/'/g, "\\'")}'`;
  if (typeof v !== 'object') return String(v);
  const n = ind + '  ';
  return `[\n${Object.entries(v).map(([k, x]) => `${n}'${k}' => ${phpArray(x, n)},`).join('\n')}\n${ind}]`;
}
