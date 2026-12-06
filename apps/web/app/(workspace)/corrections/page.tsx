import { Suspense } from "react";
import { BrandLoader } from "@/components/brand-loader";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { NativeSelect } from "@/components/ui/native-select";
import { CorrectionCard } from "@/components/workspace/correction-card";
import { OperationsPagination } from "@/components/workspace/operations-pagination";
import { PageHeading } from "@/components/workspace/page-heading";
import { apiFetch } from "@/lib/api";
import type { CashData } from "@/lib/operations";
import type { CorrectionOrder } from "@/lib/ordering";
import { getSessionUser } from "@/lib/session";

export const metadata = { title: "Annulations et remboursements" };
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
  const session = await getSessionUser();
  if (
    session.kind !== "authenticated" ||
    !session.user.roles.some((role) =>
      ["admin", "caissier", "superviseur"].includes(role),
    )
  )
    return (
      <Alert
        variant="error"
        message="Les corrections sont réservées aux administrateurs et caissiers."
      />
    );
  const input = await searchParams;
  const query: Record<string, string> = {};
  for (const key of ["order", "status", "page"])
    if (typeof input[key] === "string" && input[key]) query[key] = input[key];
  const [orders, cash] = await Promise.all([
    apiFetch<{
      data: CorrectionOrder[];
      meta: { current_page: number; last_page: number; total: number };
    }>(`/corrections?${new URLSearchParams(query)}`, { token: session.token }),
    apiFetch<CashData>("/caisse", { token: session.token }),
  ]);
  return (
    <div className="grid gap-6">
      <PageHeading>Annulations et remboursements</PageHeading>
      <p className="max-w-3xl text-sm text-muted-foreground">
        Les lignes validées restent dans l’historique. Seuls les administrateurs
        peuvent les annuler. Les remboursements restent rattachés au paiement
        d’origine. La reprise de stock concerne uniquement les produits
        récupérables.
      </p>
      <form className="flex flex-wrap items-end gap-3" action="/corrections">
        <div className="grid gap-1.5">
          <Label htmlFor="correction-order">N° de commande</Label>
          <Input
            id="correction-order"
            className="w-44"
            type="number"
            name="order"
            min="1"
            defaultValue={query.order}
            placeholder="Toutes"
          />
        </div>
        <div className="grid gap-1.5">
          <Label htmlFor="correction-status">État</Label>
          <NativeSelect
            id="correction-status"
            name="status"
            defaultValue={query.status ?? ""}
          >
            <option value="">Tous les états</option>
            <option value="pending">Ouvertes</option>
            <option value="paid">Réglées</option>
            <option value="cancelled">Annulées</option>
          </NativeSelect>
        </div>
        <Button type="submit">Rechercher</Button>
      </form>
      {!orders.ok || !orders.data ? (
        <Alert
          variant="error"
          message={orders.message ?? "Impossible de charger les commandes."}
        />
      ) : (
        <>
          {!orders.data.data.length && (
            <Alert message="Aucune commande ne correspond à ces filtres." />
          )}
          <div className="grid gap-5 xl:grid-cols-2">
            {orders.data.data.map((order) => (
              <CorrectionCard
                key={order.id}
                order={order}
                canCancel={
                  session.user.roles.includes("admin") &&
                  !session.user.roles.includes("superviseur")
                }
                canRefund={cash.ok && cash.data?.can_manage === true}
                sessionId={cash.ok ? cash.data?.current?.id : undefined}
              />
            ))}
          </div>
          <OperationsPagination
            path="/corrections"
            query={query}
            param="page"
            page={orders.data.meta.current_page}
            last={orders.data.meta.last_page}
            total={orders.data.meta.total}
          />
        </>
      )}
    </div>
  );
}
