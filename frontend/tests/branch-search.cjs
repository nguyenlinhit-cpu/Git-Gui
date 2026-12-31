'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const code=fs.readFileSync('frontend/public/github/branches/branch-picker.js','utf8');
const context=vm.createContext({});
vm.runInContext(code.slice(code.indexOf('function branchSearchText('),code.indexOf('function createGitHubBranchPicker(')),context);
function normalize(text) { context.text=text; return vm.runInContext('branchSearchText(text)',context); }
assert.equal(normalize('Kiểm-thử-(-tâm)'),'kiem-thu-(-tam)');
assert.equal(normalize('ĐẶC-BIỆT'),'dac-biet');
assert.equal(normalize('UX/UI-(-trí)'),'ux/ui-(-tri)');
assert.equal(normalize('tri\u0301'),normalize('trí'));
assert.equal(normalize('Logic-(-vỹ)').includes(normalize('VY')),true);
assert.equal(normalize('feature/<img>'),'feature/<img>');
console.log('PASS: branch matching handles case, Vietnamese accents, combining marks, slash and literal special characters');
