// Compiles the site's HTML templates (build/html-partials.js syntax) into PHP for the WordPress theme.
// The PHP output, rendered with the same data, is byte-identical to the Vite build (see scripts/wp/test-identity.sh).
//
//   {{a.b}}                 → <?php echo sw_e($ctx, 'a.b'); ?>
//   {{@json a.b}}           → <?php echo sw_json($ctx, 'a.b'); ?>
//   {{#each x as y}}…{{/each}}, {{#if x}}, {{#unless x}} → foreach / if
//   <!-- @include file -->  → inlined at compile time (except the parts listed in `keep`)
//   <!-- @picture … -->     → <?php echo sw_picture('…', $ctx); ?>
import fs from 'node:fs';
import path from 'node:path';

const BLOCKS = ['each', 'if', 'unless'];
let uid = 0;

const phpStr = (s) => `'${s.replace(/\\/g, '\\\\').replace(/'/g, "\\'")}'`;

function findBlockEnd(tpl, from, kind) {
  const re = new RegExp(`\\{\\{#${kind} [^}]+\\}\\}|\\{\\{/${kind}\\}\\}`, 'g');
  re.lastIndex = from;
  let depth = 1; let m;
  while ((m = re.exec(tpl))) {
    depth += m[0].startsWith('{{#') ? 1 : -1;
    if (depth === 0) return { start: m.index, end: m.index + m[0].length };
  }
  throw new Error(`Unclosed {{#${kind}}} block`);
}

// Text without block helpers: @page, @picture, @json, {{x}}
function compileText(t) {
  if (t.includes('<?')) throw new Error('literal "<?" in template');
  t = t.replace(/<!--\s*@page[^>]*?-->\s*/g, '');
  t = t.replace(/<!--\s*@picture\s+([\s\S]*?)-->/g, (_, args) => {
    // args may contain {{x}}: build a PHP string expression
    const parts = []; let last = 0;
    for (const m of args.matchAll(/\{\{([\w.@-]+)\}\}/g)) {
      parts.push(phpStr(args.slice(last, m.index)), `sw_e($ctx, ${phpStr(m[1])})`);
      last = m.index + m[0].length;
    }
    parts.push(phpStr(args.slice(last)));
    return `<?php echo sw_picture(${parts.join(' . ')}, $ctx); ?>`;
  });
  t = t.replace(/\{\{@json ([\w.@-]+)\}\}/g, (_, p) => `<?php echo sw_json($ctx, ${phpStr(p)}); ?>`);
  t = t.replace(/\{\{([\w.@-]+)\}\}/g, (_, p) => `<?php echo sw_e($ctx, ${phpStr(p)}); ?>`);
  return t;
}

export function compile(tpl) {
  let out = ''; let i = 0;
  const blockRe = new RegExp(`\\{\\{#(${BLOCKS.join('|')}) ([\\w.@-]+)(?: as (\\w+))?\\}\\}`, 'g');
  let m;
  while ((m = blockRe.exec(tpl))) {
    out += compileText(tpl.slice(i, m.index));
    const [, kind, expr, alias] = m;
    const bodyStart = m.index + m[0].length;
    const { start, end } = findBlockEnd(tpl, bodyStart, kind);
    const body = compile(tpl.slice(bodyStart, start));
    if (kind === 'each') {
      const n = ++uid;
      out += `<?php $__p${n} = $ctx; $__l${n} = sw_list($__p${n}, ${phpStr(expr)}); $__c${n} = count($__l${n}); foreach ($__l${n} as $__i${n} => $__v${n}) : $ctx = sw_scope($__p${n}, ${phpStr(alias || 'this')}, $__v${n}, $__i${n}, $__c${n}); ?>`
        + body + `<?php endforeach; $ctx = $__p${n}; ?>`;
    } else {
      out += `<?php if (${kind === 'unless' ? '!' : ''}sw_truthy(sw_get($ctx, ${phpStr(expr)}))) : ?>` + body + '<?php endif; ?>';
    }
    i = end; blockRe.lastIndex = end;
  }
  out += compileText(tpl.slice(i));
  return out;
}

// PHP swallows one newline right after "?>"; double it so the output keeps the template's whitespace.
export const finish = (php) => php.replace(/\?>\n/g, '?>\n\n');

export function expand(root, html, keep = {}, depth = 0) {
  if (depth > 12) throw new Error('@include nested too deeply');
  return html.replace(/<!--\s*@include\s+([^\s]+)\s*-->/g, (all, file) => {
    if (keep[file]) return keep[file];
    return expand(root, fs.readFileSync(path.join(root, file), 'utf8'), keep, depth + 1);
  });
}

// Vite swaps the dev entry for the built bundle; the theme points at its own copies.
export function assetTags(html, ver) {
  return html.replace('<script type="module" src="/src/js/main.js"></script>',
    `<script type="module" crossorigin src="<?php echo SW_URI; ?>/assets/site.js?ver=${ver}"></script>\n  <link rel="stylesheet" crossorigin href="<?php echo SW_URI; ?>/assets/site.css?ver=${ver}">`);
}
