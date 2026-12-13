import Link from "next/link";
import { Suspense } from "react";
import { BrandLoader } from "@/components/brand-loader";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Card } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { NativeSelect } from "@/components/ui/native-select";
import { OperationsPagination } from "@/components/workspace/operations-pagination";
import { PageHeading } from "@/components/workspace/page-heading";
import { ReplicaOverviewPanel } from "@/components/workspace/replica-overview";
import { StockAdjustment } from "@/components/workspace/stock-adjustment";
import { StockAlertIndicator } from "@/components/workspace/stock-alert-indicator";
import { apiFetch } from "@/lib/api";
import type { Inventory } from "@/lib/operations";
import { getReplicaOverview } from "@/lib/replica";
import { getAccessToken } from "@/lib/session";
import { stockAlertLevel } from "@/lib/stock-alerts";
export const metadata = { title: "Inventaire" };
type Props = {
  searchParams: Promise<Record<string, string | string[] | undefined>>;
};
export default function Page(props: Props) {
  return (
    <Suspense fallback={<BrandLoader />}>
      <Content {...props} />
    </Suspense>
  );
}
async function Content({ searchParams }: Props) {
  const params = await searchParams;
  const replicaQuery = new URLSearchParams();
  for (const key of ["q", "page"])
    if (typeof params[key] === "string") replicaQuery.set(key, params[key]);
  const remote = await getReplicaOverview(
    await getAccessToken(),
    replicaQuery.toString(),
  );
  if (remote.ok && remote.data?.mode === "replica")
    return (
      <ReplicaOverviewPanel
        data={remote.data}
        section="inventory"
        query={typeof params.q === "string" ? params.q : ""}
      />
    );
  const query: Record<string, string> = {};
  for (const key of ["q", "stock", "page", "movement_page"])
    if (typeof params[key] === "string") query[key] = params[key];
  const result = await apiFetch<Inventory>(
    `/inventory?${new URLSearchParams(query)}`,
    { token: await getAccessToken() },
  );
  const data = result.data;
  const labels: Record<string, string> = {
    tracked: "Articles suivis",
    untracked: "Stock non suivi",
    low: "Seuil d’alerte atteint",
    out: "En rupture",
  };
  const natures: Record<string, string> = {
    initial: "Initialisation",
    entree: "Entrée",
    sortie: "Sortie",
    inventaire: "Inventaire",
    vente: "Commande",
  };
  return (
    <div className="grid gap-6">
      <PageHeading>Inventaire</PageHeading>
      {!result.ok || !data ? (
        <Alert
          variant="error"
          message={
            result.status === 403
              ? "L’inventaire est réservé aux administrateurs et superviseurs."
              : (result.message ?? "Impossible de charger l’inventaire.")
          }
        />
      ) : (
        <>
          <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            {Object.entries(data.summary).map(([key, value]) => (
              <Card className="gap-2 p-5" key={key}>
                <p className="text-sm text-muted-foreground">{labels[key]}</p>
                <strong className="text-3xl">{value}</strong>
                {(key === "low" || key === "out") && value > 0 && (
                  <StockAlertIndicator level={key} />
                )}
              </Card>
            ))}
          </div>
          <form className="flex flex-wrap items-end gap-3" action="/inventory">
            <label htmlFor="q" className="grid flex-1 gap-2 text-sm">
              Rechercher un article
              <Input
                id="q"
                name="q"
                defaultValue={query.q}
                placeholder="Désignation…"
              />
            </label>
            <label htmlFor="stock" className="grid gap-2 text-sm">
              État du stock
              <NativeSelect
                id="stock"
                name="stock"
                defaultValue={query.stock ?? "all"}
              >
                <option value="all">Tous les articles</option>
                <option value="tracked">Stock suivi</option>
                <option value="untracked">Stock non suivi</option>
                <option value="low">Seuil d’alerte atteint</option>
                <option value="out">En rupture</option>
              </NativeSelect>
            </label>
            <Button type="submit">Filtrer</Button>
          </form>
          <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
            {data.articles.data.map((a) => (
              <Card key={a.id} className="gap-4 p-5">
                <div>
                  <h2 className="font-semibold">{a.name}</h2>
                  <p className="text-sm text-muted-foreground">
                    {a.family ?? "Sans famille"}
                    {!a.active && " · Désactivé"}
                  </p>
                </div>
                <p className="text-xs text-muted-foreground">
                  Seuil : {a.stock_threshold} {a.unit} ·{" "}
                  {data.can_manage && (
                    <Link className="underline" href={`/articles/${a.id}`}>
                      Modifier
                    </Link>
                  )}
                </p>
                <div className="flex items-center justify-between gap-3">
                  <span
                    className={
                      a.stock === 0
                        ? "font-semibold text-destructive"
                        : a.stock !== null && a.stock <= a.stock_threshold
                          ? "font-semibold text-amber-700"
                          : "font-medium"
                    }
                  >
                    {a.stock === null ? "Non suivi" : `${a.stock} ${a.unit}`}
                  </span>
                  {data.can_manage && <StockAdjustment article={a} />}
                </div>
                <StockAlertIndicator
                  level={stockAlertLevel(a.stock, a.stock_threshold)}
                />
              </Card>
            ))}
          </div>
          {data.articles.total === 0 && (
            <Alert message="Aucun article ne correspond aux filtres." />
          )}
          <OperationsPagination
            path="/inventory"
            query={query}
            param="page"
            page={data.articles.page}
            last={data.articles.last_page}
            total={data.articles.total}
          />
          <section className="grid min-w-0 gap-4">
            <h2 className="text-xl font-semibold">Journal des mouvements</h2>
            <p className="text-sm text-muted-foreground">
              Les stocks suivis sont déduits à la validation des commandes. Le
              filtre de recherche s’applique aussi au journal.
            </p>
            <div className="overflow-x-auto rounded-xl border bg-card">
              <table className="w-full min-w-[760px] text-left text-sm">
                <thead className="bg-muted">
                  <tr>
                    {[
                      "Date",
                      "Article",
                      "Mouvement",
                      "Stock avant → après",
                      "Auteur",
                      "Motif",
                    ].map((h) => (
                      <th className="p-3" key={h}>
                        {h}
                      </th>
                    ))}
                  </tr>
                </thead>
                <tbody>
                  {data.movements.data.map((m) => (
                    <tr className="border-t" key={m.id}>
                      <td className="p-3 whitespace-nowrap">
                        {m.survenu_le?.replace("T", " ").slice(0, 19)}
                      </td>
                      <td className="p-3 font-medium">{m.article}</td>
                      <td className="p-3">{natures[m.nature] ?? m.nature}</td>
                      <td className="p-3 tabular-nums">
                        {m.stock_avant === null
                          ? "Non suivi"
                          : Number(m.stock_avant)}{" "}
                        → {m.stock_apres === null ? "—" : Number(m.stock_apres)}
                      </td>
                      <td className="p-3">{m.user ?? "—"}</td>
                      <td className="max-w-sm p-3 break-words">{m.motif}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
              {!data.movements.total && (
                <p className="p-5 text-muted-foreground">
                  Aucun mouvement enregistré.
                </p>
              )}
            </div>
            <OperationsPagination
              path="/inventory"
              query={query}
              param="movement_page"
              page={data.movements.page}
              last={data.movements.last_page}
              total={data.movements.total}
            />
          </section>
        </>
      )}
    </div>
  );
}
