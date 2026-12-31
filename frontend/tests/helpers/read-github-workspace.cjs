'use strict';
const fs = require('node:fs');
module.exports = () => [
    'frontend/public/github/state.js',
    'frontend/public/github/auth/device-flow.js',
    'frontend/public/github/auth/session.js',
    'frontend/public/github/repositories/list-repositories.js',
    'frontend/public/github/repository/render-files.js',
    'frontend/public/github/repository/download-repository.js',
    'frontend/public/github/repository/open-repository.js',
    'frontend/public/github/repository/read-file.js',
    'frontend/public/github/auth/bind-auth.js',
    'frontend/public/github/repositories/bind-repositories.js',
    'frontend/public/github/repository/bind-repository.js',
]
    .map(path => fs.readFileSync(path, 'utf8')).join('\n');
