"use client";

import { Coins, Eye, Printer, RefreshCw } from "lucide-react";
import Link from "next/link";
import { useSearchParams } from "next/navigation";
import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import { fetchOrdersAction } from "@/app/actions/orders";
import { EmptyView } from "@/components/orders/empty-view";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import {
  Card,
  CardContent,
  CardFooter,
  CardHeader,
} from "@/components/ui/card";
import { OrderPreparations } from "@/components/workspace/order-preparations";
import { PageHeading } from "@/components/workspace/page-heading";
import {
  claimQueuedOrder,
  flushQueuedOrders,
  type QueuedOrder,
  readOrdersCache,
  readQueue,
  readUnassignedQueue,
  writeOrdersCache,
} from "@/lib/client-order-store";
import { fetchServerOrders, submitOrderRequest } from "@/lib/order-transport";
import type { Order } from "@/lib/ordering";

type Props = {
  initialOrders: Order[] | null;
  userId: number;
  canCreate: boolean;
  canCollect: boolean;
};

export function OrdersClient({
  initialOrders,
  canCollect,
  canCreate,
  userId,
}: Props) {
  const searchParams = useSearchParams();
  const [orders, setOrders] = useState<Order[]>(() => initialOrders ?? []);
  const [queue, setQueue] = useState<QueuedOrder[]>([]);
  const [unassigned, setUnassigned] = useState<QueuedOrder[]>([]);
  const syncInProgress = useRef(false);
  const [syncing, setSyncing] = useState(false);
  const [syncError, setSyncError] = useState<string | null>(null);
  const [offline, setOffline] = useState(initialOrders === null);

  const selectedOrder = searchParams.get("order");
  const selectedTable = searchParams.get("table");
  const success = searchParams.get("success");

  useEffect(() => {
    if (initialOrders) {
      writeOrdersCache(userId, initialOrders);
      setOrders(initialOrders);
    } else {
      const cached = readOrdersCache(userId);
      if (cached.length > 0) setOrders(cached);
    }
  }, [initialOrders, userId]);

  const sync = useCallback(
    async (retryErrors = false) => {
      if (syncInProgress.current) return;
      syncInProgress.current = true;
      setSyncing(true);
      try {
        if (canCreate)
          await flushQueuedOrders(userId, submitOrderRequest, retryErrors);
        const res = await (canCreate
          ? fetchServerOrders()
          : fetchOrdersAction());
        if (res.ok) {
          setOrders(res.orders as Order[]);
          writeOrdersCache(userId, res.orders as Order[]);
          setOffline(false);
          setSyncError(null);
        } else if (res.denied) {
          setOrders([]);
          writeOrdersCache(userId, []);
          setOffline(false);
          setSyncError(res.message);
        } else {
          setOffline(true);
          setOrders((current) =>
            current.length ? current : readOrdersCache(userId),
          );
        }
      } finally {
        setQueue(readQueue(userId));
        setUnassigned(readUnassignedQueue());
        syncInProgress.current = false;
        setSyncing(false);
      }
    },
    [canCreate, userId],
  );
  useEffect(() => {
    setQueue(readQueue(userId));
    setUnassigned(readUnassignedQueue());
    void sync();
    const online = () => void sync();
    const timer = canCreate ? setInterval(online, 20000) : undefined;
    window.addEventListener("online", online);
    return () => {
      window.removeEventListener("online", online);
      if (timer) clearInterval(timer);
    };
  }, [sync, userId, canCreate]);

  const filtered = useMemo(() => {
    let list = orders.filter(
      (o) =>
        !["cancelled", "canceled", "paid"].includes(o.status) &&
        (!canCreate ||
          !o.preparations?.length ||
          o.preparations.some(
            (batch) =>
              batch.status !== "served" &&
              batch.items.some(
                (item) => !["cancelled", "canceled"].includes(item.status),
              ),
          )),
    );
    if (selectedTable)
      list = list.filter((o) => String(o.table_id ?? "") === selectedTable);
    else if (selectedOrder)
      list = list.filter((o) => String(o.id) === selectedOrder);
    return list;
  }, [orders, selectedOrder, selectedTable, canCreate]);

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
        {queue.length > 0 ? (
          <Alert>
            <div className="grid gap-2">
              <p>
                {queue.length} commande(s) en attente d’envoi. Les commandes
                refusées restent conservées avec leur motif.
              </p>
              <Button
                size="sm"
                variant="outline"
                disabled={syncing || !canCreate}
                onClick={() => void sync(true)}
              >
                <RefreshCw className={syncing ? "animate-spin" : ""} />
                Réessayer l’envoi
              </Button>
            </div>
          </Alert>
        ) : null}
        {syncError && <Alert variant="error" message={syncError} />}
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
        {unassigned.length > 0 && (
          <Alert>
            <div className="grid gap-3">
              <p>
                Anciennes commandes sans serveur enregistré. Elles sont
                conservées et ne seront pas envoyées automatiquement. Reprenez
                uniquement celles qui vous appartiennent.
              </p>
              {unassigned.map((order) => (
                <div className="grid gap-2 border-t pt-2" key={order.localId}>
                  <p>
                    {order.tableLabel ?? "À emporter"} · {order.total} Fr CFA ·{" "}
                    {order.items
                      .map((item) => `${item.quantity} × ${item.name}`)
                      .join(", ")}
                  </p>
                  <Button
                    size="sm"
                    variant="outline"
                    disabled={syncing || !canCreate}
                    onClick={() => {
                      claimQueuedOrder(order.localId, userId);
                      setUnassigned(readUnassignedQueue());
                      setQueue(readQueue(userId));
                    }}
                  >
                    Cette commande m’appartient
                  </Button>
                </div>
              ))}
            </div>
          </Alert>
        )}
        {queue.length > 0 ? (
          <div className="grid gap-4 sm:grid-cols-2 2xl:grid-cols-3">
            {queue.map((order) => (
              <Card
                key={order.localId}
                className="gap-3 border-amber-200 bg-amber-50/60 p-5"
              >
                <h2 className="font-semibold">
                  {order.orderId ? `Complément de #${order.orderId} · ` : ""}
                  {order.tableLabel ?? "À emporter"}
                </h2>
                <p className="text-sm text-muted-foreground">
                  {order.total} Fr CFA ·{" "}
                  {order.errorKind === "rejected"
                    ? "Envoi refusé"
                    : "En attente d’envoi"}
                </p>
                <p className="text-xs text-muted-foreground">
                  Référence : {order.localId.slice(0, 8)}
                </p>
                {order.lastError && (
                  <Alert
                    variant={order.errorKind === "rejected" ? "error" : "info"}
                    message={order.lastError}
                  />
                )}
              </Card>
            ))}
          </div>
        ) : null}
        {isDetail &&
          filtered.map((order) => (
            <OrderPreparations
              key={order.id}
              order={order}
              canCollect={canCollect}
              canPrint={canCollect || canCreate}
              canCreate={canCreate && order.status === "pending"}
              offline={offline}
              refresh={() => sync()}
            />
          ))}
        <div className="grid gap-4 sm:grid-cols-2 2xl:grid-cols-3">
          {isDetail
            ? filtered.flatMap((order) =>
                order.items.map((item) => (
                  <Card key={`${order.id}-${item.id}`} className="gap-3 p-5">
                    <h2
                      className={`text-sm font-medium ${["cancelled", "canceled"].includes(item.status) ? "line-through text-muted-foreground" : ""}`}
                    >
                      {item.name ?? `Article #${item.article_id}`}
                    </h2>
                    {["cancelled", "canceled"].includes(item.status) && (
                      <span className="text-xs text-destructive">
                        Ligne annulée
                      </span>
                    )}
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
        className="min-w-0 xl:sticky xl:top-28 print:static print:mx-auto print:max-w-[80mm]"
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
                    {order.items
                      .filter(
                        (item) =>
                          !["cancelled", "canceled"].includes(item.status),
                      )
                      .map((item) => (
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
            {canCreate ? (
              <Button
                className="flex-1"
                disabled={!ticketOrders.length || offline}
                nativeButton={!ticketOrders.length || offline}
                render={
                  ticketOrders.length && !offline ? (
                    <Link
                      href={`/orders/ticket?${selectedTable ? `table=${encodeURIComponent(selectedTable)}` : `order=${encodeURIComponent(selectedOrder ?? "")}`}`}
                      prefetch={false}
                      target="_blank"
                      rel="noopener noreferrer"
                    />
                  ) : undefined
                }
                title="Imprimer le ticket de table"
              >
                <Printer />
                Imprimer le ticket
              </Button>
            ) : (
              <Button
                className="flex-1"
                disabled={
                  !canCollect || total <= 0 || !ticketOrders.length || offline
                }
                render={
                  canCollect && total > 0 && ticketOrders.length && !offline ? (
                    <Link
                      href={`/caisse?orders=${ticketOrders
                        .filter((o) => Number(o.solde ?? o.total) > 0)
                        .map((o) => o.id)
                        .join(",")}`}
                    />
                  ) : undefined
                }
                nativeButton={
                  !canCollect || total <= 0 || !ticketOrders.length || offline
                }
                title={
                  canCollect
                    ? "Encaisser dans la caisse"
                    : "Réservé aux caissiers"
                }
              >
                <Coins />
                Encaisser
              </Button>
            )}
          </CardFooter>
        </Card>
      </aside>
    </div>
  );
}
