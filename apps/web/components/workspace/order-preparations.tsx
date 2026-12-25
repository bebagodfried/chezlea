"use client";

import { Check, FileText, Plus, Printer } from "lucide-react";
import Link from "next/link";
import { useRef, useState, useTransition } from "react";
import { printPreparationAction } from "@/app/actions/kitchen";
import { serveOrderAction } from "@/app/actions/orders";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Card } from "@/components/ui/card";
import type { Order, Preparation } from "@/lib/ordering";
import { createRequestKey } from "@/lib/request-key";

export function OrderPreparations({
  order,
  canCollect,
  canPrint,
  canCreate,
  offline,
  refresh,
}: {
  order: Order;
  canCollect: boolean;
  canPrint: boolean;
  canCreate: boolean;
  offline: boolean;
  refresh: () => Promise<void>;
}) {
  const [serving, startServing] = useTransition();
  const [serveError, setServeError] = useState<string | null>(null);
  const canServe =
    canCreate &&
    order.preparations?.some(
      (batch) =>
        batch.emise_le &&
        batch.status !== "served" &&
        batch.items.some(
          (item) => !["cancelled", "canceled"].includes(item.status),
        ),
    );
  function serve() {
    startServing(async () => {
      setServeError(null);
      try {
        const result = await serveOrderAction(order.id);
        if (!result.ok) setServeError(result.message ?? "Remise impossible.");
        else await refresh();
      } catch {
        setServeError("Connexion interrompue. Actualisez avant de réessayer.");
      }
    });
  }
  return (
    <Card className="gap-4 p-5">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 className="font-semibold">Commande #{order.id}</h2>
          <p className="text-xs text-muted-foreground">
            Serveur : {order.server?.name ?? `#${order.server_id}`}
          </p>
        </div>
        {canCreate && (
          <Button
            variant="outline"
            size="sm"
            disabled={offline}
            nativeButton={offline}
            render={
              !offline ? (
                <Link href={`/orders/${order.id}/complement`} />
              ) : undefined
            }
          >
            <Plus />
            Compléter
          </Button>
        )}
      </div>
      {canServe && (
        <Button size="sm" disabled={serving || offline} onClick={serve}>
          <Check /> Servie / remise
        </Button>
      )}
      {serveError && <Alert variant="error" message={serveError} />}
      {order.commentaire && (
        <p className="text-sm text-muted-foreground">{order.commentaire}</p>
      )}
      {canCollect && (
        <Button
          variant="outline"
          size="sm"
          render={<Link href={`/corrections?order=${order.id}`} />}
          nativeButton={false}
        >
          Annuler / rembourser
        </Button>
      )}
      <div className="grid gap-3">
        {order.preparations?.map((batch) => (
          <PreparationControls
            key={batch.id}
            batch={batch}
            canPrint={canPrint}
            offline={offline}
            refresh={refresh}
          />
        ))}
      </div>
    </Card>
  );
}
function PreparationControls({
  batch,
  canPrint,
  offline,
  refresh,
}: {
  batch: Preparation;
  canPrint: boolean;
  offline: boolean;
  refresh: () => Promise<void>;
}) {
  const [busy, startTransition] = useTransition();
  const [error, setError] = useState<string | null>(null);
  const [href, setHref] = useState<string | null>(
    batch.print_key ? `/orders/bons/${batch.id}/${batch.print_key}` : null,
  );
  const hasActiveItems = batch.items.some(
    (item) => !["cancelled", "canceled"].includes(item.status),
  );
  const requestKey = useRef<string | null>(null);
  function generate() {
    startTransition(async () => {
      setError(null);
      try {
        requestKey.current ??= createRequestKey();
        const key = requestKey.current;
        const result = await printPreparationAction(
          batch.id,
          !batch.emise_le,
          key,
        );
        if (!result.ok) {
          setError(result.message);
          return;
        }
        requestKey.current = null;
        setHref(result.href);
        await refresh();
      } catch {
        setError(
          "Connexion interrompue. Réessayez pour retrouver les mêmes documents.",
        );
      }
    });
  }
  return (
    <div className="grid gap-3 rounded-xl border border-border/70 p-4">
      <div className="flex flex-wrap justify-between gap-2">
        <h3 className="text-sm font-medium">
          {batch.numero > 1 ? "Complément" : "Bon"} n° {batch.numero}
        </h3>
        <span
          className={`rounded-full px-2 py-1 text-xs ${batch.emise_le ? "bg-emerald-50 text-emerald-700" : "bg-amber-50 text-amber-800"}`}
        >
          {!hasActiveItems
            ? "Bon annulé"
            : batch.emise_le
              ? batch.status === "served"
                ? "Servie / remise"
                : "Validé"
              : "Bons à générer"}
        </span>
      </div>
      <p className="text-xs text-muted-foreground">
        {batch.items
          .map((item) => `${item.quantity} × ${item.name ?? "Article"}`)
          .join(" · ")}
      </p>
      {batch.commentaire && <p className="text-sm">{batch.commentaire}</p>}
      <div className="flex flex-wrap gap-2">
        {canPrint && hasActiveItems && (
          <Button
            size="sm"
            variant={batch.emise_le ? "outline" : "default"}
            disabled={busy || offline}
            onClick={generate}
          >
            <Printer />
            {batch.emise_le ? "Générer un duplicata" : "Générer les deux bons"}
          </Button>
        )}
        {canPrint && href && (
          <Button
            size="sm"
            variant="outline"
            render={
              <Link
                href={href}
                prefetch={false}
                target="_blank"
                rel="noopener noreferrer"
                aria-label="Voir et imprimer les deux bons"
              />
            }
            nativeButton={false}
          >
            <FileText />
            Voir / imprimer les deux bons
          </Button>
        )}
      </div>
      {error && <Alert variant="error" message={error} />}
    </div>
  );
}
