'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const publicDir = path.resolve('frontend/public');
function inspect(directory) {
    for (const entry of fs.readdirSync(directory, {withFileTypes: true})) {
        const filename = path.join(directory, entry.name);
        if (entry.isDirectory()) {
            if (entry.name !== 'syntax') inspect(filename);
            continue;
        }
        if (!/\.(js|html)$/.test(entry.name)) continue;
        const source = fs.readFileSync(filename, 'utf8');
        const references = entry.name.endsWith('.js')
            ? source.matchAll(/^import\s+[\s\S]*?\sfrom\s+['"]([^'"]+)['"]/gm)
            : source.matchAll(/<(?:link|script)\b[^>]*(?:src|href)=["']([^"']+)["']/g);
        for (const [, reference] of references) {
            if (/^(https?:|data:)/.test(reference)) continue;
            assert.ok(fs.existsSync(path.resolve(path.dirname(filename), reference)), `${filename}: ${reference}`);
        }
    }
}
inspect(path.join(publicDir, 'code-analysis'));
for (const renderer of ['git/files/browse-files.js', 'github/repository/render-files.js']) {
    const source = fs.readFileSync(path.join(publicDir, renderer), 'utf8');
    assert.match(source, /ico\.src = 'shared\/icons\/'/);
}
assert.ok(fs.existsSync(path.join(publicDir, 'shared/icons/default_file.svg')));
assert.ok(fs.existsSync(path.join(publicDir, 'shared/icons/default_folder.svg')));
console.log('PASS: nested Analysis imports and HTML assets resolve; Git and GitHub reuse shared icons');
