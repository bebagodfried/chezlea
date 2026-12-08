import type { Order } from "./ordering";

export function selectTableTicketOrders(
  orders: Order[],
  userId: number,
  selection: { table?: string | null; order?: string | null },
) {
  const { table, order } = selection;
  if (
    Boolean(table) === Boolean(order) ||
    !/^[1-9]\d*$/.test(table || order || "")
  )
    return [];
  return orders.filter(
    (entry) =>
      entry.server_id === userId &&
      !["cancelled", "canceled"].includes(entry.status) &&
      (table ? String(entry.table_id) === table : String(entry.id) === order),
  );
}

function escapeHtml(value: unknown) {
  return String(value ?? "").replace(/[&<>"']/g, (character) => {
    return (
      {
        "&": "&amp;",
        "<": "&lt;",
        ">": "&gt;",
        '"': "&quot;",
        "'": "&#39;",
      }[character] ?? character
    );
  });
}

export function renderTableTicket(
  orders: Order[],
  nonce: string,
  networkPrinting = false,
) {
  const label = orders[0]?.table ?? "À emporter";
  const total = orders.reduce(
    (sum, order) => sum + Number(order.solde ?? order.total),
    0,
  );
  return `<!doctype html><html lang="fr"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Ticket de table — ${escapeHtml(label)}</title>
<style nonce="${escapeHtml(nonce)}">
*{box-sizing:border-box}body{margin:0;font:13px monospace;color:#111;background:#f4f4f5}
main{width:80mm;max-width:100%;margin:24px auto;padding:5mm;background:white}
h1,h2{text-align:center}h1{font-size:18px}h2{font-size:15px}p{overflow-wrap:anywhere}
section{border-top:1px dashed #888;padding:8px 0}.item{break-inside:avoid;overflow-wrap:anywhere;padding:6px 0}
.amount{text-align:right}.total{border-top:1px solid;padding-top:12px;font-weight:bold}
footer{text-align:center;font-size:11px;border-top:1px dashed;margin-top:6mm;padding-top:2mm}
nav{text-align:center;padding:20px}button{padding:10px 18px;cursor:pointer}
@page{size:80mm auto;margin:0}@media print{body{background:white}nav{display:none}main{margin:0}}
</style></head><body data-print-transport="${networkPrinting ? "network" : "browser"}">
<nav><button type="button" id="print-ticket">Imprimer le ticket de table</button><p id="print-error" role="alert" hidden></p></nav>
<main data-ticket-type="ticket_table"><h1>CHEZ LÉA</h1><h2>TICKET DE TABLE</h2><p>${escapeHtml(label)}</p>
${orders
  .map(
    (
      order,
    ) => `<section><p>Commande #${escapeHtml(order.id)}<br>Serveur : ${escapeHtml(order.server?.name ?? order.server?.username ?? "Non renseigné")} · #${escapeHtml(order.server_id)}</p>
<p>${escapeHtml(order.created_at?.replace("T", " ").slice(0, 19))}</p>
${order.items
  .filter((item) => !["cancelled", "canceled"].includes(item.status))
  .map(
    (
      item,
    ) => `<div class="item"><strong>${escapeHtml(item.quantity)} × ${escapeHtml(item.name ?? `Article #${item.article_id}`)}</strong>
<div class="amount">${escapeHtml(item.price)} × ${escapeHtml(item.quantity)} = ${escapeHtml(item.price * item.quantity)} XOF</div></div>`,
  )
  .join("")}</section>`,
  )
  .join("")}
<p class="total">Reste à payer : ${escapeHtml(total)} XOF</p>
<footer>Ticket de table · ne vaut pas reçu de paiement</footer></main>
<script nonce="${escapeHtml(nonce)}" src="/network-printing.js"></script>
<script nonce="${escapeHtml(nonce)}">
async function requestPrint() {
  const notice = document.getElementById('print-error');
  notice.hidden = true;
  if (document.body?.dataset?.printTransport === 'network') {
    if (!window.ChezLeaNetworkPrinting?.request) {
      notice.textContent = 'Service d’impression indisponible. Rechargez le document ; aucun autre envoi n’a été lancé.';
      notice.hidden = false;
      return;
    }
    return window.ChezLeaNetworkPrinting.request(${JSON.stringify({ type: "table", order_ids: orders.map((order) => order.id) })});
  }
  if (!window.chezleaDesktop?.printTicket) { window.print(); return; }
  try {
    const result = await window.chezleaDesktop.printTicket();
    if (!result.ok) { notice.textContent = result.message; notice.hidden = false; }
  } catch {
    notice.textContent = 'Impossible de confirmer l’impression. Vérifiez l’imprimante avant de réessayer.';
    notice.hidden = false;
  }
}
document.getElementById('print-ticket').addEventListener('click', requestPrint);
window.addEventListener('load', requestPrint, { once: true });
</script></body></html>`;
}
