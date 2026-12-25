"use strict";
const assert = require("node:assert/strict");
const { test } = require("node:test");
const {
	normalizeServerUrl,
	isServerUrl,
	isTicketUrl,
	isTrustedPrintSender,
} = require("../src/policy.cjs");
const origin = "https://restaurant.example";
const uuid = "9a5d601f-89c7-447e-938c-90044e272493";

test("normalizes HTTPS servers and supports loopback development", () => {
	assert.equal(normalizeServerUrl(" https://RESTAURANT.example:443/ "), origin);
	for (const host of ["localhost", "127.0.0.1", "[::1]"])
		assert.equal(
			normalizeServerUrl(`http://${host}:3000`),
			`http://${host}:3000`,
		);
});
test("rejects insecure LAN URLs, credentials, non-web schemes and injected settings", () => {
	for (const value of [
		"http://192.168.1.10:3000",
		"http://restaurant.example",
		"https://user:pass@restaurant.example",
		"file:///C:/secret",
		"javascript:alert(1)",
		"https://restaurant.example/login",
		`${origin}?token=secret`,
		`${origin}#config`,
		{},
		"",
	]) {
		assert.throws(() => normalizeServerUrl(value));
	}
});
test("matches the exact origin rather than a hostname prefix", () => {
	assert.equal(isServerUrl(`${origin}/orders`, origin), true);
	for (const url of [
		"https://restaurant.example.evil.test",
		"https://restaurant.example@evil.test",
		"https://restaurant.example:8443",
		"http://restaurant.example",
		"file:///secret",
	])
		assert.equal(isServerUrl(url, origin), false);
});
test("limits native printing to valid receipt, report and order document routes", () => {
	for (const route of [
		"/caisse/recu/42",
		"/caisse/rapport/42",
		`/orders/bons/12/${uuid}`,
		"/orders/ticket?table=1",
		"/orders/ticket?order=42",
	])
		assert.equal(isTicketUrl(origin + route, origin), true);
	for (const route of [
		"/caisse",
		"/caisse/recu/0",
		"/caisse/recu/42/other",
		"/caisse/rapport/0",
		"/caisse/rapport/42/other",
		"/orders/bons/12/not-a-key",
		"/orders/ticket/other",
		"/login",
		"/reports",
		"/api/v1/encaissements/1/recu",
	])
		assert.equal(isTicketUrl(origin + route, origin), false);
	assert.equal(isTicketUrl(`https://evil.test/caisse/recu/42`, origin), false);
	assert.equal(isTicketUrl(`https://evil.test/orders/ticket?table=1`, origin), false);
});
test("requires a registered top frame and rechecks the current ticket URL", () => {
	const mainFrame = { url: `${origin}/caisse/recu/42` };
	const sender = {
		id: 1,
		mainFrame,
		isDestroyed: () => false,
		getURL: () => mainFrame.url,
	};
	const event = { sender, senderFrame: mainFrame };
	assert.equal(isTrustedPrintSender(event, origin, new Set([1])), true);
	const reportFrame = { url: `${origin}/caisse/rapport/42` };
	const reportSender = {
		...sender,
		id: 2,
		mainFrame: reportFrame,
		getURL: () => reportFrame.url,
	};
	assert.equal(
		isTrustedPrintSender(
			{ sender: reportSender, senderFrame: reportFrame },
			origin,
			new Set([2]),
		),
		true,
	);
	assert.equal(isTrustedPrintSender(event, origin, new Set()), false);
	assert.equal(
		isTrustedPrintSender(
			{ ...event, senderFrame: { ...mainFrame } },
			origin,
			new Set([1]),
		),
		false,
	);
	sender.getURL = () => `${origin}/login`;
	assert.equal(isTrustedPrintSender(event, origin, new Set([1])), false);
});
