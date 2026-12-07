"use strict";
const assert = require("node:assert/strict");
const { test } = require("node:test");
const { createTicketPrinter } = require("../src/printing.cjs");

function fixture() {
	const settings = {
		serverUrl: "https://restaurant.example",
		printerName: "EPSON TM",
		silentPrint: true,
	};
	const frame = { url: `${settings.serverUrl}/caisse/recu/42` };
	const jobs = [];
	const sender = {
		id: 1,
		mainFrame: frame,
		isDestroyed: () => false,
		getURL: () => frame.url,
		getPrintersAsync: async () => [{ name: "EPSON TM" }],
		print: (options, callback) => {
			jobs.push(options);
			callback(true);
		},
	};
	return {
		settings,
		sender,
		frame,
		jobs,
		event: { sender, senderFrame: frame },
		print: createTicketPrinter(() => settings, new Set([1])),
	};
}

test("sends one native job to the configured printer without a dialog", async () => {
	const f = fixture();
	assert.deepEqual(await f.print(f.event), { ok: true });
	assert.deepEqual(f.jobs, [
		{ silent: true, deviceName: "EPSON TM", printBackground: true },
	]);
});
test("uses a print dialog until direct printing has been explicitly configured", async () => {
	const f = fixture();
	f.settings.silentPrint = false;
	f.settings.printerName = "";
	assert.equal((await f.print(f.event)).ok, true);
	assert.equal(f.jobs[0].silent, false);
});
test("never silently substitutes another printer if the configured one is unavailable", async () => {
	const f = fixture();
	f.sender.getPrintersAsync = async () => [{ name: "Other printer" }];
	const result = await f.print(f.event);
	assert.equal(result.ok, false);
	assert.match(result.message, /introuvable/);
	assert.equal(f.jobs.length, 0);
});
test("blocks untrusted pages and subframes from invoking native printing", async () => {
	const f = fixture();
	assert.equal(
		(await f.print({ ...f.event, senderFrame: { ...f.frame } })).ok,
		false,
	);
	f.frame.url = "https://evil.test/caisse/recu/42";
	assert.equal((await f.print(f.event)).ok, false);
	assert.equal(f.jobs.length, 0);
});
test("revalidates navigation after printer discovery", async () => {
	const f = fixture();
	f.sender.getPrintersAsync = async () => {
		f.frame.url = "https://restaurant.example/login";
		return [{ name: "EPSON TM" }];
	};
	assert.equal((await f.print(f.event)).ok, false);
	assert.equal(f.jobs.length, 0);
});
test("rejects concurrent requests but allows an explicit later reprint", async () => {
	const f = fixture();
	let done;
	f.sender.print = (options, callback) => {
		f.jobs.push(options);
		done = callback;
	};
	const pending = f.print(f.event);
	await new Promise((resolve) => setImmediate(resolve));
	assert.equal((await f.print(f.event)).ok, false);
	done(true);
	assert.equal((await pending).ok, true);
	const reprint = f.print(f.event);
	await new Promise((resolve) => setImmediate(resolve));
	done(true);
	assert.equal((await reprint).ok, true);
	assert.equal(f.jobs.length, 2);
});
test("reports an unconfirmed job without automatically reprinting", async () => {
	const f = fixture();
	f.sender.print = (_options, callback) => callback(false);
	const result = await f.print(f.event);
	assert.equal(result.ok, false);
	assert.match(result.message, /non confirmée/);
	assert.equal(f.jobs.length, 0);
});
