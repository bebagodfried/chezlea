"use strict";

const fs = require("node:fs");
const path = require("node:path");
const { randomUUID } = require("node:crypto");
const { normalizeServerUrl } = require("./policy.cjs");
const DEFAULT_SETTINGS = Object.freeze({
	serverUrl: "",
	printerName: "",
	silentPrint: false,
});

function validateSettings(input) {
	if (!input || typeof input !== "object")
		throw new Error("Configuration invalide.");
	const serverUrl = normalizeServerUrl(input.serverUrl);
	if (
		typeof input.printerName !== "string" ||
		input.printerName.length > 512 ||
		Array.from(input.printerName).some(
			(character) => character.charCodeAt(0) < 32,
		)
	) {
		throw new Error("Choisissez une imprimante valide.");
	}
	if (typeof input.silentPrint !== "boolean")
		throw new Error("Mode d’impression invalide.");
	if (input.silentPrint && !input.printerName)
		throw new Error(
			"Choisissez une imprimante pour activer l’impression directe.",
		);
	return {
		serverUrl,
		printerName: input.printerName,
		silentPrint: input.silentPrint,
	};
}

function readSettings(filename) {
	try {
		return validateSettings(JSON.parse(fs.readFileSync(filename, "utf8")));
	} catch (error) {
		if (error.code === "ENOENT") return { ...DEFAULT_SETTINGS };
		throw new Error(
			"La configuration enregistrée est illisible. Configurez à nouveau le serveur et l’imprimante.",
		);
	}
}

function writeSettings(filename, input) {
	const settings = validateSettings(input);
	fs.mkdirSync(path.dirname(filename), { recursive: true });
	const temporary = `${filename}.${randomUUID()}.tmp`;
	try {
		fs.writeFileSync(temporary, `${JSON.stringify(settings, null, 2)}\n`, {
			mode: 0o600,
			flag: "wx",
		});
		fs.renameSync(temporary, filename);
	} finally {
		fs.rmSync(temporary, { force: true });
	}
	return settings;
}

module.exports = {
	DEFAULT_SETTINGS,
	validateSettings,
	readSettings,
	writeSettings,
};
