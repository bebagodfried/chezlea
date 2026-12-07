"use strict";
const { contextBridge, ipcRenderer } = require("electron");
contextBridge.exposeInMainWorld("chezleaSettings", {
	read: () => ipcRenderer.invoke("chezlea:settings-read"),
	printers: () => ipcRenderer.invoke("chezlea:printers"),
	save: (settings) => ipcRenderer.invoke("chezlea:settings-save", settings),
});
