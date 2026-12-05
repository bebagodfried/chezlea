"use client";

import { Check, FileText, Plus, Printer } from "lucide-react";
import Link from "next/link";
import { useRef, useState, useTransition } from "react";
import {
  printPreparationAction,
  updatePreparationAction,
} from "@/app/actions/kitchen";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Card } from "@/components/ui/card";
import type { Order, Preparation } from "@/lib/ordering";
import { preparationColors, preparationLabels } from "@/lib/preparations";

export function OrderPreparations({
  order,
  canCollect,
  canCreate,
  canServe,
  offline,
  refresh,
}: {
  order: Order;
  canCollect: boolean;
  canCreate: boolean;
  canServe: boolean;
  offline: boolean;
  refresh: () => Promise<void>;
}) {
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
            canCollect={canCollect}
            canServe={canServe}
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
  canCollect,
  canServe,
  offline,
  refresh,
}: {
  batch: Preparation;
  canCollect: boolean;
  canServe: boolean;
  offline: boolean;
  refresh: () => Promise<void>;
}) {
  const [busy, startTransition] = useTransition();
  const [error, setError] = useState<string | null>(null);
  const [href, setHref] = useState<string | null>(null);
  const hasActiveItems = batch.items.some(
    (item) => !["cancelled", "canceled"].includes(item.status),
  );
  const requestKey = useRef<string | null>(null);
  function generate() {
    requestKey.current ??= crypto.randomUUID();
    const key = requestKey.current;
    startTransition(async () => {
      setError(null);
      try {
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
  function serve() {
    startTransition(async () => {
      setError(null);
      try {
        const result = await updatePreparationAction(
          batch.id,
          "served",
          batch.status,
        );
        if (!result.ok) setError(result.message);
        else await refresh();
      } catch {
        setError("Connexion interrompue. Actualisez avant de recommencer.");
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
          className={`rounded-full px-2 py-1 text-xs ${batch.emise_le ? preparationColors[batch.status] : "bg-amber-50 text-amber-800"}`}
        >
          {!hasActiveItems
            ? "Bon annulé"
            : batch.emise_le
              ? preparationLabels[batch.status]
              : "À confirmer en caisse"}
        </span>
      </div>
      <p className="text-xs text-muted-foreground">
        {batch.items
          .map((item) => `${item.quantity} × ${item.name ?? "Article"}`)
          .join(" · ")}
      </p>
      {batch.commentaire && <p className="text-sm">{batch.commentaire}</p>}
      <div className="flex flex-wrap gap-2">
        {canCollect && hasActiveItems && (
          <Button
            size="sm"
            variant={batch.emise_le ? "outline" : "default"}
            disabled={busy || offline}
            onClick={generate}
          >
            <Printer />
            {batch.emise_le
              ? "Générer un duplicata"
              : "Confirmer et générer les bons"}
          </Button>
        )}
        {href && (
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
        {canServe && hasActiveItems && batch.status === "ready" && (
          <Button size="sm" disabled={busy || offline} onClick={serve}>
            <Check />
            Servie / remise
          </Button>
        )}
      </div>
      {!batch.emise_le && !canCollect && (
        <p className="text-xs text-muted-foreground">
          En attente de confirmation du caissier.
        </p>
      )}
      {error && <Alert variant="error" message={error} />}
    </div>
  );
}
