"use client";
import {
  ChevronLeft,
  ChevronRight,
  Download,
  FileDown,
  Filter,
  Printer,
} from "lucide-react";
import { useRouter } from "next/navigation";
import { useState, useTransition } from "react";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Card, CardContent } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { NativeSelect } from "@/components/ui/native-select";
import { paymentModeLabels } from "@/lib/operations";
import type { SalesReport } from "@/lib/sales";
import { PageHeading } from "./page-heading";

const views = {
  articles: "Par article",
  types: "Sur place / À emporter",
  families: "Par famille",
  servers: "Par serveur",
  payments: "Règlements",
  cancellations: "Annulations",
};
type View = keyof typeof views;
type Column = { key: string; label: string; format?: "money" | "date" };
const money = (value: unknown) =>
  `${new Intl.NumberFormat("fr-FR", { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(Number(value))} FCFA`;

const columns: Record<View, Column[]> = {
  types: [
    { key: "type_label", label: "Type" },
    { key: "orders_count", label: "Commandes payées" },
    { key: "quantity", label: "Quantité vendue" },
    { key: "gross_revenue", label: "CA brut", format: "money" },
    { key: "discounts", label: "Remises", format: "money" },
    { key: "net_revenue", label: "CA net", format: "money" },
    { key: "average_ticket", label: "Panier moyen net", format: "money" },
  ],
  articles: [
    { key: "family_name", label: "Famille" },
    { key: "article_name", label: "Article" },
    { key: "orders_count", label: "Commandes" },
    { key: "quantity", label: "Quantité vendue" },
    { key: "stock", label: "Stock actuel" },
    { key: "gross_revenue", label: "CA brut", format: "money" },
  ],
  families: [
    { key: "family_name", label: "Famille" },
    { key: "orders_count", label: "Commandes" },
    { key: "quantity", label: "Quantité vendue" },
    { key: "gross_revenue", label: "CA brut", format: "money" },
  ],
  servers: [
    { key: "server_name", label: "Serveur" },
    { key: "orders_count", label: "Commandes" },
    { key: "quantity", label: "Quantité vendue" },
    { key: "gross_revenue", label: "CA brut", format: "money" },
    { key: "discounts", label: "Remises", format: "money" },
    { key: "net_revenue", label: "CA net", format: "money" },
  ],
  payments: [
    { key: "mode_label", label: "Mode de règlement" },
    { key: "count", label: "Opérations" },
    { key: "collected", label: "Encaissé", format: "money" },
    { key: "refunded", label: "Remboursé", format: "money" },
    { key: "net_collected", label: "Encaissement net", format: "money" },
  ],
  cancellations: [
    { key: "updated_at", label: "Dernière mise à jour", format: "date" },
    { key: "order_id", label: "Commande" },
    { key: "server_name", label: "Serveur" },
    { key: "article_name", label: "Article" },
    { key: "scope_label", label: "Portée" },
    { key: "quantity", label: "Quantité" },
    { key: "amount", label: "Montant brut annulé", format: "money" },
    { key: "comment", label: "Commentaire" },
  ],
};

export function SalesClient({
  report,
  query,
  error,
  lockedServerName,
}: {
  report: SalesReport | null;
  query: Record<string, string>;
  error?: string;
  lockedServerName?: string | null;
}) {
  const router = useRouter();
  const [pending, startTransition] = useTransition();
  const [exporting, setExporting] = useState<string | null>(null);
  const [exportError, setExportError] = useState<string | null>(null);
  const view: View = Object.hasOwn(views, query.view ?? "")
    ? (query.view as View)
    : "articles";
  const [period, setPeriod] = useState(
    query.period || (query.start_date ? "custom" : "month"),
  );
  const [start, setStart] = useState(
    query.start_date || report?.filters.start_date || "",
  );
  const [end, setEnd] = useState(
    query.end_date || report?.filters.end_date || "",
  );
  const [orderType, setOrderType] = useState(query.order_type || "");
  const [server, setServer] = useState(query.server_id || "");
  const [cashier, setCashier] = useState(query.cashier_id || "");
  function navigate(next: Record<string, string>) {
    startTransition(() =>
      router.push(`/sales?${new URLSearchParams(next)}`, { scroll: false }),
    );
  }
  function changeView(next: string) {
    navigate({ ...query, view: next, cancellation_page: "1" });
  }
  const rows: Record<string, unknown>[] = !report
    ? []
    : view === "cancellations"
      ? report.cancellations.data.map((row) => ({
          ...row,
          scope_label:
            row.scope === "commande" ? "Commande entière" : "Ligne article",
        }))
      : view === "payments"
        ? report.payments.map((row) => ({
            ...row,
            mode_label: paymentModeLabels[row.mode] ?? row.mode,
          }))
        : view === "types"
          ? report.types.map((row) => ({
              ...row,
              type_label: row.type === "sur_place" ? "Sur place" : "À emporter",
            }))
          : report[view];
  const currentColumns = columns[view];
  function format(value: unknown, kind?: Column["format"]) {
    if (value === null || value === undefined || value === "") return "—";
    if (kind === "money") return money(value);
    if (kind === "date")
      return new Intl.DateTimeFormat("fr-FR", {
        dateStyle: "short",
        timeStyle: "short",
        timeZone: report?.timezone ?? "UTC",
      }).format(new Date(String(value)));
    return String(value);
  }
  async function download(format: "csv" | "pdf") {
    if (!report || exporting) return;
    setExporting(format);
    setExportError(null);
    try {
      const params = new URLSearchParams({
        format,
        view,
        start_date: report.filters.start_date,
        end_date: report.filters.end_date,
      });
      if (report.filters.server_id)
        params.set("server_id", String(report.filters.server_id));
      if (report.filters.cashier_id)
        params.set("cashier_id", String(report.filters.cashier_id));
      if (report.filters.order_type)
        params.set("order_type", report.filters.order_type);
      const response = await fetch(`/sales/export?${params}`);
      if (!response.ok) {
        const error = await response.json().catch(() => null);
        throw new Error(error?.message ?? "Impossible de générer l’export.");
      }
      const blob = await response.blob();
      const url = URL.createObjectURL(blob);
      const anchor = document.createElement("a");
      anchor.href = url;
      anchor.download =
        response.headers
          .get("content-disposition")
          ?.match(/filename="?([^";]+)"?/)?.[1] ??
        `ventes-${report.filters.start_date}-${report.filters.end_date}.${format}`;
      anchor.click();
      URL.revokeObjectURL(url);
    } catch (error) {
      setExportError(
        error instanceof Error
          ? error.message
          : "Impossible de générer l’export.",
      );
    } finally {
      setExporting(null);
    }
  }
  return (
    <div className="grid min-w-0 gap-6" aria-busy={pending}>
      <PageHeading
        actions={
          <div className="flex flex-wrap gap-2 print:hidden">
            <Button
              variant="outline"
              onClick={() => download("csv")}
              title="Toutes les lignes de la vue sélectionnée, avec les filtres affichés."
              disabled={!report || pending || exporting !== null}
            >
              <Download />
              {exporting === "csv" ? "Export en cours…" : "CSV complet"}
            </Button>
            <Button
              variant="outline"
              onClick={() => download("pdf")}
              title="Rapport consolidé des six vues, avec les filtres affichés."
              disabled={!report || pending || exporting !== null}
            >
              <FileDown />
              {exporting === "pdf" ? "Génération…" : "PDF complet"}
            </Button>
            <Button
              variant="outline"
              onClick={() => window.print()}
              disabled={!report || pending}
            >
              <Printer />
              Imprimer la vue
            </Button>
          </div>
        }
      >
        Rapports des ventes
      </PageHeading>
      <Card className="py-0 print:hidden">
        <CardContent className="p-4">
          <form
            className="grid items-end gap-4 sm:grid-cols-2 xl:grid-cols-3"
            onSubmit={(event) => {
              event.preventDefault();
              const next: Record<string, string> = { view, period };
              if (server) next.server_id = server;
              if (cashier) next.cashier_id = cashier;
              if (orderType) next.order_type = orderType;
              if (period === "custom") {
                next.start_date = start;
                next.end_date = end;
              }
              navigate(next);
            }}
          >
            <div className="grid gap-2">
              <Label htmlFor="sales-period">Période</Label>
              <NativeSelect
                id="sales-period"
                value={period}
                onChange={(event) => setPeriod(event.target.value)}
              >
                <option value="today">Aujourd’hui</option>
                <option value="week">7 derniers jours</option>
                <option value="month">Ce mois-ci</option>
                <option value="custom">Personnalisée</option>
              </NativeSelect>
            </div>
            <div className="grid gap-2">
              <Label htmlFor="sales-start">Du</Label>
              <Input
                id="sales-start"
                className="h-10"
                type="date"
                value={start}
                disabled={period !== "custom"}
                required={period === "custom"}
                onChange={(event) => setStart(event.target.value)}
              />
            </div>
            <div className="grid gap-2">
              <Label htmlFor="sales-end">Au</Label>
              <Input
                id="sales-end"
                className="h-10"
                type="date"
                value={end}
                min={start || undefined}
                disabled={period !== "custom"}
                required={period === "custom"}
                onChange={(event) => setEnd(event.target.value)}
              />
            </div>
            <div className="grid gap-2">
              <Label htmlFor="sales-server">Serveur</Label>
              <NativeSelect
                id="sales-server"
                value={server}
                onChange={(event) => setServer(event.target.value)}
                disabled={!!lockedServerName}
              >
                <option value="">Tous les serveurs</option>
                {report?.server_options.map((option) => (
                  <option key={option.id} value={option.id}>
                    {option.name}
                  </option>
                ))}
              </NativeSelect>
            </div>
            <div className="grid gap-2">
              <Label htmlFor="sales-cashier">Caissier</Label>
              {lockedServerName ? (
                <>
                  <Input id="sales-cashier" className="h-10" value={lockedServerName} disabled readOnly />
                  <p className="text-xs text-muted-foreground">Rapport limité à vos opérations.</p>
                </>
              ) : (
                <NativeSelect
                  id="sales-cashier"
                  value={cashier}
                  onChange={(event) => setCashier(event.target.value)}
                >
                  <option value="">Tous les caissiers</option>
                  {(report?.cashier_options ?? []).map((option) => (
                    <option key={option.id} value={option.id}>
                      {option.name}
                    </option>
                  ))}
                </NativeSelect>
              )}
            </div>
            <div className="grid gap-2">
              <Label htmlFor="sales-order-type">Type de commande</Label>
              <NativeSelect
                id="sales-order-type"
                value={orderType}
                onChange={(event) => setOrderType(event.target.value)}
              >
                <option value="">Tous les types</option>
                <option value="sur_place">Sur place</option>
                <option value="a_emporter">À emporter</option>
              </NativeSelect>
            </div>
            <Button className="h-10" type="submit" disabled={pending}>
              <Filter />
              {pending ? "Chargement…" : "Appliquer"}
            </Button>
          </form>
        </CardContent>
      </Card>
      {exportError && <Alert variant="error" message={exportError} />}
      {error ? <Alert variant="error" message={error} /> : null}
      {report ? (
        <>
          <p className="text-sm text-muted-foreground">
            Du {report.filters.start_date} au {report.filters.end_date} ·{" "}
            {report.filters.server_id
              ? (report.server_options.find(
                  (option) => option.id === report.filters.server_id,
                )?.name ?? `Serveur #${report.filters.server_id}`)
              : "Tous les serveurs"}{" "}
            ·{" "}
            {report.filters.order_type
              ? report.filters.order_type === "sur_place"
                ? "Sur place"
                : "À emporter"
              : "Tous les types"}{" "}
            · Fuseau {report.timezone}
          </p>
          <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4 print:grid-cols-2">
            {[
              {
                title: "CA net",
                value: money(report.summary.net_revenue),
                detail: `${money(report.summary.gross_revenue)} brut · ${money(report.summary.discounts)} de remises`,
              },
              {
                title: "Encaissements nets",
                value: money(report.summary.net_collected),
                detail: `${money(report.summary.refunded)} remboursés sur la période`,
              },
              {
                title: "Commandes payées",
                value: report.summary.orders_count,
                detail: `${report.summary.quantity} article(s) vendu(s)`,
              },
              {
                title: "Panier moyen net",
                value: money(report.summary.average_ticket),
                detail:
                  "CA net divisé par le nombre de commandes payées de la période",
              },
              {
                title: "Reste à payer actuel",
                value: money(report.outstanding.amount),
                detail: `${report.outstanding.orders_count} commande(s) ouverte(s) · toutes dates · filtres serveur et type appliqués`,
              },
              {
                title: "Annulations",
                value: money(report.summary.cancelled_amount),
                detail: `${report.summary.cancelled_orders} commande(s) concernée(s) · ${report.summary.cancelled_quantity} article(s)`,
              },
            ].map((stat) => (
              <Card key={stat.title} className="gap-0 py-0">
                <CardContent className="grid gap-2 p-5">
                  <p className="text-sm text-muted-foreground">{stat.title}</p>
                  <strong className="text-xl tabular-nums">{stat.value}</strong>
                  <p className="text-xs leading-relaxed text-muted-foreground">
                    {stat.detail}
                  </p>
                </CardContent>
              </Card>
            ))}
          </div>
          <div className="print:hidden">
            <div className="lg:hidden">
              <NativeSelect
                aria-label="Type de rapport"
                value={view}
                onChange={(event) => changeView(event.target.value)}
                disabled={pending}
              >
                {Object.entries(views).map(([key, label]) => (
                  <option key={key} value={key}>
                    {label}
                  </option>
                ))}
              </NativeSelect>
            </div>
            <div className="hidden flex-wrap gap-2 lg:flex">
              {Object.entries(views).map(([key, label]) => (
                <Button
                  key={key}
                  variant={view === key ? "default" : "outline"}
                  aria-pressed={view === key}
                  disabled={pending}
                  onClick={() => changeView(key)}
                >
                  {label}
                </Button>
              ))}
            </div>
          </div>
          <div className="grid min-w-0 gap-3">
            <h2 className="text-lg font-semibold">{views[view]}</h2>
            <p className="text-xs leading-relaxed text-muted-foreground">
              {view === "payments"
                ? "Règlements et remboursements enregistrés à leur date d’encaissement, y compris les paiements partiels. Le filtre serveur désigne le serveur de la commande, pas le caissier."
                : view === "cancellations"
                  ? "Annulations à leur date enregistrée, avec leur motif. Pour les anciennes opérations sans trace d’annulation, la date et le commentaire proviennent de la commande ou de la ligne. Totaux sur toute la période, liste paginée."
                  : "Commandes payées uniquement, filtrées par date de création. Lignes annulées exclues. CA article/famille avant remises ; remises et CA net calculés par commande dans les vues serveur et type. Stock actuel, non historique."}
            </p>
            <Card className="gap-0 overflow-hidden py-0 print:shadow-none">
              <div className="overflow-x-auto">
                <table className="w-full min-w-[680px] text-left text-sm print:min-w-0 print:text-xs">
                  <thead className="border-b bg-muted/40 text-muted-foreground">
                    <tr>
                      {currentColumns.map((column) => (
                        <th
                          key={column.key}
                          scope="col"
                          className="px-5 py-4 font-medium print:px-2"
                        >
                          {column.label}
                        </th>
                      ))}
                    </tr>
                  </thead>
                  <tbody>
                    {rows.length ? (
                      rows.map((row, index) => (
                        <tr
                          key={String(
                            row.id ??
                              row.article_id ??
                              row.family_id ??
                              row.server_id ??
                              row.mode ??
                              index,
                          )}
                          className="border-b last:border-0"
                        >
                          {currentColumns.map((column) => (
                            <td
                              key={column.key}
                              className="px-5 py-4 align-top tabular-nums print:px-2"
                            >
                              {format(row[column.key], column.format)}
                            </td>
                          ))}
                        </tr>
                      ))
                    ) : (
                      <tr>
                        <td
                          colSpan={currentColumns.length}
                          className="px-5 py-12 text-center text-muted-foreground"
                        >
                          Aucun résultat pour cette période.
                        </td>
                      </tr>
                    )}
                  </tbody>
                </table>
              </div>
              <CardContent className="flex flex-wrap items-center justify-between gap-3 border-t p-5">
                <span className="text-muted-foreground">
                  {view === "cancellations"
                    ? `${report.cancellations.total} ligne(s) annulée(s) · Total brut annulé`
                    : view === "payments"
                      ? "Total encaissé net"
                      : view === "servers" || view === "types"
                        ? "Total CA net"
                        : "Total CA brut"}
                </span>
                <strong className="tabular-nums">
                  {money(
                    view === "cancellations"
                      ? report.summary.cancelled_amount
                      : view === "payments"
                        ? report.summary.net_collected
                        : view === "servers" || view === "types"
                          ? report.summary.net_revenue
                          : report.summary.gross_revenue,
                  )}
                </strong>
              </CardContent>
            </Card>
            {view === "cancellations" && report.cancellations.last_page > 1 ? (
              <nav
                className="flex items-center justify-center gap-4 print:hidden"
                aria-label="Pagination des annulations"
              >
                <Button
                  variant="outline"
                  size="icon"
                  disabled={pending || report.cancellations.current_page <= 1}
                  aria-label="Annulations précédentes"
                  onClick={() =>
                    navigate({
                      ...query,
                      view,
                      cancellation_page: String(
                        report.cancellations.current_page - 1,
                      ),
                    })
                  }
                >
                  <ChevronLeft />
                </Button>
                <span className="text-sm">
                  {report.cancellations.current_page} /{" "}
                  {report.cancellations.last_page}
                </span>
                <Button
                  variant="outline"
                  size="icon"
                  disabled={
                    pending ||
                    report.cancellations.current_page >=
                      report.cancellations.last_page
                  }
                  aria-label="Annulations suivantes"
                  onClick={() =>
                    navigate({
                      ...query,
                      view,
                      cancellation_page: String(
                        report.cancellations.current_page + 1,
                      ),
                    })
                  }
                >
                  <ChevronRight />
                </Button>
              </nav>
            ) : null}
          </div>
        </>
      ) : null}
    </div>
  );
}
