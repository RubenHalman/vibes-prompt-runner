import type * as vscode from 'vscode';

// Ava is not a user-facing VS Code extension. WebdriverIO's VS Code service
// requires an extensionDevelopmentPath with a valid extension entrypoint, while
// Ava's actual behavior lives in test/specs/test.e2e.ts and is launched by the
// CLI through wdio.conf.mts. Keep this entrypoint intentionally inert.
export function activate(_context: vscode.ExtensionContext): void {}

export function deactivate(): void {}
