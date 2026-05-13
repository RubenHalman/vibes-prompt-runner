#!/usr/bin/env node
'use strict';
const path = require('path');
const { spawnSync, execSync } = require('child_process');

// Package root is always one directory above bin/
const PKG_ROOT     = path.resolve(__dirname, '..');
// Consumer's working directory — where their .env, sfdx-project, etc. live
const CONSUMER_CWD = process.cwd();

process.env.AVA_PKG_ROOT     = PKG_ROOT;
process.env.AVA_CONSUMER_CWD = CONSUMER_CWD;

// Step 1: prewdio (setup.js)
const setup = spawnSync(
  process.execPath,
  [path.join(PKG_ROOT, 'scripts', 'setup.js')],
  { stdio: 'inherit', env: process.env }
);
if (setup.status !== 0) process.exit(setup.status ?? 1);

// Step 2: wdio run
const wdioBin = (() => {
  try { return require.resolve('.bin/wdio', { paths: [CONSUMER_CWD, PKG_ROOT] }); } catch (_) {}
  try { return require.resolve('.bin/wdio', { paths: [PKG_ROOT] }); } catch (_) {}
  return 'wdio'; // fallback to PATH
})();
const wdio = spawnSync(
  wdioBin,
  ['run', path.join(PKG_ROOT, 'wdio.conf.mts')],
  { stdio: 'inherit', env: process.env, cwd: CONSUMER_CWD }
);

// Step 3: postwdio cleanup (best-effort)
try { execSync("pkill -9 -f 'wdio-vscode-service' 2>/dev/null || true", { shell: true }); } catch (_) {}

process.exit(wdio.status ?? 0);
