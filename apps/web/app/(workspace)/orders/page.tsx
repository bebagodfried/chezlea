import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";

import { EmptyView } from "@/components/orders/empty-view";
import { listOrders } from "@/lib/ordering";

export const metadata: Metadata = {
  title: "Gestion des commandes",
};

type Search = {
  table?: string;
  order?: string;
  success?: string;
};

export default function OrdersPage({
  searchParams,
}: {
  searchParams: Promise<Search>;
}) {
  return (
    <Suspense fallback={<OrdersSkeleton />}>
      <OrdersContent searchParams={searchParams} />
    </Suspense>
  );
}

async function OrdersContent({
  searchParams,
}: {
  searchParams: Promise<Search>;
}) {
  const params = await searchParams;
  const selectedTable = params.table ? Number(params.table) : undefined;
  const selectedOrder = params.order ? Number(params.order) : undefined;

  const orders = await listOrders({
    table: Number.isFinite(selectedTable) ? selectedTable : undefined,
    order: Number.isFinite(selectedOrder) ? selectedOrder : undefined,
  });

  const total = orders.reduce((sum, order) => sum + order.total, 0);
  const isDetail = Boolean(selectedTable || selectedOrder);

  return (
    <div className="mx-auto max-w-7xl">
      <div className="mb-4 flex items-center gap-3">
        <h2 className="text-4xl font-bold text-[#1f2937]">
          {isDetail ? "Details des commandes" : "Gestion des commandes"}
        </h2>
      </div>
      <div className="mb-6 h-px w-full bg-black/10" />

      {params.success ? (
        <div className="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
          Commande enregistrée
        </div>
      ) : null}

      <div className="grid gap-4 md:grid-cols-3">
        {orders.length > 0 ? (
          orders.map((order) => (
            <div
              key={order.id}
              className="rounded-[2rem] bg-white p-4 shadow-[1px_1px_2px_rgba(0,0,0,0.25)]"
            >
              <div className="flex items-start justify-between gap-3">
                <div>
                  <h3 className="text-base font-bold text-gray-800">
                    {order.table ??
                      (order.table_id
                        ? `Table ${order.table_id}`
                        : "À emporter")}
                  </h3>
                  <p className="mt-1 text-sm text-gray-500">
                    {order.created_at
                      ? new Date(order.created_at).toLocaleString("fr-FR")
                      : ""}
                  </p>
                </div>
                <span className="text-xs font-medium uppercase tracking-wide text-[#ff9800]">
                  {order.status === "pending"
                    ? "En attente"
                    : order.status === "preparing"
                      ? "En préparation"
                      : order.status === "served"
                        ? "Servie"
                        : "Payée"}
                </span>
              </div>

              <p className="mt-3 text-sm text-gray-600">
                {order.items.length} article(s)
                {order.commentaire ? ` · ${order.commentaire}` : ""}
              </p>

              <div className="mt-4 flex items-center justify-between">
                <span className="font-bold text-[#665e18]">
                  {order.total}
                  <strong> Fr CFA</strong>
                </span>
                <Link
                  href={`/orders?order=${order.id}`}
                  className="text-sm text-gray-700 underline-offset-4 hover:underline"
                >
                  details
                </Link>
              </div>
            </div>
          ))
        ) : (
          <div className="col-span-full">
            <EmptyView content="article" route={null} />
          </div>
        )}
      </div>

      {isDetail ? (
        <div className="mt-6 rounded-[2rem] bg-white p-6 shadow-[1px_1px_2px_rgba(0,0,0,0.25)]">
          <div className="flex items-center justify-between">
            <h3 className="text-base font-bold text-gray-800">Détails</h3>
            <span className="text-lg font-bold">
              Total {total}
              <strong>xof</strong>
            </span>
          </div>
          <div className="mt-4 space-y-3">
            {orders.flatMap((order) =>
              order.items.map((item) => (
                <div
                  key={`${order.id}-${item.id}`}
                  className="flex items-center justify-between border-b border-black/5 pb-2 text-sm"
                >
                  <div>
                    <p className="font-medium text-gray-800">
                      {item.name ?? `Article #${item.article_id}`}
                    </p>
                    <p className="text-gray-500">
                      {item.quantity} × {item.price} Fr CFA
                    </p>
                  </div>
                  <span className="font-semibold text-[#665e18]">
                    {item.quantity * item.price} Fr CFA
                  </span>
                </div>
              )),
            )}
          </div>
        </div>
      ) : null}

      <Link
        href={isDetail ? "/orders" : "/tables"}
        className="fixed bottom-10 right-10 grid size-16 place-items-center rounded-full bg-[#28a745] text-white shadow-lg transition-transform hover:scale-105"
        aria-label={isDetail ? "Retour aux commandes" : "Nouvelle commande"}
        title={isDetail ? "Retour aux commandes" : "Nouvelle commande"}
      >
        {isDetail ? (
          <svg
            viewBox="0 0 24 24"
            className="size-7 fill-none stroke-current stroke-2"
            aria-hidden="true"
          >
            <path d="M3 10.5 12 3l9 7.5" />
            <path d="M5 9.5V21h14V9.5" />
          </svg>
        ) : (
          <svg
            viewBox="0 0 24 24"
            className="size-7 fill-none stroke-current stroke-2"
            aria-hidden="true"
          >
            <path d="M12 5v14M5 12h14" />
          </svg>
        )}
      </Link>
    </div>
  );
}

function OrdersSkeleton() {
  return <div className="h-[50vh] animate-pulse rounded-3xl bg-white/70" />;
}
