"use strict";

const { isTrustedPrintSender } = require("./policy.cjs");

function createTicketPrinter(getSettings, contentsIds) {
	const busy = new Set();
	return async function printTicket(event) {
		const settings = getSettings();
		if (!isTrustedPrintSender(event, settings.serverUrl, contentsIds)) {
			return {
				ok: false,
				message: "L’impression est réservée aux tickets du serveur configuré.",
			};
		}
		const contents = event.sender;
		if (busy.has(contents.id))
			return {
				ok: false,
				message: "Une impression est déjà en cours pour ce ticket.",
			};
		busy.add(contents.id);
		try {
			if (settings.silentPrint && !settings.printerName) {
				return {
					ok: false,
					message: "Choisissez une imprimante dans les paramètres de Chez Léa.",
				};
			}
			if (settings.printerName) {
				const printers = await contents.getPrintersAsync();
				if (
					!printers.some((printer) => printer.name === settings.printerName)
				) {
					return {
						ok: false,
						message:
							"L’imprimante configurée est introuvable. Vérifiez sa connexion et les paramètres de Chez Léa.",
					};
				}
			}
			// Recheck after the asynchronous lookup: the window may have navigated.
			if (!isTrustedPrintSender(event, settings.serverUrl, contentsIds)) {
				return {
					ok: false,
					message: "Le ticket a changé. Rouvrez-le avant d’imprimer.",
				};
			}
			await new Promise((resolve, reject) => {
				contents.print(
					{
						silent: settings.silentPrint,
						deviceName: settings.printerName,
						printBackground: true,
					},
					(success) => {
						if (success) resolve();
						else reject(new Error("print_failed"));
					},
				);
			});
			return { ok: true };
		} catch {
			return {
				ok: false,
				message:
					"Impression annulée ou non confirmée. Vérifiez le papier et l’imprimante avant de réessayer. Le paiement reste enregistré.",
			};
		} finally {
			busy.delete(contents.id);
		}
	};
}

module.exports = { createTicketPrinter };
