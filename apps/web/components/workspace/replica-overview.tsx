import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Card } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { money } from "@/lib/operations";
import type { ReplicaOverview } from "@/lib/replica";
import { OperationsPagination } from "./operations-pagination";
import { PageHeading } from "./page-heading";

export function ReplicaOverviewPanel({
  data,
  section = "dashboard",
  query = "",
}: {
  data: ReplicaOverview;
  section?: "dashboard" | "inventory" | "sales" | "cash";
  query?: string;
}) {
  const path = {
    dashboard: "/dashboard",
    inventory: "/inventory",
    sales: "/sales",
    cash: "/caisse",
  }[section];
  const statuses: Record<string, string> = {
    pending: "Ouverte",
    paid: "Réglée",
    cancelled: "Annulée",
    canceled: "Annulée",
  };
  const completed = data.initialization.complete;
  return (
    <div className="grid gap-6">
      <PageHeading>
        {
          {
            dashboard: "Suivi du restaurant",
            inventory: "Inventaire",
            sales: "Ventes synchronisées",
            cash: "Suivi des caisses",
          }[section]
        }
      </PageHeading>
      <p className="text-sm text-muted-foreground">
        {data.last_received_at
          ? `Dernière réception : ${new Intl.DateTimeFormat("fr-FR", { dateStyle: "medium", timeStyle: "short", timeZone: "UTC" }).format(new Date(data.last_received_at))} (UTC)`
          : "En attente de la première synchronisation du restaurant."}
      </p>
      {!completed && data.source_uuid && (
        <Alert
          message={`Réception initiale : ${data.initialization.received}${data.initialization.total === null ? "" : ` / ${data.initialization.total}`} éléments. Les montants seront affichés une fois la réception terminée.`}
        />
      )}
      <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        {[
          ["Articles", data.summary.articles],
          ["Commandes reçues", data.summary.orders],
          ["Commandes ouvertes", data.summary.open_orders],
          [
            "Ventes réglées cumulées",
            data.summary.paid_sales === null
              ? "—"
              : money(data.summary.paid_sales),
          ],
        ].map(([label, value]) => (
          <Card key={label} className="gap-2 p-5">
            <p className="text-sm text-muted-foreground">{label}</p>
            <p className="text-2xl font-semibold tabular-nums">{value}</p>
          </Card>
        ))}
      </div>
      {section === "inventory" && (
        <>
          <form action={path} className="flex flex-wrap gap-3">
            <Input
              name="q"
              aria-label="Rechercher un article ou une famille"
              placeholder="Article ou famille…"
              defaultValue={query}
              className="max-w-sm"
            />
            <Button type="submit">Rechercher</Button>
          </form>
          <Card className="overflow-x-auto p-0">
            <table className="w-full text-left text-sm">
              <thead className="bg-muted/50">
                <tr>
                  {["Article", "Famille", "Prix", "Stock", "État"].map(
                    (title) => (
                      <th key={title} className="p-3">
                        {title}
                      </th>
                    ),
                  )}
                </tr>
              </thead>
              <tbody>
                {data.inventory.data.map((article) => (
                  <tr key={article.uuid} className="border-t">
                    <td className="p-3 font-medium">{article.name}</td>
                    <td className="p-3">{article.family}</td>
                    <td className="p-3 whitespace-nowrap">
                      {completed ? money(article.price) : "—"}
                    </td>
                    <td className="p-3">
                      {article.stock === null
                        ? "Non suivi"
                        : `${article.stock} ${article.unit}`}
                    </td>
                    <td className="p-3">
                      {article.active ? "Actif" : "Inactif"}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
            {!data.inventory.data.length && (
              <p className="p-5 text-muted-foreground">
                Aucun article reçu ne correspond à la recherche.
              </p>
            )}
          </Card>
          <OperationsPagination
            path={path}
            query={query ? { q: query } : {}}
            param="page"
            page={data.inventory.page}
            last={data.inventory.last_page}
            total={data.inventory.total}
          />
        </>
      )}
      {(section === "dashboard" || section === "sales") && (
        <Card className="gap-0 overflow-x-auto p-0">
          <h2 className="p-5 font-semibold">Dernières commandes reçues</h2>
          <table className="w-full text-left text-sm">
            <thead className="bg-muted/50">
              <tr>
                {["Commande", "Serveur", "Table", "État", "Total initial"].map(
                  (title) => (
                    <th key={title} className="p-3">
                      {title}
                    </th>
                  ),
                )}
              </tr>
            </thead>
            <tbody>
              {data.orders.map((order) => (
                <tr key={order.uuid} className="border-t">
                  <td className="p-3">#{order.number}</td>
                  <td className="p-3">{order.server}</td>
                  <td className="p-3">{order.table}</td>
                  <td className="p-3">
                    {statuses[order.status] ?? order.status}
                  </td>
                  <td className="p-3 whitespace-nowrap">
                    {completed ? money(order.total) : "—"}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
          {!data.orders.length && (
            <p className="p-5 text-muted-foreground">Aucune commande reçue.</p>
          )}
        </Card>
      )}
      {section === "cash" && (
        <Card className="overflow-x-auto p-0">
          <table className="w-full text-left text-sm">
            <thead className="bg-muted/50">
              <tr>
                {[
                  "Session",
                  "Caissier",
                  "Date",
                  "Fond initial",
                  "Attendu à clôture",
                  "Compté",
                  "Écart",
                  "Motif",
                  "État",
                ].map((title) => (
                  <th key={title} className="p-3">
                    {title}
                  </th>
                ))}
              </tr>
            </thead>
            <tbody>
              {data.sessions.map((session) => (
                <tr key={session.uuid} className="border-t">
                  <td className="p-3">#{session.number}</td>
                  <td className="p-3">{session.cashier}</td>
                  <td className="p-3 whitespace-nowrap">{session.date}</td>
                  {[
                    session.fund,
                    session.expected,
                    session.counted,
                    session.variance,
                  ].map((value, index) => (
                    <td
                      key={["fund", "expected", "counted", "variance"][index]}
                      className="p-3 whitespace-nowrap"
                    >
                      {!completed || value === null ? "—" : money(value)}
                    </td>
                  ))}
                  <td className="min-w-40 p-3 whitespace-pre-wrap">
                    {session.reason ?? "—"}
                  </td>
                  <td className="p-3">
                    {session.closed_at ? "Clôturée" : "Ouverte"}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
          {!data.sessions.length && (
            <p className="p-5 text-muted-foreground">Aucune session reçue.</p>
          )}
        </Card>
      )}
    </div>
  );
}
