"use strict";

const assert = require("node:assert/strict");
const fs = require("node:fs");
const os = require("node:os");
const path = require("node:path");
const { app, BrowserWindow } = require("electron");

const directory = fs.mkdtempSync(
	path.join(os.tmpdir(), "chezlea-electron-smoke-"),
);
app.setPath("userData", directory);
const timeout = setTimeout(() => {
	console.error("Electron smoke test timed out");
	app.exit(1);
}, 20000);
app.on("window-all-closed", () => clearTimeout(timeout));
app.on("browser-window-created", (_event, window) => {
	window.webContents.once("did-finish-load", async () => {
		try {
			const state = await window.webContents.executeJavaScript(`({
        heading: document.querySelector('h1')?.textContent,
        bridge: typeof window.chezleaSettings?.read,
        node: typeof window.require,
        process: typeof window.process,
        logo: document.querySelector('img').naturalWidth
      })`);
			assert.equal(state.heading, "Configurer ce poste");
			assert.equal(state.bridge, "function");
			assert.equal(state.node, "undefined");
			assert.equal(state.process, "undefined");
			assert.ok(state.logo > 0);
			const config = await window.webContents.executeJavaScript(
				"window.chezleaSettings.read()",
			);
			assert.equal(config.serverUrl, "");
			const screenshot = process.env.CHEZLEA_SMOKE_SCREENSHOT;
			if (screenshot)
				fs.writeFileSync(screenshot, (await window.capturePage()).toPNG());
			console.log(
				"PASS: real Electron settings page, preload IPC, logo and renderer isolation",
			);
			assert.equal(BrowserWindow.getAllWindows().length, 1);
			clearTimeout(timeout);
			app.quit();
		} catch (error) {
			console.error(error);
			clearTimeout(timeout);
			app.exit(1);
		}
	});
});
app.on("quit", () => fs.rmSync(directory, { recursive: true, force: true }));
require("../src/main.cjs");
