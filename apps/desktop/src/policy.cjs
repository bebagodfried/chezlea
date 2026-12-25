"use strict";

function normalizeServerUrl(value) {
	if (typeof value !== "string" || value.length > 2048) {
		throw new Error("Saisissez l’adresse du serveur du restaurant.");
	}
	let url;
	try {
		url = new URL(value.trim());
	} catch {
		throw new Error("L’adresse du serveur est invalide.");
	}
	const loopback = ["localhost", "127.0.0.1", "[::1]"].includes(url.hostname);
	if (url.protocol !== "https:" && !(url.protocol === "http:" && loopback)) {
		throw new Error(
			"Utilisez HTTPS pour le serveur du restaurant. HTTP est accepté uniquement sur ce poste (localhost).",
		);
	}
	if (
		url.username ||
		url.password ||
		url.pathname !== "/" ||
		url.search ||
		url.hash
	) {
		throw new Error(
			"Indiquez seulement l’adresse et le port du serveur, sans chemin, identifiant ou paramètre.",
		);
	}
	return url.origin;
}

function isServerUrl(value, serverUrl) {
	try {
		const url = new URL(value);
		return url.origin === serverUrl && !url.username && !url.password;
	} catch {
		return false;
	}
}

function isTicketUrl(value, serverUrl) {
	if (!isServerUrl(value, serverUrl)) return false;
	const path = new URL(value).pathname;
	return (
		/^\/orders\/ticket\/?$/.test(path) ||
		/^\/caisse\/recu\/[1-9]\d*\/?$/.test(path) ||
		/^\/caisse\/rapport\/[1-9]\d*\/?$/.test(path) ||
		/^\/orders\/bons\/[1-9]\d*\/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\/?$/i.test(
			path,
		)
	);
}

function isTrustedPrintSender(event, serverUrl, contentsIds) {
	const contents = event.sender;
	return (
		!contents.isDestroyed() &&
		contentsIds.has(contents.id) &&
		event.senderFrame === contents.mainFrame &&
		isTicketUrl(event.senderFrame?.url, serverUrl) &&
		isTicketUrl(contents.getURL(), serverUrl)
	);
}

module.exports = {
	normalizeServerUrl,
	isServerUrl,
	isTicketUrl,
	isTrustedPrintSender,
};
