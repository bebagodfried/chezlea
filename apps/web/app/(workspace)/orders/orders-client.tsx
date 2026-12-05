"use client";

import { Coins, Eye, Printer, RefreshCw } from "lucide-react";
import Link from "next/link";
import { useSearchParams } from "next/navigation";
import { useCallback, useEffect, useMemo, useState } from "react";
import { fetchOrdersAction, submitOrderAction } from "@/app/actions/orders";
import { EmptyView } from "@/components/orders/empty-view";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import {
  Card,
  CardContent,
  CardFooter,
  CardHeader,
} from "@/components/ui/card";
import { PageHeading } from "@/components/workspace/page-heading";
import {
  type QueuedOrder,
  readOrdersCache,
  readQueue,
  removeQueuedOrder,
  writeOrdersCache,
} from "@/lib/client-order-store";
import type { Order } from "@/lib/ordering";

type Props = { initialOrders: Order[]; canCollect: boolean };

export function OrdersClient({ initialOrders, canCollect }: Props) {
  const searchParams = useSearchParams();
  const [orders, setOrders] = useState<Order[]>(() => initialOrders);
  const [queue, setQueue] = useState<QueuedOrder[]>([]);
  const [syncing, setSyncing] = useState(false);
  const [offline, setOffline] = useState(false);

  const selectedOrder = searchParams.get("order");
  const selectedTable = searchParams.get("table");
  const success = searchParams.get("success");
  const queuedNotice = searchParams.get("queued");

  useEffect(() => {
    if (initialOrders) {
      writeOrdersCache(initialOrders);
      setOrders(initialOrders);
    } else {
      const cached = readOrdersCache();
      if (cached.length > 0) setOrders(cached);
    }
  }, [initialOrders]);

  const sync = useCallback(async () => {
    setSyncing(true);
    try {
      const q = readQueue();
      const remaining: QueuedOrder[] = [];
      for (const item of q) {
        const res = await submitOrderAction({
          cle_idempotence: item.localId,
          type: item.type,
          table_id: item.tableId,
          commentaire: item.commentaire,
          items: item.items.map((i) => ({
            article_id: i.article_id,
            quantity: i.quantity,
            name: i.name,
            price: i.price,
          })),
        });
        if (res.ok && !res.queued) {
          removeQueuedOrder(item.localId);
        } else if (res.ok && res.queued) {
          remaining.push(item);
          // backend still unreachable; stop trying further
          remaining.push(
            ...q
              .slice(q.indexOf(item) + 1)
              .filter((x) => !remaining.includes(x)),
          );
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
        setOrders((current) => (current.length ? current : readOrdersCache()));
      }
    } finally {
      setSyncing(false);
    }
  }, []);

  useEffect(() => {
    setQueue(readQueue());
    void sync();
    const onOnline = () => void sync();
    window.addEventListener("online", onOnline);
    return () => window.removeEventListener("online", onOnline);
  }, [sync]);

  const filtered = useMemo(() => {
    let list = orders.filter(
      (o) => !["paid", "cancelled", "canceled"].includes(o.status),
    );
    if (selectedTable)
      list = list.filter((o) => String(o.table_id ?? "") === selectedTable);
    else if (selectedOrder)
      list = list.filter((o) => String(o.id) === selectedOrder);
    return list;
  }, [orders, selectedOrder, selectedTable]);

  const isDetail = Boolean(selectedOrder || selectedTable);
  const ticketOrders = isDetail ? filtered : [];
  const total = ticketOrders.reduce(
    (sum, order) => sum + Number(order.solde ?? order.total),
    0,
  );
  const groups = Array.from(
    filtered
      .reduce((map, order) => {
        const key = order.table_id
          ? `table-${order.table_id}`
          : `order-${order.id}`;
        const group = map.get(key) ?? {
          label:
            order.table ??
            (order.table_id ? `Table ${order.table_id}` : "À emporter"),
          href: order.table_id
            ? `/orders?table=${order.table_id}`
            : `/orders?order=${order.id}`,
          total: 0,
        };
        group.total += Number(order.solde ?? order.total);
        map.set(key, group);
        return map;
      }, new Map<string, { label: string; href: string; total: number }>())
      .values(),
  );

  return (
    <div className="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_360px] print:block">
      <section className="grid min-w-0 gap-6 print:hidden">
        <PageHeading
          backHref={isDetail ? "/orders" : undefined}
          backLabel="Retour aux commandes"
        >
          {isDetail ? "Détails des commandes" : "Gestion des commandes"}
        </PageHeading>
        {success ? (
          <Alert variant="success" message="Commande enregistrée" />
        ) : null}
        {queuedNotice || queue.length > 0 ? (
          <Alert
            message={`${queue.length} commande(s) en attente d’envoi. Synchronisation automatique au retour de la connexion.`}
          />
        ) : null}
        {offline ? (
          <Alert>
            <div className="grid gap-3">
              <p>Mode hors connexion : dernières commandes connues.</p>
              <Button
                size="sm"
                variant="outline"
                disabled={syncing}
                onClick={() => void sync()}
              >
                <RefreshCw className={syncing ? "animate-spin" : ""} />
                {syncing ? "Synchronisation…" : "Réessayer"}
              </Button>
            </div>
          </Alert>
        ) : null}
        {queue.length > 0 && !isDetail ? (
          <div className="grid gap-4 sm:grid-cols-2 2xl:grid-cols-3">
            {queue.map((order) => (
              <Card
                key={order.localId}
                className="gap-3 border-amber-200 bg-amber-50/60 p-5"
              >
                <h2 className="font-semibold">
                  {order.tableLabel ?? "À emporter"}
                </h2>
                <p className="text-sm text-muted-foreground">
                  {order.total} Fr CFA · En attente d’envoi
                </p>
              </Card>
            ))}
          </div>
        ) : null}
        <div className="grid gap-4 sm:grid-cols-2 2xl:grid-cols-3">
          {isDetail
            ? filtered.flatMap((order) =>
                order.items.map((item) => (
                  <Card key={`${order.id}-${item.id}`} className="gap-3 p-5">
                    <h2 className="text-sm font-medium">
                      {item.name ?? `Article #${item.article_id}`}
                    </h2>
                    <strong className="text-lg font-semibold text-primary">
                      {item.price * item.quantity} Fr CFA
                    </strong>
                    <p className="text-xs text-muted-foreground">
                      {item.quantity} × {item.price} Fr CFA
                    </p>
                    <p className="break-words text-xs text-muted-foreground">
                      Serveur :{" "}
                      {order.server?.name ??
                        order.server?.username ??
                        "Non renseigné"}{" "}
                      · #{order.server_id}
                    </p>
                  </Card>
                )),
              )
            : groups.map((group) => (
                <Card key={group.href} className="gap-4 p-5">
                  <h2 className="font-semibold">{group.label}</h2>
                  <div className="flex flex-wrap items-center justify-between gap-3">
                    <span className="inline-flex items-center gap-1.5 text-sm text-muted-foreground">
                      <Coins className="size-4" />
                      {group.total} Fr CFA
                    </span>
                    <Button
                      size="sm"
                      render={<Link href={group.href} />}
                      nativeButton={false}
                    >
                      <Eye />
                      Détails
                    </Button>
                  </div>
                </Card>
              ))}
          {filtered.length === 0 && queue.length === 0 ? (
            <EmptyView content="commande" />
          ) : null}
        </div>
      </section>
      <aside
        aria-label="Ticket de table"
        className="min-w-0 xl:sticky xl:top-6 print:static print:mx-auto print:max-w-[80mm]"
      >
        <Card className="gap-0 print:border-0 print:shadow-none">
          <CardHeader className="gap-2 border-b pb-5">
            <div className="flex flex-wrap items-start justify-between gap-2">
              <h2 className="font-semibold">
                Ticket{" "}
                {isDetail
                  ? `de la ${filtered[0]?.table ?? "table"}`
                  : "de table"}
              </h2>
              <span className="rounded-full bg-muted px-2 py-1 text-xs text-muted-foreground">
                {ticketOrders.length || "-"} commande(s)
              </span>
            </div>
          </CardHeader>
          <CardContent className="py-5 font-mono text-xs">
            {ticketOrders.length ? (
              <div className="divide-y">
                {ticketOrders.map((order) => (
                  <div className="grid gap-3 py-3 first:pt-0" key={order.id}>
                    <p className="break-words font-sans text-xs font-medium">
                      Serveur :{" "}
                      {order.server?.name ??
                        order.server?.username ??
                        "Non renseigné"}{" "}
                      · #{order.server_id}
                    </p>
                    <time className="text-[11px] text-muted-foreground">
                      {order.created_at?.replace("T", " ").slice(0, 19)}
                    </time>
                    {order.items.map((item) => (
                      <div
                        className="flex items-start justify-between gap-4"
                        key={item.id}
                      >
                        <span className="min-w-0 break-words">
                          {item.name ?? `Article #${item.article_id}`}
                        </span>
                        <span className="shrink-0 tabular-nums">
                          {item.price} × {item.quantity} ={" "}
                          {item.price * item.quantity}
                        </span>
                      </div>
                    ))}
                  </div>
                ))}
              </div>
            ) : (
              <p className="py-6 text-center leading-relaxed text-muted-foreground">
                Aucune commande enregistrée.
                <br />
                Ajoutez des commandes pour continuer.
              </p>
            )}
            <div className="mt-5 flex justify-between gap-3 border-t pt-5 text-sm font-semibold">
              <span>Reste à payer</span>
              <span className="tabular-nums">{total} XOF</span>
            </div>
          </CardContent>
          <CardFooter className="flex-wrap gap-3 border-t pt-5 print:hidden">
            <Button
              className="flex-1"
              variant="outline"
              disabled={!ticketOrders.length}
              onClick={() => window.print()}
            >
              <Printer />
              Imprimer
            </Button>
            <Button
              className="flex-1"
              disabled={!canCollect || !ticketOrders.length || offline}
              render={
                canCollect && ticketOrders.length && !offline ? (
                  <Link
                    href={`/caisse?orders=${ticketOrders.map((o) => o.id).join(",")}`}
                  />
                ) : undefined
              }
              nativeButton={!canCollect || !ticketOrders.length || offline}
              title={
                canCollect
                  ? "Encaisser dans la caisse"
                  : "Réservé aux administrateurs et caissiers"
              }
            >
              <Coins />
              Encaisser
            </Button>
          </CardFooter>
        </Card>
      </aside>
    </div>
  );
}
