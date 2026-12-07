"use strict";
const { contextBridge, ipcRenderer } = require("electron");
contextBridge.exposeInMainWorld("chezleaDesktop", {
	printTicket: () => ipcRenderer.invoke("chezlea:print-ticket"),
});
