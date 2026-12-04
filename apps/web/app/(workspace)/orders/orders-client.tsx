"use client";

import Link from "next/link";
import { useEffect, useMemo, useState } from "react";
import { useSearchParams } from "next/navigation";

import { fetchOrdersAction, submitOrderAction } from "@/app/actions/orders";
import { EmptyView } from "@/components/orders/empty-view";
import {
  readOrdersCache,
  readQueue,
  removeQueuedOrder,
  writeOrdersCache,
  type QueuedOrder,
} from "@/lib/client-order-store";
import type { Order } from "@/lib/ordering";

type Props = { initialOrders: Order[] };

export function OrdersClient({ initialOrders }: Props) {
  const searchParams = useSearchParams();
  const [orders, setOrders] = useState<Order[]>(() => initialOrders);
  const [queue, setQueue] = useState<QueuedOrder[]>(() => readQueue());
  const [syncing, setSyncing] = useState(false);
  const [offline, setOffline] = useState(false);

  const selectedOrder = searchParams.get("order");
  const selectedTable = searchParams.get("table");
  const success = searchParams.get("success");
  const queuedNotice = searchParams.get("queued");

  useEffect(() => {
    if (initialOrders.length > 0) {
      writeOrdersCache(initialOrders);
      setOrders(initialOrders);
    } else {
      const cached = readOrdersCache();
      if (cached.length > 0) setOrders(cached);
    }
  }, [initialOrders]);

  async function sync() {
    setSyncing(true);
    try {
      const q = readQueue();
      const remaining: QueuedOrder[] = [];
      for (const item of q) {
        const res = await submitOrderAction({
          type: item.type,
          table_id: item.tableId,
          commentaire: item.commentaire,
          items: item.items.map((i) => ({ article_id: i.article_id, quantity: i.quantity, name: i.name, price: i.price })),
        });
        if (res.ok && !res.queued) {
          removeQueuedOrder(item.localId);
        } else if (res.ok && res.queued) {
          remaining.push(item);
          // backend still unreachable; stop trying further
          remaining.push(...q.slice(q.indexOf(item) + 1).filter((x) => !remaining.includes(x)));
          break;
        } else {
          // validation error: keep it so user can see? drop to avoid blocking
          removeQueuedOrder(item.localId);
        }
      }
      const freshQueue = readQueue();
      setQueue(freshQueue);

      const res = await fetchOrdersAction();
      if (res.ok) {
        setOrders(res.orders as Order[]);
        writeOrdersCache(res.orders as Order[]);
        setOffline(false);
      } else {
        setOffline(true);
      }
    } finally {
      setSyncing(false);
    }
  }

  useEffect(() => {
    void sync();
    const onOnline = () => void sync();
    window.addEventListener("online", onOnline);
    return () => window.removeEventListener("online", onOnline);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);

  const filtered = useMemo(() => {
    let list = orders.filter((o) => o.status !== "paid");
    if (selectedTable) list = list.filter((o) => String(o.table_id ?? "") === selectedTable);
    else if (selectedOrder) list = list.filter((o) => String(o.id) === selectedOrder);
    return list;
  }, [orders, selectedOrder, selectedTable]);

  const isDetail = Boolean(selectedOrder || selectedTable);
  const total = filtered.reduce((sum, o) => sum + o.total, 0);

  return (
    <div className="mx-auto max-w-7xl">
      <div className="mb-4 flex items-center justify-between gap-3">
        <h2 className="text-4xl font-bold text-[#1f2937]">
          {isDetail ? "Details des commandes" : "Gestion des commandes"}
        </h2>
        <button
          type="button"
          onClick={() => void sync()}
          className="rounded-full border border-gray-200 bg-white px-4 py-2 text-sm shadow-[1px_1px_2px_rgba(0,0,0,0.25)]"
        >
          {syncing ? "Synchronisation..." : "Synchroniser"}
        </button>
      </div>
      <div className="mb-6 h-px w-full bg-black/10" />

      {success ? (
        <div className="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
          Commande enregistrée
        </div>
      ) : null}
      {queuedNotice || queue.length > 0 ? (
        <div className="mb-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
          {queue.length > 0
            ? `${queue.length} commande(s) en attente d'envoi (API indisponible). Elles seront synchronisées automatiquement.`
            : "Commande enregistrée localement en attente de synchronisation."}
        </div>
      ) : null}
      {offline ? (
        <div className="mb-4 rounded-lg border border-gray-200 bg-white px-4 py-3 text-sm text-gray-700">
          Mode hors connexion : affichage des dernières commandes connues.
        </div>
      ) : null}

      {queue.length > 0 && !isDetail ? (
        <div className="mb-6 grid gap-4 md:grid-cols-3">
          {queue.map((order) => (
            <div key={order.localId} className="rounded-[2rem] border border-amber-200 bg-amber-50 p-4 shadow-[1px_1px_2px_rgba(0,0,0,0.1)]">
              <div className="flex items-start justify-between gap-3">
                <div>
                  <h3 className="text-base font-bold text-gray-800">{order.tableLabel ?? (order.tableId ? `Table ${order.tableId}` : "À emporter")}</h3>
                  <p className="mt-1 text-sm text-gray-500">{new Date(order.createdAt).toLocaleString("fr-FR")}</p>
                </div>
                <span className="text-xs font-medium uppercase tracking-wide text-amber-700">En attente d'envoi</span>
              </div>
              <p className="mt-3 text-sm text-gray-600">
                {order.items.length} article(s){order.commentaire ? ` · ${order.commentaire}` : ""}
              </p>
              <div className="mt-4 font-bold text-[#665e18]">{order.total}<strong> Fr CFA</strong></div>
            </div>
          ))}
        </div>
      ) : null}

      <div className="grid gap-4 md:grid-cols-3">
        {filtered.length > 0 ? (
          filtered.map((order) => (
            <div key={order.id} className="rounded-[2rem] bg-white p-4 shadow-[1px_1px_2px_rgba(0,0,0,0.25)]">
              <div className="flex items-start justify-between gap-3">
                <div>
                  <h3 className="text-base font-bold text-gray-800">
                    {order.table ?? (order.table_id ? `Table ${order.table_id}` : "À emporter")}
                  </h3>
                  <p className="mt-1 text-sm text-gray-500">
                    {order.created_at ? new Date(order.created_at).toLocaleString("fr-FR") : ""}
                  </p>
                </div>
                <span className="text-xs font-medium uppercase tracking-wide text-[#ff9800]">
                  {order.status === "pending" ? "En attente" : order.status === "preparing" ? "En préparation" : order.status === "served" ? "Servie" : "Payée"}
                </span>
              </div>
              <p className="mt-3 text-sm text-gray-600">
                {order.items.length} article(s){order.commentaire ? ` · ${order.commentaire}` : ""}
              </p>
              <div className="mt-4 flex items-center justify-between">
                <span className="font-bold text-[#665e18]">{order.total}<strong> Fr CFA</strong></span>
                <Link href={`/orders?order=${order.id}`} className="text-sm text-gray-700 underline-offset-4 hover:underline">details</Link>
              </div>
            </div>
          ))
        ) : queue.length === 0 ? (
          <div className="col-span-full">
            <EmptyView content="article" route={null} />
          </div>
        ) : null}
      </div>

      {isDetail ? (
        <div className="mt-6 rounded-[2rem] bg-white p-6 shadow-[1px_1px_2px_rgba(0,0,0,0.25)]">
          <div className="flex items-center justify-between">
            <h3 className="text-base font-bold text-gray-800">Détails</h3>
            <span className="text-lg font-bold">Total {total}<strong>xof</strong></span>
          </div>
          <div className="mt-4 space-y-3">
            {filtered.flatMap((order) =>
              order.items.map((item) => (
                <div key={`${order.id}-${item.id}`} className="flex items-center justify-between border-b border-black/5 pb-2 text-sm">
                  <div>
                    <p className="font-medium text-gray-800">{item.name ?? `Article #${item.article_id}`}</p>
                    <p className="text-gray-500">{item.quantity} × {item.price} Fr CFA</p>
                  </div>
                  <span className="font-semibold text-[#665e18]">{item.quantity * item.price} Fr CFA</span>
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
          <svg viewBox="0 0 24 24" className="size-7 fill-none stroke-current stroke-2" aria-hidden="true">
            <path d="M3 10.5 12 3l9 7.5" />
            <path d="M5 9.5V21h14V9.5" />
          </svg>
        ) : (
          <svg viewBox="0 0 24 24" className="size-7 fill-none stroke-current stroke-2" aria-hidden="true">
            <path d="M12 5v14M5 12h14" />
          </svg>
        )}
      </Link>
    </div>
  );
}
