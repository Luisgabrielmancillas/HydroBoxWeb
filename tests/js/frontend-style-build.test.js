import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import postcss from 'postcss';
import { preserveV3Cascade } from '../../scripts/tailwind-v3-cascade.js';

const read = path => fs.readFileSync(new URL('../../' + path, import.meta.url), 'utf8');
const manifest = JSON.parse(read('public/build/manifest.json'));
const cssFile = manifest['resources/css/app.css'].file;
const css = postcss.parse(read('public/build/' + cssFile));
const selectors = [];
css.walkRules(rule => selectors.push(rule.selector));

test('manifest resolves real CSS and JS produced by the same build', () => {
    assert.match(cssFile, /^assets\/app-[\w-]+\.css$/);
    assert.ok(read('public/build/' + manifest['resources/js/app.js'].file).length > 0);
    assert.ok(selectors.length > 100);
});

test('the vulnerable v3 compiler chain is absent, not hidden from audit', () => {
    const lock = JSON.parse(read('package-lock.json'));
    for (const name of ['braces', 'micromatch', 'fast-glob', 'postcss-nested', 'postcss-selector-parser']) {
        assert.equal(Object.keys(lock.packages).some(p => p.endsWith('node_modules/' + name)), false, name);
    }
    assert.equal(lock.packages['node_modules/tailwindcss'].version, '4.3.3');
    assert.equal(lock.packages['node_modules/@tailwindcss/vite'].version, '4.3.3');
});

test('frontend libraries keep their validated baseline and security patch versions', () => {
    const lock = JSON.parse(read('package-lock.json'));
    for (const [name, version] of Object.entries({ alpinejs:'3.15.0', axios:'1.20.0',
        concurrently:'9.2.5', 'laravel-vite-plugin':'2.0.1', postcss:'8.5.28', vite:'7.3.7', 'follow-redirects':'1.16.1' })) {
        assert.equal(lock.packages['node_modules/' + name].version, version, name);
    }
});

test('v3 cascade adapter removes only layers and keeps conditional rules', () => {
    const output = postcss.parse(preserveV3Cascade('@layer base,utilities;@layer base{body{color:black}}@media(min-width:40rem){@layer utilities{.x{color:red}}}'));
    let layers = 0, media = 0;
    output.walkAtRules('layer', () => layers++); output.walkAtRules('media', () => media++);
    assert.equal(layers, 0); assert.equal(media, 1);
    assert.match(output.toString(), /body\{color:black\}/);
    assert.match(output.toString(), /\.x\{color:red\}/);
});

test('compiled CSS preserves unlayered legacy and inline specificity', () => {
    let layers = 0; css.walkAtRules('layer', () => layers++);
    assert.equal(layers, 0);
    assert.ok(selectors.some(s => s.includes('.font-sans')));
    assert.ok(selectors.some(s => s.includes('.text-gray-900')));
});

test('palette and Figtree stay equivalent to the accepted v3 UI', () => {
    const values = new Map(); css.walkDecls(decl => values.set(decl.prop, decl.value));
    for (const [name, value] of Object.entries({ 'cyan-600':'#0891b2', 'slate-900':'#0f172a',
        'gray-900':'#111827', 'emerald-500':'#10b981', 'indigo-500':'#6366f1' })) {
        assert.equal(values.get('--color-' + name)?.toLowerCase(), value, name);
    }
    const font = [];
    css.walkRules('.font-sans', rule => rule.walkDecls('font-family', decl => font.push(decl.value)));
    assert.ok(font.some(value => value.includes('Figtree')), 'compiled font-family must preserve Figtree');
});

test('manual dark mode, JS states, focus and pagination utilities are emitted', () => {
    for (const token of ['.dark\\:bg-slate-900', '.text-red-500', '.shrink-0', '.shadow-xs',
        '.focus\\:outline-hidden', '.focus\\:ring-3', '.card', '.pill-emerald']) {
        assert.ok(selectors.some(s => s.includes(token)), token);
    }
    assert.ok(selectors.some(s => s.includes(':where(.dark')));
    assert.ok(selectors.some(s => /type\s*=\s*["']?checkbox/.test(s)), 'forms reset');
    const source = read('resources/css/app.css');
    assert.match(source, /source\(none\)/);
    assert.match(source, /@source "\.\.\/views"/);
    assert.match(source, /@source "\.\.\/js"/);
    assert.equal(source.includes('storage/framework/views'), false);
});
