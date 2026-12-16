"use strict";

const path = require("node:path");
const { pathToFileURL } = require("node:url");
const { createHash } = require("node:crypto");
const {
	app,
	BrowserWindow,
	Menu,
	dialog,
	ipcMain,
	net,
	session,
} = require("electron");
const {
	DEFAULT_SETTINGS,
	readSettings,
	writeSettings,
	validateSettings,
} = require("./settings.cjs");
const { isServerUrl } = require("./policy.cjs");
const { createTicketPrinter } = require("./printing.cjs");

const settingsPage = path.join(__dirname, "settings.html");
const settingsPageUrl = pathToFileURL(settingsPage).href;
const loadingPage = path.join(__dirname, "loading.html");
const loadingPageUrl = pathToFileURL(loadingPage).href;
const icon = path.join(__dirname, "../assets/brand-logo.png");
const contentsIds = new Set();
const popupWindows = new Set();
let settings = { ...DEFAULT_SETTINGS };
let mainWindow = null;
let settingsWindow = null;
let applicationSession = null;
let connecting = false;
let quitting = false;
let connectToken = 0;

const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

function isServerReachable(url, sessionInstance, timeoutMs = 5000) {
	return new Promise((resolve) => {
		let settled = false;
		const finish = (value) => {
			if (settled) return;
			settled = true;
			clearTimeout(timer);
			resolve(value);
		};
		const request = net.request({
			method: "GET",
			url,
			session: sessionInstance,
			useSessionCookies: false,
		});
		const timer = setTimeout(() => {
			try {
				request.abort();
			} catch {}
			finish(false);
		}, timeoutMs);
		request.on("response", (response) => {
			response.on("data", () => {});
			response.on("end", () => finish(true));
			response.on("error", () => finish(true));
		});
		request.on("error", () => finish(false));
		request.on("abort", () => finish(false));
		try {
			request.end();
		} catch {
			finish(false);
		}
	});
}

function webPreferences(partition, preload = "preload.cjs") {
	return {
		partition,
		preload: path.join(__dirname, preload),
		nodeIntegration: false,
		nodeIntegrationInSubFrames: false,
		contextIsolation: true,
		sandbox: true,
		webSecurity: true,
		allowRunningInsecureContent: false,
		webviewTag: false,
	};
}

function configureContents(window, allowBlank = false) {
	const contents = window.webContents;
	contentsIds.add(contents.id);
	contents.once("destroyed", () => contentsIds.delete(contents.id));
	const navigationAllowed = (url) =>
		url === loadingPageUrl ||
		(allowBlank && url === "about:blank") ||
		isServerUrl(url, settings.serverUrl);
	for (const eventName of [
		"will-navigate",
		"will-frame-navigate",
		"will-redirect",
	]) {
		contents.on(eventName, (event) => {
			if (!navigationAllowed(event.url)) event.preventDefault();
		});
	}
	contents.on("will-attach-webview", (event) => event.preventDefault());
	contents.setWindowOpenHandler(({ url }) => {
		if (
			popupWindows.size >= 6 ||
			(!isServerUrl(url, settings.serverUrl) && url !== "about:blank")
		) {
			return { action: "deny" };
		}
		return {
			action: "allow",
			createWindow: (options) => {
				const child = new BrowserWindow({
					...options,
					title: "Chez Léa — Document",
					icon,
					width: 550,
					height: 800,
					minWidth: 340,
					minHeight: 480,
					autoHideMenuBar: true,
					webPreferences: webPreferences(applicationSession.partition),
				});
				popupWindows.add(child);
				child.once("closed", () => popupWindows.delete(child));
				configureContents(child, true);
				return child.webContents;
			},
		};
	});
}

function openSettings() {
	if (settingsWindow && !settingsWindow.isDestroyed()) {
		settingsWindow.show();
		settingsWindow.focus();
		return;
	}
	settingsWindow = new BrowserWindow({
		title: "Chez Léa — Configuration",
		icon,
		width: 660,
		height: 740,
		minWidth: 440,
		minHeight: 620,
		autoHideMenuBar: true,
		webPreferences: webPreferences("chezlea-settings", "settings-preload.cjs"),
	});
	settingsWindow.webContents.setWindowOpenHandler(() => ({ action: "deny" }));
	for (const eventName of [
		"will-navigate",
		"will-frame-navigate",
		"will-redirect",
	]) {
		settingsWindow.webContents.on(eventName, (event) => {
			if (event.url !== settingsPageUrl) event.preventDefault();
		});
	}
	settingsWindow.once("closed", () => {
		settingsWindow = null;
		if (!mainWindow && !quitting) app.quit();
	});
	settingsWindow
		.loadFile(settingsPage)
		.catch(() =>
			dialog.showErrorBox("Chez Léa", "Impossible d’ouvrir les paramètres."),
		);
}

function requireSettingsSender(event) {
	if (
		!settingsWindow ||
		settingsWindow.isDestroyed() ||
		event.sender !== settingsWindow.webContents ||
		event.senderFrame !== settingsWindow.webContents.mainFrame ||
		event.senderFrame.url !== settingsPageUrl
	) {
		throw new Error("Accès refusé aux paramètres du poste.");
	}
}

function serverSession(serverUrl) {
	const key = createHash("sha256").update(serverUrl).digest("hex").slice(0, 24);
	const partition = `persist:chezlea-${key}`;
	const instance = session.fromPartition(partition);
	instance.setPermissionRequestHandler((_contents, _permission, callback) =>
		callback(false),
	);
	instance.setPermissionCheckHandler(() => false);
	return { partition, instance };
}

async function showLoading(window, status, detail) {
	if (!window || window.isDestroyed()) return;
	try {
		if (window.webContents.getURL() !== loadingPageUrl) {
			await window.loadFile(loadingPage);
		}
		if (window.isDestroyed()) return;
		await window.webContents.executeJavaScript(
			`window.chezleaLoading && window.chezleaLoading.setStatus(${JSON.stringify(status || "")}, ${JSON.stringify(detail || "")});`,
			true,
		);
	} catch {
		// Best-effort: retries continue even if the loader cannot be updated.
	}
}

async function ensureLoading(window, status, detail) {
	if (!window || window.isDestroyed()) return;
	if (window.webContents.getURL() !== loadingPageUrl) {
		await showLoading(window, status, detail);
	}
}

async function connect() {
	if (quitting || !settings.serverUrl) return;
	const token = ++connectToken;
	const targetUrl = settings.serverUrl;
	connecting = true;
	try {
		applicationSession = serverSession(targetUrl);
		if (!mainWindow || mainWindow.isDestroyed()) {
			mainWindow = new BrowserWindow({
				title: "Chez Léa",
				icon,
				width: 1400,
				height: 950,
				minWidth: 800,
				minHeight: 600,
				backgroundColor: "#f9f9fb",
				show: false,
				webPreferences: webPreferences(applicationSession.partition),
			});
			configureContents(mainWindow);
			mainWindow.once("ready-to-show", () => {
				if (mainWindow && !mainWindow.isDestroyed()) mainWindow.show();
			});
			mainWindow.once("closed", () => {
				mainWindow = null;
				for (const popup of popupWindows) popup.close();
			});
		}

		mainWindow.show();
		await showLoading(
			mainWindow,
			"Vérification de la connexion",
			"",
		);

		let attempt = 0;
		while (!quitting && token === connectToken && settings.serverUrl === targetUrl) {
			attempt += 1;
			const reachable = await isServerReachable(targetUrl, applicationSession.instance);
			if (quitting || token !== connectToken || settings.serverUrl !== targetUrl) return;
			if (!mainWindow || mainWindow.isDestroyed()) return;
			if (reachable) {
				try {
					await mainWindow.loadURL(targetUrl);
					if (token !== connectToken || settings.serverUrl !== targetUrl || quitting) return;
					mainWindow.show();
					return;
				} catch {
					// Server responded to probe but page load failed; fall through to retry.
				}
			}
			if (quitting || token !== connectToken || settings.serverUrl !== targetUrl) return;
			if (!mainWindow || mainWindow.isDestroyed()) return;
			const waitMs = Math.min(10000, 2000 + attempt * 500);
			const seconds = Math.ceil(waitMs / 1000);
			const message = `Serveur indisponible. Nouvelle tentative dans ${seconds} s… (essai ${attempt})`;
			if (mainWindow.webContents.getURL() === loadingPageUrl) {
				try {
					await mainWindow.webContents.executeJavaScript(
						`window.chezleaLoading && window.chezleaLoading.setStatus(${JSON.stringify(message)}, "");`,
						true,
					);
				} catch {
					await showLoading(mainWindow, message, "");
				}
			} else {
				await showLoading(mainWindow, message, "");
			}
			await sleep(waitMs);
		}
	} finally {
		if (token === connectToken) connecting = false;
	}
}

function installMenu() {
	Menu.setApplicationMenu(
		Menu.buildFromTemplate([
			{
				label: "Chez Léa",
				submenu: [
					{ label: "Accueil", accelerator: "Alt+Home", click: () => connect() },
					{
						label: "Paramètres du poste…",
						accelerator: "CommandOrControl+,",
						click: openSettings,
					},
					{ type: "separator" },
					{ role: "quit", label: "Quitter" },
				],
			},
			{
				label: "Édition",
				submenu: [
					{ role: "undo", label: "Annuler" },
					{ role: "redo", label: "Rétablir" },
					{ type: "separator" },
					{ role: "cut", label: "Couper" },
					{ role: "copy", label: "Copier" },
					{ role: "paste", label: "Coller" },
					{ role: "selectAll", label: "Tout sélectionner" },
				],
			},
			{
				label: "Affichage",
				submenu: [
					{ role: "reload", label: "Actualiser" },
					{ role: "resetZoom", label: "Taille réelle" },
					{ role: "zoomIn", label: "Agrandir" },
					{ role: "zoomOut", label: "Réduire" },
					{ role: "togglefullscreen", label: "Plein écran" },
				],
			},
		]),
	);
}

app.setName("Chez Léa");
// Avoid GPU driver crashes observed on some Windows workstations when resizing/maximizing.
// Set CHEZLEA_DISABLE_GPU=0 to re-enable hardware acceleration if needed.
if (process.env.CHEZLEA_DISABLE_GPU !== "0") {
	app.disableHardwareAcceleration();
}
if (!app.requestSingleInstanceLock()) {
	app.quit();
} else {
	app.on("second-instance", () => {
		const target = settingsWindow || mainWindow;
		if (target) {
			if (target.isMinimized()) target.restore();
			target.show();
			target.focus();
		}
	});
	app.on("before-quit", () => {
		quitting = true;
	});
	app.on("window-all-closed", () => app.quit());
	app
		.whenReady()
		.then(async () => {
			if (process.platform === "win32")
				app.setAppUserModelId("com.chezlea.desktop");
			const filename = path.join(app.getPath("userData"), "settings.json");
			try {
				settings = readSettings(filename);
			} catch (error) {
				dialog.showErrorBox("Configuration du poste", error.message);
			}
			ipcMain.handle(
				"chezlea:print-ticket",
				createTicketPrinter(() => settings, contentsIds),
			);
			ipcMain.handle("chezlea:settings-read", (event) => {
				requireSettingsSender(event);
				return settings;
			});
			ipcMain.handle("chezlea:printers", async (event) => {
				requireSettingsSender(event);
				const printers = await event.sender.getPrintersAsync();
				return printers.map(({ name, displayName, isDefault }) => ({
					name,
					displayName,
					isDefault,
				}));
			});
			ipcMain.handle("chezlea:settings-save", async (event, input) => {
				requireSettingsSender(event);
				try {
					const next = validateSettings(input);
					if (next.printerName) {
						const printers = await event.sender.getPrintersAsync();
						if (
							!printers.some((printer) => printer.name === next.printerName)
						) {
							throw new Error(
								"Cette imprimante n’est plus disponible. Actualisez la liste.",
							);
						}
					}
					// Never change a session underneath an open transaction or a pending print.
					if (next.serverUrl !== settings.serverUrl && mainWindow) {
						const { response } = await dialog.showMessageBox(settingsWindow, {
							type: "question",
							title: "Changer de serveur ?",
							message:
								"Le changement de serveur fermera les fenêtres de travail et les tickets ouverts.",
							detail:
								"Terminez les opérations en cours avant de continuer. Les données du serveur précédent sont conservées.",
							buttons: ["Annuler", "Changer de serveur"],
							defaultId: 0,
							cancelId: 0,
						});
						if (response !== 1)
							return { ok: false, message: "Changement de serveur annulé." };
					}
					requireSettingsSender(event);
					const previousUrl = settings.serverUrl;
					settings = writeSettings(filename, next);
					if (mainWindow && previousUrl !== settings.serverUrl) {
						for (const popup of popupWindows) popup.destroy();
						mainWindow.destroy();
					}
					// Start (or restart) connection. The loader retries until the server is ready.
					const needsConnect =
						!mainWindow ||
						mainWindow.isDestroyed() ||
						!isServerUrl(mainWindow.webContents.getURL(), settings.serverUrl);
					if (needsConnect) {
						void connect();
					}
					settingsWindow?.close();
					return { ok: true };
				} catch (error) {
					return {
						ok: false,
						message:
							error.message || "Impossible d’enregistrer les paramètres.",
					};
				}
			});
			installMenu();
			if (settings.serverUrl) await connect();
			else openSettings();
		})
		.catch((error) => {
			const detail =
				error && typeof error.message === "string" && error.message
					? `\n\nDétail : ${error.message}`
					: "";
			dialog.showErrorBox(
				"Chez Léa",
				`Impossible de démarrer l’application. Relancez Chez Léa.${detail}`,
			);
			app.quit();
		});
}
