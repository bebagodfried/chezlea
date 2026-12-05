"use client";

import { ChefHat, Clock3, RefreshCw } from "lucide-react";
import { useCallback, useEffect, useRef, useState, useTransition } from "react";
import {
  fetchKitchenAction,
  type KitchenData,
  updatePreparationAction,
} from "@/app/actions/kitchen";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Card } from "@/components/ui/card";
import { Label } from "@/components/ui/label";
import { NativeSelect } from "@/components/ui/native-select";
import { PageHeading } from "@/components/workspace/page-heading";
import type { Preparation } from "@/lib/ordering";
import { preparationColors, preparationLabels } from "@/lib/preparations";

export function KitchenClient() {
  const [data, setData] = useState<KitchenData | null>(null);
  const [status, setStatus] = useState("");
  const [page, setPage] = useState(1);
  const [error, setError] = useState<string | null>(null);
  const [loading, setLoading] = useState(false);
  const [busy, startTransition] = useTransition();
  const inFlight = useRef<number | null>(null);
  const generation = useRef(0);
  const refresh = useCallback(async () => {
    const current = generation.current;
    if (inFlight.current === current) return;
    inFlight.current = current;
    setLoading(true);
    try {
      const result = await fetchKitchenAction(status, page);
      if (current !== generation.current) return;
      if (result.ok) {
        setData(result.data);
        setError(null);
      } else {
        if (result.denied) setData(null);
        setError(result.message);
      }
    } catch {
      if (current === generation.current)
        setError(
          "Connexion interrompue. Les derniers bons affichés peuvent avoir changé.",
        );
    } finally {
      if (inFlight.current === current) inFlight.current = null;
      if (current === generation.current) setLoading(false);
    }
  }, [status, page]);
  useEffect(() => {
    generation.current += 1;
    setData(null);
    const timer = window.setInterval(() => {
      if (document.visibilityState === "visible") void refresh();
    }, 15000);
    const retry = () => void refresh();
    void refresh();
    window.addEventListener("online", retry);
    return () => {
      generation.current += 1;
      window.clearInterval(timer);
      window.removeEventListener("online", retry);
    };
  }, [refresh]);
  function advance(batch: Preparation) {
    const target = batch.status === "pending" ? "preparing" : "ready";
    startTransition(async () => {
      try {
        const result = await updatePreparationAction(
          batch.id,
          target,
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
    <div className="grid gap-6">
      <PageHeading
        filters={
          <div className="ml-auto grid max-w-60 gap-1">
            <Label htmlFor="kitchen-filter">Préparation</Label>
            <NativeSelect
              id="kitchen-filter"
              value={status}
              onChange={(e) => {
                setStatus(e.target.value);
                setPage(1);
              }}
            >
              <option value="">Tous les bons actifs</option>
              <option value="pending">À préparer</option>
              <option value="preparing">En préparation</option>
              <option value="ready">Prêts à servir</option>
            </NativeSelect>
          </div>
        }
        actions={
          <Button
            variant="outline"
            disabled={loading || busy}
            onClick={() => void refresh()}
          >
            <RefreshCw className={loading ? "animate-spin" : ""} />
            Actualiser
          </Button>
        }
      >
        Cuisine
      </PageHeading>
      <p className="text-sm text-muted-foreground">
        Bons confirmés en caisse · Actualisation toutes les 15 secondes · Les
        bons prêts restent affichés jusqu’à leur remise par le serveur.
      </p>
      {error && <Alert variant="error" message={error} />}
      {!data && !error && (
        <output className="py-12 text-center text-muted-foreground">
          Chargement des bons…
        </output>
      )}
      {data?.data.length === 0 && (
        <Card className="items-center gap-3 py-14 text-center">
          <ChefHat className="size-9 text-muted-foreground" />
          <h2 className="font-semibold">Aucun bon en attente</h2>
          <p className="text-muted-foreground">
            Les nouveaux bons apparaîtront après confirmation en caisse.
          </p>
        </Card>
      )}
      <div className="grid items-start gap-4 md:grid-cols-2 2xl:grid-cols-3">
        {data?.data.map((batch) => (
          <Card key={batch.id} className="gap-4 p-5">
            <div className="flex flex-wrap items-start justify-between gap-2">
              <div>
                <h2 className="text-lg font-semibold">
                  {batch.order?.type === "a_emporter"
                    ? "À emporter"
                    : (batch.order?.table ?? "Sur place")}
                </h2>
                <p className="text-xs text-muted-foreground">
                  Commande #{batch.order_id} ·{" "}
                  {batch.numero > 1 ? "Complément" : "Bon"} n° {batch.numero}
                </p>
              </div>
              <span
                className={`rounded-full px-2.5 py-1 text-xs font-medium ${preparationColors[batch.status]}`}
              >
                {preparationLabels[batch.status]}
              </span>
            </div>
            <p className="flex items-center gap-1 text-xs text-muted-foreground">
              <Clock3 className="size-3.5" />
              Émis à{" "}
              {batch.emise_le
                ? new Date(batch.emise_le).toLocaleTimeString("fr-FR", {
                    hour: "2-digit",
                    minute: "2-digit",
                  })
                : "—"}{" "}
              · Serveur : {batch.order?.server ?? `#${batch.order?.server_id}`}
            </p>
            {batch.order?.commentaire && (
              <p className="rounded-lg bg-amber-50 p-3 text-sm text-amber-900">
                {batch.order.commentaire}
              </p>
            )}
            {batch.commentaire &&
              batch.commentaire !== batch.order?.commentaire && (
                <p className="rounded-lg bg-amber-50 p-3 text-sm text-amber-900">
                  Complément : {batch.commentaire}
                </p>
              )}
            <ul className="divide-y">
              {batch.items
                .filter(
                  (item) => !["cancelled", "canceled"].includes(item.status),
                )
                .map((item) => (
                  <li key={item.id} className="grid gap-1 py-3">
                    <strong className="text-base">
                      {item.quantity} ×{" "}
                      {item.name ?? `Article #${item.article_id}`}
                    </strong>
                    {item.commentaire && (
                      <p className="text-sm text-amber-800">
                        {item.commentaire}
                      </p>
                    )}
                  </li>
                ))}
            </ul>
            {batch.status !== "ready" && batch.status !== "served" ? (
              <Button
                className="h-10"
                disabled={busy || Boolean(error)}
                onClick={() => advance(batch)}
              >
                {batch.status === "pending"
                  ? "Démarrer la préparation"
                  : "Marquer prête"}
              </Button>
            ) : (
              <p className="rounded-lg bg-emerald-50 p-3 text-center font-medium text-emerald-700">
                Prête · En attente du serveur
              </p>
            )}
          </Card>
        ))}
      </div>
      {data && (
        <div className="flex flex-wrap items-center justify-between gap-3 text-sm text-muted-foreground">
          <span>
            {data.meta.total} bon(s) · Page {data.meta.current_page} /{" "}
            {data.meta.last_page}
          </span>
          <div className="flex gap-2">
            <Button
              variant="outline"
              disabled={page <= 1 || loading}
              onClick={() => setPage(page - 1)}
            >
              Précédent
            </Button>
            <Button
              variant="outline"
              disabled={page >= data.meta.last_page || loading}
              onClick={() => setPage(page + 1)}
            >
              Suivant
            </Button>
          </div>
        </div>
      )}
    </div>
  );
}
