import { Card } from "@/components/ui/card";
import { StockAlertIndicator } from "@/components/workspace/stock-alert-indicator";
import { money, paymentModeLabels } from "@/lib/operations";
import type { Article } from "@/lib/ordering";
import type { SalesReport } from "@/lib/sales";

function Bars({
  rows,
  empty,
}: {
  rows: { label: string; value: number; color: string }[];
  empty: string;
}) {
  const max = Math.max(1, ...rows.map((row) => row.value));
  if (!rows.length)
    return <p className="py-8 text-sm text-muted-foreground">{empty}</p>;
  return (
    <div className="grid gap-4">
      {rows.map((row) => (
        <div key={row.label} className="grid gap-1.5">
          <div className="flex justify-between gap-3 text-xs">
            <span className="min-w-0 truncate" title={row.label}>
              {row.label}
            </span>
            <strong className="tabular-nums">
              {row.value.toLocaleString("fr-FR")}
            </strong>
          </div>
          <div
            className="h-2 overflow-hidden rounded-full bg-muted"
            aria-hidden="true"
          >
            <div
              className={`h-full rounded-full ${row.color}`}
              style={{ width: `${(row.value / max) * 100}%` }}
            />
          </div>
        </div>
      ))}
    </div>
  );
}
export function DashboardCharts({
  report,
  articles,
}: {
  report: SalesReport | null;
  articles: Article[] | null;
}) {
  const top = [...(report?.articles ?? [])]
    .sort(
      (a, b) =>
        b.quantity - a.quantity || a.article_name.localeCompare(b.article_name),
    )
    .slice(0, 5);
  const payments = (report?.payments ?? []).filter(
    (p) => Number(p.collected) > 0,
  );
  const total = payments.reduce((sum, p) => sum + Number(p.collected), 0);
  const colors = ["var(--primary)", "#10b981", "#f59e0b", "#8b5cf6"];
  let offset = 0;
  const stocks = articles
    ? [
        {
          label: "Au-dessus du seuil",
          value: articles.filter(
            (a) => a.stock !== null && a.stock > a.stock_threshold,
          ).length,
          color: "bg-emerald-500",
        },
        {
          label: "Seuil d’alerte atteint",
          value: articles.filter(
            (a) =>
              a.stock !== null && a.stock > 0 && a.stock <= a.stock_threshold,
          ).length,
          color: "bg-amber-500",
        },
        {
          label: "En rupture",
          value: articles.filter((a) => a.stock !== null && a.stock <= 0)
            .length,
          color: "bg-rose-500",
        },
        {
          label: "Stock non suivi",
          value: articles.filter((a) => a.stock === null).length,
          color: "bg-slate-400",
        },
      ]
    : [];
  return (
    <div className="grid gap-4 md:grid-cols-3">
      <Card className="min-w-0 gap-5 p-5">
        <div>
          <h2 className="font-semibold">Articles les plus vendus</h2>
          <p className="mt-1 text-xs text-muted-foreground">
            Ce mois · quantités des commandes payées
          </p>
        </div>
        {report ? (
          <Bars
            rows={top.map((a) => ({
              label: a.article_name,
              value: a.quantity,
              color: "bg-primary",
            }))}
            empty="Aucun article vendu sur cette période."
          />
        ) : (
          <p className="text-sm text-muted-foreground">Rapport indisponible.</p>
        )}
      </Card>
      <Card className="min-w-0 gap-4 p-5">
        <div>
          <h2 className="font-semibold">Modes de paiement</h2>
          <p className="mt-1 text-xs text-muted-foreground">
            Ce mois · encaissements avant remboursements
          </p>
        </div>
        {report ? (
          <>
            <div className="flex justify-center">
              <svg
                viewBox="0 0 120 120"
                className="size-40"
                role="img"
                aria-label={`Encaissements du mois : ${money(total)}`}
              >
                <circle
                  cx="60"
                  cy="60"
                  r="46"
                  fill="none"
                  stroke="var(--muted)"
                  strokeWidth="12"
                />
                {payments.map((p, index) => {
                  const portion = (Number(p.collected) / total) * 100;
                  const start = offset;
                  offset += portion;
                  return (
                    <circle
                      key={p.mode}
                      cx="60"
                      cy="60"
                      r="46"
                      fill="none"
                      stroke={colors[index % colors.length]}
                      strokeWidth="12"
                      pathLength="100"
                      strokeDasharray={`${portion} ${100 - portion}`}
                      strokeDashoffset={-start}
                      transform="rotate(-90 60 60)"
                    />
                  );
                })}
                <text
                  x="60"
                  y="59"
                  textAnchor="middle"
                  className="fill-foreground text-[14px] font-semibold"
                >
                  {total.toLocaleString("fr-FR", {
                    notation: "compact",
                    maximumFractionDigits: 1,
                  })}
                </text>
                <text
                  x="60"
                  y="74"
                  textAnchor="middle"
                  className="fill-muted-foreground text-[9px]"
                >
                  FCFA encaissés
                </text>
              </svg>
            </div>
            <ul className="grid gap-2 text-xs">
              {payments.map((p, index) => (
                <li
                  key={p.mode}
                  className="flex items-center justify-between gap-3"
                >
                  <span className="inline-flex items-center gap-2">
                    <span
                      className="size-2 rounded-full"
                      style={{ backgroundColor: colors[index % colors.length] }}
                      aria-hidden="true"
                    />
                    {paymentModeLabels[p.mode] ?? p.mode}
                  </span>
                  <strong className="tabular-nums">{money(p.collected)}</strong>
                </li>
              ))}
            </ul>
            {!payments.length && (
              <p className="text-xs text-muted-foreground">
                Aucun encaissement sur cette période.
              </p>
            )}
          </>
        ) : (
          <p className="text-sm text-muted-foreground">Rapport indisponible.</p>
        )}
      </Card>
      <Card className="min-w-0 gap-5 p-5">
        <div>
          <h2 className="font-semibold">État des stocks</h2>
          {articles?.some(
            (a) => a.stock !== null && a.stock <= a.stock_threshold,
          ) && (
            <StockAlertIndicator
              level={
                articles.some((a) => a.stock !== null && a.stock <= 0)
                  ? "out"
                  : "low"
              }
            />
          )}
          <p className="mt-1 text-xs text-muted-foreground">
            Situation actuelle · nombre d’articles
          </p>
        </div>
        {articles ? (
          <Bars rows={stocks} empty="Aucun article au catalogue." />
        ) : (
          <p className="text-sm text-muted-foreground">
            Catalogue indisponible.
          </p>
        )}
      </Card>
    </div>
  );
}
