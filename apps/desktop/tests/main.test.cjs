"use strict";
const assert = require("node:assert/strict");
const { test } = require("node:test");
const fs = require("node:fs");
const os = require("node:os");
const path = require("node:path");
const { EventEmitter } = require("node:events");
const { createRequire } = require("node:module");
const { runInNewContext } = require("node:vm");
const { writeSettings } = require("../src/settings.cjs");
const requireSource = createRequire(path.join(__dirname, "../src/main.cjs"));
const tick = () => new Promise((resolve) => setImmediate(resolve));

async function launch(context, configuration) {
	const directory = fs.mkdtempSync(path.join(os.tmpdir(), "chezlea-shell-"));
	context.after(() => fs.rmSync(directory, { recursive: true, force: true }));
	if (configuration)
		writeSettings(path.join(directory, "settings.json"), configuration);
	const handlers = new Map();
	const windows = [];
	const sessions = new Map();
	let nextId = 0;
	class Window extends EventEmitter {
		constructor(options) {
			super();
			this.options = options;
			this.urls = [];
			this.destroyed = false;
			this.webContents = new EventEmitter();
			Object.assign(this.webContents, {
				id: ++nextId,
				mainFrame: { url: "about:blank" },
				setWindowOpenHandler: (handler) => {
					this.popup = handler;
				},
				getURL: () => this.webContents.mainFrame.url,
				isDestroyed: () => this.destroyed,
				executeJavaScript: async () => {},
				getPrintersAsync: async () => [
					{ name: "EPSON TM", displayName: "Ticket printer", isDefault: true },
				],
			});
			windows.push(this);
		}
		async loadURL(url) {
			this.urls.push(url);
			this.webContents.mainFrame.url = url;
		}
		async loadFile(filename) {
			this.file = filename;
			this.webContents.mainFrame.url =
				require("node:url").pathToFileURL(filename).href;
		}
		isDestroyed() {
			return this.destroyed;
		}
		close() {
			this.destroyed = true;
			this.webContents.emit("destroyed");
			this.emit("closed");
		}
		destroy() {
			this.close();
		}
		show() {}
		focus() {}
		isMinimized() {
			return false;
		}
	}
	const app = new EventEmitter();
	Object.assign(app, {
		setName() {},
		disableHardwareAcceleration() {},
		requestSingleInstanceLock: () => true,
		quit() {},
		whenReady: async () => {},
		getPath: () => directory,
		setAppUserModelId() {},
	});
	const electron = {
		app,
		BrowserWindow: Window,
		Menu: {
			buildFromTemplate: (template) => template,
			setApplicationMenu: (menu) => {
				electron.menu = menu;
			},
		},
		dialog: {
			showErrorBox(title, message) {
				const err = new Error(`Unexpected startup error: ${title} :: ${message}`);
				err.title = title;
				err.detail = message;
				throw err;
			},
			showMessageBox: async () => ({ response: 1 }),
		},
		ipcMain: { handle: (name, handler) => handlers.set(name, handler) },
		net: {
			request: () => {
				const req = new EventEmitter();
				req.end = () => {
					const response = new EventEmitter();
					process.nextTick(() => {
						req.emit("response", response);
						process.nextTick(() => response.emit("end"));
					});
				};
				req.abort = () => {};
				return req;
			},
		},
		session: {
			fromPartition: (partition) => {
				const instance = {
					setPermissionRequestHandler: (fn) => {
						instance.request = fn;
					},
					setPermissionCheckHandler: (fn) => {
						instance.check = fn;
					},
				};
				sessions.set(partition, instance);
				return instance;
			},
		},
	};
	runInNewContext(
		fs.readFileSync(path.join(__dirname, "../src/main.cjs"), "utf8"),
		{
			require: (name) => (name === "electron" ? electron : requireSource(name)),
			__dirname: path.join(__dirname, "../src"),
			process: { platform: "win32", env: {} },
			setTimeout,
			clearTimeout,
		},
	);
	for (let i = 0; i < 20; i++) await tick();
	return { windows, handlers, sessions, electron, directory };
}
function settingsEvent(window) {
	return {
		sender: window.webContents,
		senderFrame: window.webContents.mainFrame,
	};
}
const configuration = {
	serverUrl: "https://restaurant.example",
	printerName: "EPSON TM",
	silentPrint: true,
};

test("first launch shows only local settings with isolation and no Node access", async (context) => {
	const f = await launch(context);
	assert.equal(f.windows.length, 1);
	const settings = f.windows[0];
	assert.ok(settings.file.endsWith("settings.html"));
	assert.equal(settings.options.webPreferences.sandbox, true);
	assert.equal(settings.options.webPreferences.nodeIntegration, false);
	assert.equal(settings.options.webPreferences.contextIsolation, true);
	assert.equal(settings.popup({ url: "https://evil.test" }).action, "deny");
	assert.throws(
		() =>
			f.handlers.get("chezlea:settings-read")({ sender: {}, senderFrame: {} }),
		/refusé/,
	);
	assert.equal(
		f.handlers.get("chezlea:settings-read")(settingsEvent(settings)).serverUrl,
		"",
	);
});
test("configured clients use an isolated persistent session and constrain every navigation", async (context) => {
	const f = await launch(context, configuration);
	const main = f.windows[0];
	assert.deepEqual(main.urls, [configuration.serverUrl]);
	assert.match(main.options.webPreferences.partition, /^persist:chezlea-/);
	assert.equal(main.options.webPreferences.webSecurity, true);
	for (const event of [
		"will-navigate",
		"will-frame-navigate",
		"will-redirect",
	]) {
		let prevented = false;
		main.webContents.emit(event, {
			url: `${configuration.serverUrl}/orders`,
			preventDefault() {
				prevented = true;
			},
		});
		assert.equal(prevented, false);
		main.webContents.emit(event, {
			url: "https://evil.test",
			preventDefault() {
				prevented = true;
			},
		});
		assert.equal(prevented, true);
	}
	const session = f.sessions.values().next().value;
	assert.equal(session.check(), false);
	let granted;
	session.request(null, "camera", (value) => {
		granted = value;
	});
	assert.equal(granted, false);
});
test("receipt popups share authentication but cannot navigate to a different server", async (context) => {
	const f = await launch(context, configuration);
	const main = f.windows[0];
	assert.equal(main.popup({ url: "https://evil.test" }).action, "deny");
	const popup = main.popup({ url: "about:blank" });
	assert.equal(popup.action, "allow");
	popup.createWindow({
		webPreferences: { nodeIntegration: true, sandbox: false },
	});
	const child = f.windows[1];
	assert.equal(
		child.options.webPreferences.partition,
		main.options.webPreferences.partition,
	);
	assert.equal(child.options.webPreferences.nodeIntegration, false);
	let prevented = false;
	child.webContents.emit("will-frame-navigate", {
		url: `${configuration.serverUrl}/caisse/recu/42`,
		preventDefault() {
			prevented = true;
		},
	});
	assert.equal(prevented, false);
	child.webContents.emit("will-frame-navigate", {
		url: "file:///secret",
		preventDefault() {
			prevented = true;
		},
	});
	assert.equal(prevented, true);
});
test("changing only the printer preserves the cashier's open page", async (context) => {
	const f = await launch(context, configuration);
	const main = f.windows[0];
	main.webContents.mainFrame.url = `${configuration.serverUrl}/caisse`;
	f.electron.menu[0].submenu[1].click();
	const settings = f.windows[1];
	const result = await f.handlers.get("chezlea:settings-save")(
		settingsEvent(settings),
		{ ...configuration, silentPrint: false },
	);
	assert.equal(result.ok, true);
	assert.equal(main.urls.length, 1);
	assert.equal(main.webContents.getURL(), `${configuration.serverUrl}/caisse`);
	assert.equal(settings.destroyed, true);
});
test("changing servers closes old windows and separates their session storage", async (context) => {
	const f = await launch(context, configuration);
	const original = f.windows[0];
	f.electron.menu[0].submenu[1].click();
	const settings = f.windows[1];
	const result = await f.handlers.get("chezlea:settings-save")(
		settingsEvent(settings),
		{ ...configuration, serverUrl: "https://other.example" },
	);
	assert.equal(result.ok, true);
	assert.equal(original.destroyed, true);
	const replacement = f.windows[2];
	for (
		let i = 0;
		i < 20 && replacement.webContents.getURL() !== "https://other.example";
		i++
	)
		await tick();
	assert.equal(replacement.webContents.getURL(), "https://other.example");
	assert.notEqual(
		replacement.options.webPreferences.partition,
		original.options.webPreferences.partition,
	);
});
