// Turns the glyphs of includes/admin/ui-icon-set.php into CSS custom properties (assets/scss/_generated-icons.scss), so the icon set stays the only source.
// Run by gulp before the styles are built: node tools/build-icons.mjs
import fs from 'fs';
import path from 'path';

const root = path.resolve(new URL('..', import.meta.url).pathname);
const php = fs.readFileSync(path.join(root, 'includes/admin/ui-icon-set.php'), 'utf8');
const glyphs = {};
for (const m of php.matchAll(/^\s*'([a-z0-9-]+)'\s*=>\s*'((?:[^'\\]|\\.)*)',\s*$/gm)) glyphs[m[1]] = m[2].replace(/\\'/g, "'");

const MASKS = ['close', 'plus', 'minus', 'chevron-down', 'chevron-right', 'check', 'warning', 'info', 'error', 'calendar', 'wallet', 'star'];
const SELECT_ARROWS = { light: '%23111111', dark: '%23ffffff' };

function uri(inner, color) {
  const svg = `<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='${color}' stroke-width='1.5' stroke-linecap='round' stroke-linejoin='round'>${inner.replace(/"/g, "'")}</svg>`;
  return `url("data:image/svg+xml,${svg.replace(/#/g, '%23').replace(/</g, '%3C').replace(/>/g, '%3E')}")`;
}

let out = ':where(:root) {\n';
for (const name of MASKS) {
  if (!glyphs[name]) throw new Error('icon missing in ui-icon-set.php: ' + name);
  out += `    --baza-helper-icon-${name}: ${uri(glyphs[name], 'black')};\n`;
}
for (const [scheme, color] of Object.entries(SELECT_ARROWS)) out += `    --baza-helper-select-arrow-${scheme}: ${uri(glyphs['chevron-down'], color)};\n`;
out += '}\n';
fs.writeFileSync(path.join(root, 'assets/scss/_generated-icons.scss'), out);
console.log('icons -> assets/scss/_generated-icons.scss (' + MASKS.length + ' masks)');
