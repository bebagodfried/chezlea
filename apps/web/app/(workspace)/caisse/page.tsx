import { Suspense } from "react";
import { BrandLoader } from "@/components/brand-loader";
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
    <Suspense fallback={<BrandLoader />}>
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
            ? "La caisse est réservée aux administrateurs, caissiers et superviseurs."
            : (cash.message ?? "Impossible de charger la caisse.")
        }
      />
    );
  const payableOrders = (orders.ok ? (orders.data ?? []) : []).filter(
    (order) => order.status !== "paid",
  );
  const selected =
    typeof query.orders === "string"
      ? query.orders
          .split(",")
          .map(Number)
          .filter(
            (id) =>
              Number.isSafeInteger(id) &&
              payableOrders.some((order) => order.id === id),
          )
      : [];
  return (
    <CashClient
      key={JSON.stringify([cash.data.current?.id, selected])}
      cash={cash.data}
      orders={payableOrders}
      ordersError={!orders.ok}
      selected={selected}
    />
  );
}
