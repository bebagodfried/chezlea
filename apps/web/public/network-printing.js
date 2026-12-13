(() => {
  let pending;
  window.ChezLeaNetworkPrinting = {
    request(documentRef) {
      if (pending) return pending;
      pending = (async () => {
        const notice = document.getElementById("print-error");
        const buttons = document.querySelectorAll("button");
        buttons.forEach((button) => {
          button.disabled = true;
        });
        try {
          const response = await fetch("/printing/request", {
            method: "POST",
            credentials: "same-origin",
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify(documentRef),
          });
          const result = await response.json();
          if (!response.ok)
            throw new Error(result.message || "Demande refusée.");
          const labels = {
            pending: "en attente",
            processing: "préparation",
            sending: "envoi en cours",
            sent: "transmis",
            failed: "échec avant envoi",
            uncertain: "résultat incertain — contrôler le papier",
          };
          notice.textContent = result.jobs.length
            ? result.jobs
                .map(
                  (job) =>
                    `${job.destination === "cuisine" ? "Cuisine" : "Caisse"} : ${labels[job.status] || job.status}`,
                )
                .join(" ; ")
            : "Aucun article à imprimer.";
          const link = document.createElement("a");
          link.href = "/printing";
          link.textContent = " Suivre les impressions";
          notice.appendChild(link);
          notice.hidden = false;
          return true;
        } catch (error) {
          notice.textContent = `${error.message || "Connexion interrompue."} Consultez le suivi avant de réessayer. Aucun autre mode d’impression n’a été lancé.`;
          notice.hidden = false;
          return false;
        } finally {
          buttons.forEach((button) => {
            button.disabled = false;
          });
          pending = undefined;
        }
      })();
      return pending;
    },
  };
})();
