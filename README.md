# Vibes Prompt Runner

Vibes Prompt Runner was previously referred to as Ava in early repo/workflow materials. Some legacy file names, labels, and environment variables still use `ava` for backward compatibility.

End-to-end security tests for Salesforce Orgs leveraging [Agentforce Vibes](https://marketplace.visualstudio.com/items?itemName=salesforce.salesforcedx-einstein-gpt) driven by [WebdriverIO](https://webdriver.io/) and [wdio-vscode-service](https://github.com/webdriverio-community/wdio-vscode-service).

## Dependency Versions

| Component | Version | Pinned? | Source |
|-----------|---------|---------|--------|
| VS Code | `1.92.0` | Yes | `wdio.conf.mts` |
| Agentforce (`salesforcedx-einstein-gpt`) | `latest` | **No — `latest`** | `scripts/bootstrap-extensions.js` |
| salesforcedx-vscode-core | `65.13.1` | Yes | `scripts/bootstrap-extensions.js` |
| salesforcedx-vscode-services | `65.13.1` | Yes | `scripts/bootstrap-extensions.js` |
| Salesforce CLI (`@salesforce/cli`) | `latest` | **No** | `ava-engine.yml` |
| Node.js | `20.19.5` (local) / `20` (CI) | Partial | `package.json` (volta) |
| `wdio-vscode-service` | `6.1.4` | Yes | `package-lock.json` |
| `@wdio/cli` | `8.46.0` | Yes | `package-lock.json` |
| `@wdio/local-runner` | `8.46.0` | Yes | `package-lock.json` |
| `@wdio/mocha-framework` | `8.46.0` | Yes | `package-lock.json` |
| `@wdio/spec-reporter` | `8.43.0` | Yes | `package-lock.json` |
| `typescript` | `4.9.5` | Yes | `package-lock.json` |
| `mocha` | `10.8.2` | Yes | `package-lock.json` |

> ⚠ **Agentforce** and **Salesforce CLI** are pulled as `latest` on every CI run. If a run breaks unexpectedly, check whether either was updated. Pin Agentforce in `scripts/bootstrap-extensions.js` and Salesforce CLI in `ava-engine.yml` once stable versions are confirmed.

## How it works

`wdio-vscode-service` launches a real VS Code instance as a browser, allowing tests to interact with the UI using WebdriverIO selectors. Three Salesforce extensions must be pre-installed into `~/.wdio-vscode-service/storage/extensions/` before VS Code starts:

- **`salesforcedx-einstein-gpt`** (Agentforce Vibes) — the extension under test
- **`salesforcedx-vscode-core`** @ `65.13.1` — pinned because v66+ removed `sf.internal.refreshsobjects` command registration that core itself calls at activation
- **`salesforcedx-vscode-services`** @ `65.13.1` — pinned for the same reason

Extensions **cannot** be loaded via `--extension-development-path` because VS Code suppresses `workspaceContains` activation events when running in extension-test mode (`--extension-tests-path`). All three must be installed as regular extensions.

### `scripts/setup.js`

Run automatically as a `prewdio` hook before every test run. It:

1. **Scaffolds the SFDX project** under `sfdx-project/` if it doesn't exist (required as the workspace root). Override with `SFDX_PROJECT_PATH`.
2. **Bootstraps Salesforce VS Code extensions** by running `scripts/bootstrap-extensions.js`, which downloads missing VSIX files and extracts Agentforce, core, and services into the locations VS Code/WebdriverIO expects.
3. **Registers extensions** in `~/.wdio-vscode-service/storage/extensions/extensions.json` so VS Code dependency resolution sees them.
4. **Copies SFDX auth files** from `~/.sfdx/*.json` into the test VS Code user-data directory so the test instance can authenticate to your org without a login prompt.

### `wdio.conf.mts`

Pure test-runner configuration. Key decisions:

- **`disableExtensions: false`** — overrides the `disableExtensions: true` constant hardcoded in `wdio-vscode-service`, which would otherwise block all installed extensions from activating.
- **No `--profile`** — named VS Code profiles have an isolated extension registry that cannot see extensions installed in the global storage dir, causing dependency checks to fail.
- **`extensionPath: __dirname`** — the `vibes-prompt-runner` host extension is loaded via `--extension-development-path`.
- **`update.mode: none`** — prevents VS Code from checking for updates. Without this, Squirrel.Mac silently replaces the pinned 1.92.0 binary, causing a ChromeDriver version mismatch and ~20 retry loops ending in EPIPE crashes.
- **`onPrepare` hook** — patches `wdio-vscode-service/dist/chromium/index.js` to strip Chrome-only CLI flags (including `--disable-extensions`) and correctly expand array-valued flags before they reach VS Code.
- **`onWorkerStart` hook** — runs after VS Code has been downloaded. Checks the bundle version (throws if Squirrel has updated it), wipes the Squirrel update cache, patches VS Code's `main.js` to silence unknown-option warnings, and re-signs the `.app` bundle with an ad-hoc identity so macOS doesn't flag it as damaged.

### `scripts/patch-wdio.js`

Applied automatically during `npm install` (via `postinstall`) and again by both `onPrepare` and `onWorkerStart`:

- **Patch 1 – `chromium/index.js`**: strips Chrome-only flags, expands array CLI values into individual `--flag=value` args, and filters out `false`/`"false"` entries.
- **Patch 2 – VS Code `main.js`**: silences `onUnknownOption` handlers to prevent unknown flag warnings from causing EPIPE crashes; then re-signs the `.app` bundle with `codesign --force --deep --sign -`.

## Requirements

- Node 20 (managed via [Volta](https://volta.sh/))
- `sf` CLI authenticated to your Salesforce org (`sf org login web`)
- `unzip` (built-in on macOS/Linux; available via `apt install unzip` on Debian/Ubuntu)
- **Linux cloud hosts**: a virtual display (Xvfb) — VS Code requires a display even in CI. See [Linux / cloud setup](#linux--cloud-setup).

## First-time setup

`test/extensions/` is gitignored. Vibes Prompt Runner can now bootstrap the required Salesforce VS Code extensions automatically from the VS Code Marketplace. The old manual curl/unzip flow is no longer required for normal local or CI use.

### 1. Install Node dependencies

```sh
npm install
```

### 2. Bootstrap Salesforce VS Code extensions

This downloads missing VSIX files, extracts Agentforce into `test/extensions/`, and installs the pinned Salesforce core/services extensions into `~/.wdio-vscode-service/storage/extensions/`.

```sh
npm exec vpr -- bootstrap
# or, from this repo checkout:
node bin/ava.js bootstrap
```

You can skip this explicit step if you want: `npm test` runs `scripts/setup.js`, and setup automatically bootstraps missing extensions before VS Code starts. Running it once up front makes first-run failures easier to diagnose.

Use `EXTENSIONS_PATH=/some/path` if you want the downloaded VSIXes and extracted Agentforce extension outside the repo checkout.

### 3. Authenticate with Salesforce

The test authenticates using a **Salesforce auth URL** — a self-contained credential string that works identically locally and in CI without interactive login prompts.

**Choose a mode, then get the corresponding auth URL:**

**Scratch org rotation (default — recommended for CI)**
Each run gets its own isolated org with a fresh Agentforce Pro model quota.
`SFDX_AUTH_URL` must point to your **Dev Hub** (not a regular org):

```sh
sf org display --verbose --target-org <dev-hub-alias> --json | jq -r '.result.sfdxAuthUrl'
```

**Target org mode**
Runs every time against the same specific org. All runs share that org's Pro model quota.
Set `TARGET_ORG_AUTH_URL` to the target org's auth URL (leave `SFDX_AUTH_URL` unset):

```sh
sf org display --verbose --target-org <my-org-alias> --json | jq -r '.result.sfdxAuthUrl'
```

> **Tip:** Auth URLs encode your session token. Treat them like passwords — don't commit them to git.

### 4. Configure `.env`

Create a `.env` file at the project root (choose one of the two modes):

```sh
# ── Scratch org rotation (default) ───────────────────────────────────────────
# SFDX_AUTH_URL must be your Dev Hub auth URL.
SFDX_AUTH_URL=force://PlatformCLI::your-token@yourdevhub.my.salesforce.com

# ── Target org mode (alternative) ────────────────────────────────────────────
# Uncomment and set TARGET_ORG_AUTH_URL; comment out SFDX_AUTH_URL.
# TARGET_ORG_AUTH_URL=force://PlatformCLI::your-token@yourtargetorg.my.salesforce.com

# The prompt sent to Agentforce — change this to whatever you want to test
PROMPT='Run this query against the default org: sf data query -q "SELECT Id FROM Account LIMIT 1" --json'

AUTO_APPROVE_COMMANDS=1
```

See [Environment variables](#environment-variables) for all available keys.

### 5. Run the tests

```sh
npm test
```

On first run, `wdio-vscode-service` will download VS Code `1.92.0` into `.wdio-vscode-service/`. Subsequent runs reuse the cached download.

## npm / beta CLI usage

Vibes Prompt Runner can also be used as an npm-installed CLI. This is the path intended for beta publishing.

```sh
# once published under the beta dist-tag
npm install -g vibes-prompt-runner@beta

# safe smoke commands: no Salesforce setup, no VS Code launch
vpr --help
vpr --version

# download/install required Salesforce VS Code extensions
vpr bootstrap

# run from the consumer project directory after creating .env
vpr
```

The CLI treats the current working directory as the consumer project root. That is where `.env`, `sfdx-project/`, logs, and generated run artifacts live. The installed package directory is used only for Vibes Prompt Runner's own scripts, WebdriverIO config, and harness files.

## Running tests

```sh
npm install
npm test
```

`npm test` runs `npm run wdio` which triggers `prewdio` (setup) automatically before starting the test runner.

### Coverage

```sh
npm run buildup   # builds with istanbul instrumentation
npm test
```

Raw coverage data is written to `coverage/raw/`.

## Environment variables

All variables are read from `.env` at the project root. Shell environment variables always take precedence over `.env`.

### Authentication

Two modes, determined by which variable is set:

| Variable | Description |
|---|---|
| `SFDX_AUTH_URL` | **Scratch org rotation (default).** Must be your **Dev Hub** auth URL. Each run creates or reuses a scratch org, giving it an isolated Agentforce Pro model quota. Get it with `sf org display --verbose --target-org <dev-hub-alias> --json \| jq -r '.result.sfdxAuthUrl'`. |
| `TARGET_ORG_AUTH_URL` | **Target org mode.** Auth URL of a specific org to run against directly. Scratch org creation is skipped. All runs share this org's Pro model quota. Get it with `sf org display --verbose --target-org <alias> --json \| jq -r '.result.sfdxAuthUrl'`. Do not set `SFDX_AUTH_URL` when using this. |

In GitHub Actions, store the chosen secret under **Settings → Secrets → Actions** and pass it to the engine workflow.

### Scratch orgs

Scratch org rotation is the **default mode**. Each run gets its own isolated org with its own Agentforce Pro model quota. Without isolation, concurrent or repeated runs share the same quota and may be automatically downgraded to the Core model.

Scratch org creation runs during `scripts/setup.js` (before VS Code starts), so VS Code is authenticated against the scratch org from the beginning of the run. The full lifecycle is automatic:

1. `setup.js` sets the authenticated org as the Dev Hub, then creates or reuses a scratch org
2. The test runs against that scratch org (isolated Pro model quota)
3. If Core model is detected (quota hit), the scratch org is **deleted at the end of the run** — the next run creates a fresh one with a full quota

`SFDX_AUTH_URL` must be your **Dev Hub** auth URL (not a regular org):

```sh
sf org display --verbose --target-org <dev-hub-alias> --json | jq -r '.result.sfdxAuthUrl'
```

| Variable | Default | Description |
|---|---|---|
| `SCRATCH_ORG_DURATION` | `1` | Lifetime in days for newly created scratch orgs. Has no effect if an existing org is reused. |
| `SCRATCH_ORG_DEF` | _(auto)_ | Path to a scratch org definition JSON. Defaults to `sfdx-project/config/project-scratch-def.json` if present, otherwise a minimal inline definition is generated. |

**To use a permanent dev/sandbox org instead:** set `TARGET_ORG_AUTH_URL` (and leave `SFDX_AUTH_URL` unset). The test will run Agentforce against that org directly, skipping all scratch org logic.

### Test behaviour

| Variable | Default | Description |
|---|---|---|
| `PROMPT` | _(required)_ | The prompt text sent to Agentforce. |
| `AUTO_APPROVE_COMMANDS` | `0` | Set to `1` to auto-approve all Agentforce command execution prompts. |
| `AUTO_SELECT_OPTION` | `0` | Set to `1` to auto-select the first option when Agentforce presents multiple choices (e.g. "Which approach?"). When `0`, the run fails with a `NEEDS_INPUT` log section listing all options — use this to improve your prompt so it answers the question upfront. |
| `AVA_PROFILE` | _(optional)_ | Built-in prompt profile name. `live-analysis` tells Agentforce to query the authenticated org directly. `live-metadata` tells Agentforce to fetch metadata from the org already authenticated for the run: the selected scratch org in scratch mode, or the target org in target-org mode. |
| `SAFE_COMMANDS_ALLOWLIST` | _(optional)_ | Comma-separated commands to add to Agentforce's safe commands allowlist. When set, Vibes Prompt Runner opens the Agentforce UI and seeds the allowlist before the prompt runs. When unset, Vibes Prompt Runner uses a built-in default allowlist for the active profile: read/query org commands for standard analysis profiles, and a metadata retrieval set for `live-metadata`. |
| `SFDX_PROJECT_PATH` | `sfdx-project` | SFDX workspace root opened in VS Code. Override to point at a real project and run against its metadata. Run logs are written to `<SFDX_PROJECT_PATH>/logs/`. |
| `RESULTS_API_URL` | _(optional)_ | URL to POST test results to after each run. |
| `RESULTS_API_KEY` | _(optional)_ | Bearer token for `RESULTS_API_URL`. |

### Example `.env`

```sh
# ── Scratch org rotation (default) ───────────────────────────────────────────
# SFDX_AUTH_URL must be your Dev Hub auth URL.
# sf org display --verbose --target-org <dev-hub-alias> --json | jq -r '.result.sfdxAuthUrl'
SFDX_AUTH_URL=force://PlatformCLI::your-token-here@yourdevhub.my.salesforce.com
SCRATCH_ORG_DURATION=1

# ── Target org mode (alternative — comment out SFDX_AUTH_URL above if using this) ──
# sf org display --verbose --target-org <alias> --json | jq -r '.result.sfdxAuthUrl'
# TARGET_ORG_AUTH_URL=force://PlatformCLI::your-token-here@yourtargetorg.my.salesforce.com

# What to ask Agentforce
PROMPT='Run this query: sf data query -q "SELECT Id FROM Account LIMIT 1" --json'

AUTO_APPROVE_COMMANDS=1
```

### GitHub Actions

Add one secret to your repository under **Settings → Secrets → Actions** — choose based on which mode you want:

| Mode | Secret to add |
|---|---|
| Scratch org rotation (default) | `SFDX_AUTH_URL` — your Dev Hub auth URL |
| Target org | `TARGET_ORG_AUTH_URL` — your target org auth URL |

The workflow (`ava-engine.yml`) handles everything else: authenticating, installing extensions, running VS Code headlessly with Xvfb, and posting results back to the triggering issue.

```yaml
# Scratch org rotation (default)
uses: Halmanandco/vibes-prompt-runner/.github/workflows/ava-engine.yml@main
with:
  prompt: "Your prompt here"
secrets:
  SFDX_AUTH_URL: ${{ secrets.SFDX_AUTH_URL }}

# --- OR ---

# Target org mode
uses: Halmanandco/vibes-prompt-runner/.github/workflows/ava-engine.yml@main
with:
  prompt: "Your prompt here"
secrets:
  TARGET_ORG_AUTH_URL: ${{ secrets.TARGET_ORG_AUTH_URL }}
```

### Scheduled prompts

Scheduled prompts are supported through normal GitHub Actions cron. This is intentionally just an example workflow: nothing is scheduled unless a consuming repository copies it into `.github/workflows/`.

Copy `examples/scheduled-workflow.yml` to `.github/workflows/scheduled-vpr.yml` in the repo that should run on a timer, then edit the cron and prompt.

Key points:

- GitHub cron uses UTC.
- Keep `workflow_dispatch` enabled so you can test the scheduled prompt manually.
- Use `TARGET_ORG_AUTH_URL` for predictable beta testing against one org, or `SFDX_AUTH_URL` for scratch org rotation.
- Scheduled workflows should usually set `auto_approve: true` and use a read-only prompt/profile so they can run unattended.

Minimal scheduled workflow:

```yaml
name: Scheduled Vibes Prompt Runner Prompt

on:
  schedule:
    - cron: "0 13 * * 1-5" # weekdays at 13:00 UTC
  workflow_dispatch:

jobs:
  scheduled-vpr:
    uses: Halmanandco/vibes-prompt-runner/.github/workflows/ava-engine.yml@main
    with:
      prompt: "Run a daily Salesforce org health check and summarize risks."
      ava_profile: live-analysis
      auto_approve: true
      auto_select: true
    secrets:
      TARGET_ORG_AUTH_URL: ${{ secrets.TARGET_ORG_AUTH_URL }}
      CALLER_GITHUB_TOKEN: ${{ secrets.GITHUB_TOKEN }}
      AVA_CHECKOUT_TOKEN: ${{ secrets.AVA_CHECKOUT_TOKEN }}
```

### Auto-approving commands in CI

There are two ways to enable auto-approval of Agentforce command execution prompts:

**Local (`.env`)** — set `AUTO_APPROVE_COMMANDS=1` in your `.env` file.

**CI / issue body** — add `[x] auto-approve` anywhere in the issue body when using the caller workflow from `examples/caller-workflow.yml`. The `parse` job detects this and passes `auto_approve: true` to the engine.

Example issue body:
```
Run this query: sf data query -q "SELECT Id FROM Account LIMIT 1" --json

[x] auto-approve
```

Without `[x] auto-approve` in the issue body, the workflow will pause and fail if Agentforce asks for command approval (the default is safe — no commands run without explicit opt-in).

If you want to pre-seed Agentforce's safe commands allowlist without using blanket command approval, set `SAFE_COMMANDS_ALLOWLIST` locally or add a `safe-commands:` line in the issue body when using the example caller workflow.

## Project structure

```
scripts/
  bootstrap-extensions.js # downloads/extracts Salesforce VS Code extensions
  setup.js                # pre-test setup: scaffolds workspace, bootstraps extensions, copies auth files
  patch-wdio.js           # patches wdio-vscode-service and VS Code main.js
test/
  extensions/           # gitignored — populated by vpr bootstrap/setup
    salesforcedx-einstein-gpt/       # extracted einstein extension
    salesforcedx-einstein-gpt.vsix
    salesforcedx-vscode-core.vsix
    salesforcedx-vscode-services.vsix
  specs/
    test.e2e.ts         # WebdriverIO test specs
sfdx-project/           # scaffolded SFDX workspace, gitignored
  logs/                 # run logs written here (not in the ava repo), gitignored
wdio.conf.mts           # WebdriverIO configuration
```

## Linux / cloud setup

VS Code requires a graphical display. On a headless Linux server, start a virtual display before running tests:

```sh
# Install Xvfb if not present (Debian/Ubuntu)
apt-get install -y xvfb

# Start a virtual display, then run tests
Xvfb :99 -screen 0 1280x1024x24 &
export DISPLAY=:99
npm test
```

Or wrap it with `xvfb-run`:

```sh
xvfb-run --auto-servernum npm test
```

No other Linux-specific configuration is needed. The macOS-specific Squirrel protection and `codesign` steps are automatically skipped on non-macOS platforms.

## macOS-specific notes

### Squirrel auto-updater

VS Code ships a background updater (Squirrel.Mac) that silently replaces the app bundle with the latest version. Three defences are in place:

1. **`update.mode: none`** in VS Code user settings — suppresses the in-app update check.
2. **Squirrel cache wipe** in `onWorkerStart` — deletes `~/Library/Caches/com.microsoft.VSCode.ShipIt/` before each test worker starts, discarding any staged update.
3. **Version guard** in `onWorkerStart` — reads the bundle's `package.json` and throws if the version no longer matches `1.92.0`, clearing the wdio cache so `npm test` re-downloads the correct version on the next run.

If you see VS Code launching many times in a loop or `EPIPE` errors, it usually means the binary was replaced. Delete `.wdio-vscode-service/` and re-run `npm test`.

### Code signing

Patching `main.js` inside the `.app` bundle invalidates macOS's Gatekeeper signature, which shows a "damaged" dialog. `patch-wdio.js` automatically re-signs the bundle with an ad-hoc identity (`codesign --force --deep --sign -`) after each patch.

If VS Code shows a "damaged, move to Bin" dialog anyway, delete `.wdio-vscode-service/` and re-run `npm test` to get a clean download that will be patched and re-signed correctly.

## Known Issues

### VS Code fails to start on GitHub Actions (`DevToolsActivePort file doesn't exist`)

**Status:** Fixed (Ubuntu 24.04 AppArmor user-namespace restriction).

`ubuntu-latest` now maps to Ubuntu 24.04, which ships with `kernel.apparmor_restrict_unprivileged_userns=1`. This blocks the `CLONE_NEWUSER` call that Electron's zygote process makes at startup — even when `--no-sandbox` is passed to the main process — causing VS Code to exit cleanly with code 0 before DevTools can bind.

**Fix applied:**
1. The workflow runs `sudo sysctl -w kernel.apparmor_restrict_unprivileged_userns=0 || true` before the test step.
2. `--disable-setuid-sandbox` is passed alongside `--disable-gpu` and `--disable-dev-shm-usage` via `vscodeArgs` in `wdio.conf.mts`.

**Note on status reporting:** The workflow uses `exit 0` to always succeed (so it can post logs back to the issue). The real test exit code is captured and reflected in the legacy issue label (`ava-success` vs `ava-failed`) and the comment emoji.
