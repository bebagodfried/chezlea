"use strict";

const assert = require("node:assert/strict");
const fs = require("node:fs");
const os = require("node:os");
const path = require("node:path");
const http = require("node:http");
const { app, BrowserWindow } = require("electron");
const { writeSettings } = require("../src/settings.cjs");

const directory = fs.mkdtempSync(
	path.join(os.tmpdir(), "chezlea-electron-server-"),
);
app.setPath("userData", directory);
let origin;
let ticketCookie = false;
const server = http.createServer((request, response) => {
	if (request.url === "/caisse/recu/42") {
		ticketCookie =
			request.headers.cookie?.includes("chezlea_smoke=shared-session") ?? false;
	}
	response.writeHead(200, {
		"Content-Type": "text/html; charset=utf-8",
		"Set-Cookie":
			"chezlea_smoke=shared-session; Path=/; HttpOnly; SameSite=Lax",
		"Content-Security-Policy": "default-src 'none'",
	});
	response.end(
		"<!doctype html><html><body><h1>Restaurant de test</h1></body></html>",
	);
});
const timeout = setTimeout(() => {
	console.error("Electron server smoke test timed out");
	app.exit(1);
}, 20000);

app.on("browser-window-created", (_event, window) => {
	console.log("Created fixture window");
	window.webContents.on("did-fail-load", (_event, code, description) =>
		console.log("Fixture load error", code, description),
	);
	window.webContents.on("did-finish-load", async () => {
		console.log("Loaded fixture", window.webContents.getURL());
		try {
			if (window.webContents.getURL() === `${origin}/`) {
				const denial = await window.webContents.executeJavaScript(
					"window.chezleaDesktop.printTicket()",
				);
				assert.equal(denial.ok, false);
				await window.webContents.executeJavaScript(`(() => {
          const ticket = window.open('', '_blank');
          ticket.opener = null;
          ticket.document.title = 'Préparation du reçu';
          ticket.location.replace('/caisse/recu/42');
          return true;
        })()`);
			} else if (window.webContents.getURL() === `${origin}/caisse/recu/42`) {
				const state = await window.webContents.executeJavaScript(`({
          bridge: typeof window.chezleaDesktop?.printTicket,
          node: typeof window.require,
          process: typeof window.process
        })`);
				assert.equal(state.bridge, "function");
				assert.equal(state.node, "undefined");
				assert.equal(state.process, "undefined");
				assert.equal(ticketCookie, true);
				assert.equal(BrowserWindow.getAllWindows().length, 2);
				console.log(
					"PASS: real Electron server window, reserved receipt popup, shared authenticated session and isolated preloads",
				);
				clearTimeout(timeout);
				app.quit();
			}
		} catch (error) {
			console.error(error);
			clearTimeout(timeout);
			app.exit(1);
		}
	});
});
app.on("quit", () => {
	server.close();
	fs.rmSync(directory, { recursive: true, force: true });
});
server.listen(0, "127.0.0.1", () => {
	origin = `http://127.0.0.1:${server.address().port}`;
	writeSettings(path.join(directory, "settings.json"), {
		serverUrl: origin,
		printerName: "",
		silentPrint: false,
	});
	require("../src/main.cjs");
});
