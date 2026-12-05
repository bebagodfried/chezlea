import { Suspense } from "react";
import { Alert } from "@/components/ui/alert";
import { CashClient } from "@/components/workspace/cash-client";
import { apiFetch } from "@/lib/api";
import type { CashData } from "@/lib/operations";
import type { Order } from "@/lib/ordering";
import { getAccessToken } from "@/lib/session";
export const metadata = { title: "Caisse" };
type Props = {
  searchParams: Promise<Record<string, string | string[] | undefined>>;
};
export default function Page(props: Props) {
  return (
    <Suspense fallback={<p>Chargement de la caisse…</p>}>
      <Content {...props} />
    </Suspense>
  );
}
async function Content({ searchParams }: Props) {
  const token = await getAccessToken();
  const [cash, orders, query] = await Promise.all([
    apiFetch<CashData>("/caisse", { token }),
    apiFetch<Order[]>("/orders", { token }),
    searchParams,
  ]);
  if (!cash.ok || !cash.data)
    return (
      <Alert
        variant="error"
        message={
          cash.status === 403
            ? "La caisse est réservée aux administrateurs et aux caissiers."
            : (cash.message ?? "Impossible de charger la caisse.")
        }
      />
    );
  const selected =
    typeof query.orders === "string"
      ? query.orders.split(",").map(Number).filter(Number.isSafeInteger)
      : [];
  return (
    <CashClient
      key={JSON.stringify([cash.data.current?.id, selected])}
      cash={cash.data}
      orders={orders.ok ? (orders.data ?? []) : []}
      ordersError={!orders.ok}
      selected={selected}
    />
  );
}
