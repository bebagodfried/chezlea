"use strict";
const assert = require("node:assert/strict");
const { test } = require("node:test");
const fs = require("node:fs");
const os = require("node:os");
const path = require("node:path");
const {
	DEFAULT_SETTINGS,
	validateSettings,
	readSettings,
	writeSettings,
} = require("../src/settings.cjs");
const settings = {
	serverUrl: "https://restaurant.example",
	printerName: "EPSON TM",
	silentPrint: true,
};

test("persists configuration atomically and omits unexpected fields", (context) => {
	const directory = fs.mkdtempSync(path.join(os.tmpdir(), "chezlea-settings-"));
	context.after(() => fs.rmSync(directory, { recursive: true, force: true }));
	const filename = path.join(directory, "settings.json");
	assert.deepEqual(readSettings(filename), DEFAULT_SETTINGS);
	writeSettings(filename, { ...settings, token: "must-not-persist" });
	assert.deepEqual(readSettings(filename), settings);
	writeSettings(filename, { ...settings, printerName: "Other printer" });
	assert.equal(readSettings(filename).printerName, "Other printer");
	assert.equal(
		fs.readFileSync(filename, "utf8").includes("must-not-persist"),
		false,
	);
	assert.deepEqual(fs.readdirSync(directory), ["settings.json"]);
	assert.throws(() =>
		writeSettings(filename, {
			...settings,
			serverUrl: "http://insecure.example",
		}),
	);
	assert.equal(readSettings(filename).printerName, "Other printer");
});
test("requires an explicitly selected printer for silent printing", () => {
	assert.throws(
		() => validateSettings({ ...settings, printerName: "" }),
		/Choisissez une imprimante/,
	);
	assert.deepEqual(
		validateSettings({ ...settings, printerName: "", silentPrint: false }),
		{ ...settings, printerName: "", silentPrint: false },
	);
	assert.throws(() => validateSettings({ ...settings, silentPrint: "true" }));
	assert.throws(() =>
		validateSettings({ ...settings, printerName: "bad\nprinter" }),
	);
});
test("reports corrupted configuration instead of silently discarding it", (context) => {
	const directory = fs.mkdtempSync(path.join(os.tmpdir(), "chezlea-settings-"));
	context.after(() => fs.rmSync(directory, { recursive: true, force: true }));
	const filename = path.join(directory, "settings.json");
	fs.writeFileSync(filename, "{not-json}");
	assert.throws(() => readSettings(filename), /illisible/);
	assert.equal(fs.readFileSync(filename, "utf8"), "{not-json}");
});
