const form = document.getElementById("settings-form");
const server = document.getElementById("server-url");
const printer = document.getElementById("printer");
const silent = document.getElementById("silent-print");
const error = document.getElementById("error");
const status = document.getElementById("status");
const save = document.getElementById("save");
const fields = document.getElementById("fields");
const refresh = document.getElementById("refresh-printers");

function showError(message) {
	error.textContent = message;
	error.hidden = !message;
}

async function loadPrinters(selected = printer.value) {
	refresh.disabled = true;
	try {
		const printers = await window.chezleaSettings.printers();
		printer.replaceChildren(
			new Option("Choisir dans la fenêtre d’impression", ""),
		);
		for (const device of printers) {
			const label = device.displayName || device.name;
			printer.add(
				new Option(
					device.isDefault ? `${label} (par défaut)` : label,
					device.name,
				),
			);
		}
		if (selected && !printers.some((device) => device.name === selected)) {
			printer.add(new Option(`${selected} (indisponible)`, selected));
		}
		printer.value = selected;
	} finally {
		refresh.disabled = false;
	}
}

refresh.addEventListener("click", async () => {
	showError("");
	try {
		await loadPrinters();
	} catch {
		showError("Impossible de lire les imprimantes Windows. Réessayez.");
	}
});
form.addEventListener("submit", async (event) => {
	event.preventDefault();
	if (save.disabled) return;
	showError("");
	save.disabled = true;
	fields.disabled = true;
	status.textContent = "Connexion au serveur…";
	try {
		const result = await window.chezleaSettings.save({
			serverUrl: server.value,
			printerName: printer.value,
			silentPrint: silent.checked,
		});
		if (!result.ok) showError(result.message);
	} catch {
		showError("Impossible d’enregistrer les paramètres. Réessayez.");
	} finally {
		save.disabled = false;
		fields.disabled = false;
		status.textContent = "";
	}
});

(async () => {
	save.disabled = true;
	try {
		const settings = await window.chezleaSettings.read();
		server.value = settings.serverUrl;
		silent.checked = settings.silentPrint;
		await loadPrinters(settings.printerName);
	} catch {
		showError(
			"Impossible de charger les paramètres du poste. Fermez puis relancez Chez Léa.",
		);
	} finally {
		save.disabled = false;
	}
})();
