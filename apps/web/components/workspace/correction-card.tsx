"use client";

import Link from "next/link";
import { useState } from "react";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Card } from "@/components/ui/card";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogTitle,
  DialogTrigger,
} from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { NativeSelect } from "@/components/ui/native-select";
import { OperationForm } from "@/components/workspace/operation-form";
import { money, paymentModeLabels } from "@/lib/operations";
import type { CorrectionOrder } from "@/lib/ordering";

export function CorrectionCard({
  order,
  sessionId,
  canRefund = false,
  canCancel,
}: {
  order: CorrectionOrder;
  sessionId?: number;
  canRefund?: boolean;
  canCancel: boolean;
}) {
  const [cancelling, setCancelling] = useState(false);
  const [refunding, setRefunding] = useState(false);
  const [notice, setNotice] = useState<string | null>(null);
  const active = order.items.filter(
    (item) => !["cancelled", "canceled"].includes(item.status),
  );
  return (
    <Card className="gap-4 p-5">
      <div className="flex flex-wrap justify-between gap-2">
        <div>
          <h2 className="font-semibold">
            Commande #{order.id} · {order.table ?? "À emporter"}
          </h2>
          <p className="text-xs text-muted-foreground">
            {order.server?.name ?? `Serveur #${order.server_id}`} ·{" "}
            {order.created_at?.slice(0, 10)}
          </p>
        </div>
        <span className="text-sm text-muted-foreground">
          {["cancelled", "canceled"].includes(order.status)
            ? "Annulée"
            : order.status === "paid"
              ? "Réglée"
              : "Ouverte"}
        </span>
      </div>
      <dl className="grid grid-cols-2 gap-3 rounded-xl bg-muted/50 p-4 text-sm sm:grid-cols-4">
        <div>
          <dt className="text-xs text-muted-foreground">Montant initial</dt>
          <dd className="font-medium">{money(order.total)}</dd>
        </div>
        <div>
          <dt className="text-xs text-muted-foreground">Net annulé</dt>
          <dd className="font-medium">{money(order.montant_annule ?? 0)}</dd>
        </div>
        <div>
          <dt className="text-xs text-muted-foreground">Reste à payer</dt>
          <dd className="font-medium">{money(order.solde ?? 0)}</dd>
        </div>
        <div>
          <dt className="text-xs text-muted-foreground">À rembourser</dt>
          <dd className="font-semibold text-primary">
            {money(order.a_rembourser ?? 0)}
          </dd>
        </div>
      </dl>
      <ul className="divide-y">
        {order.items.map((item) => (
          <li
            key={item.id}
            className="flex items-start justify-between gap-3 py-2 text-sm"
          >
            <span
              className={
                ["cancelled", "canceled"].includes(item.status)
                  ? "text-muted-foreground line-through"
                  : ""
              }
            >
              {item.quantity} × {item.name}
            </span>
            <span>
              {["cancelled", "canceled"].includes(item.status)
                ? "Annulé"
                : money(item.price * item.quantity)}
            </span>
          </li>
        ))}
      </ul>
      {notice && <Alert variant="success" message={notice} />}
      <div className="flex flex-wrap gap-2">
        {canCancel && (
          <Dialog open={cancelling} onOpenChange={setCancelling}>
            <DialogTrigger
              render={
                <Button variant="destructive" disabled={!active.length} />
              }
            >
              Annuler des lignes
            </DialogTrigger>
            <DialogContent>
              <DialogTitle>Annuler — commande #{order.id}</DialogTitle>
              <DialogDescription>
                Choisissez les lignes à annuler et le motif. Les paiements déjà
                enregistrés restent conservés ; un remboursement sera proposé si
                nécessaire.
              </DialogDescription>
              <OperationForm
                kind="cancellation"
                label="Confirmer l’annulation"
                onSuccess={() => {
                  setCancelling(false);
                  setNotice(
                    "Annulation enregistrée. Le solde et le montant à rembourser sont actualisés.",
                  );
                }}
              >
                <input type="hidden" name="id" value={order.id} />
                <div className="grid max-h-60 gap-2 overflow-y-auto">
                  {active.map((item) => (
                    <label
                      className="flex items-center gap-3 rounded-lg border p-3"
                      key={item.id}
                    >
                      <input
                        type="checkbox"
                        name="order_item_ids"
                        value={item.id}
                        defaultChecked
                        className="size-4 accent-primary"
                      />
                      <span>
                        {item.quantity} × {item.name}
                      </span>
                    </label>
                  ))}
                </div>
                <label className="flex items-start gap-2 text-sm">
                  <input
                    type="checkbox"
                    name="restituer_stock"
                    value="1"
                    className="mt-0.5 size-4 accent-primary"
                  />
                  <span>
                    Remettre en stock les produits récupérables uniquement
                    (articles suivis en inventaire).
                  </span>
                </label>
                <label
                  htmlFor={`cancellation-reason-${order.id}`}
                  className="grid gap-2"
                >
                  Motif de l’annulation
                  <Input
                    id={`cancellation-reason-${order.id}`}
                    name="motif"
                    required
                    minLength={3}
                    maxLength={1000}
                    placeholder="Erreur de saisie, retour client…"
                  />
                </label>
              </OperationForm>
            </DialogContent>
          </Dialog>
        )}
        {canRefund && (
          <Dialog open={refunding} onOpenChange={setRefunding}>
            <DialogTrigger
              render={
                <Button
                  variant="outline"
                  disabled={!sessionId || Number(order.a_rembourser ?? 0) <= 0}
                />
              }
            >
              Rembourser
            </DialogTrigger>
            <DialogContent>
              <DialogTitle>Rembourser — commande #{order.id}</DialogTitle>
              <DialogDescription>
                Le montant est limité au trop-perçu et au paiement choisi. Le
                remboursement utilise le même mode de règlement que ce paiement.
              </DialogDescription>
              {sessionId && (
                <RefundForm
                  order={order}
                  sessionId={sessionId}
                  onSuccess={() => {
                    setRefunding(false);
                    setNotice(
                      "Remboursement enregistré et rattaché au paiement d’origine.",
                    );
                  }}
                />
              )}
            </DialogContent>
          </Dialog>
        )}
      </div>
      {canRefund && !sessionId && Number(order.a_rembourser ?? 0) > 0 && (
        <p className="text-sm text-muted-foreground">
          Démarrez votre session depuis{" "}
          <Link className="underline" href="/caisse">
            la caisse
          </Link>{" "}
          pour effectuer le remboursement.
        </p>
      )}
      {(order.cancellations.length > 0 || order.refunds.length > 0) && (
        <details className="rounded-lg border p-3 text-sm">
          <summary className="cursor-pointer font-medium">
            Historique des corrections (
            {order.cancellations.length + order.refunds.length})
          </summary>
          <div className="mt-3 grid gap-3">
            {order.cancellations.map((event) => (
              <div key={`c${event.id}`}>
                <p className="font-medium">
                  Annulation #{event.id} · {money(event.montant)}
                </p>
                <p>{event.motif}</p>
                <p className="text-xs text-muted-foreground">
                  {event.annule_le.slice(0, 19).replace("T", " ")} · Stock
                  réintégré :{" "}
                  {event.details.reduce(
                    (sum, line) => sum + line.stock_restitue,
                    0,
                  )}{" "}
                  unité(s)
                </p>
              </div>
            ))}
            {order.refunds.map((event) => (
              <div key={`r${event.id}`}>
                <p className="font-medium">
                  Remboursement #{event.id} · {money(event.montant)} ·{" "}
                  {paymentModeLabels[event.mode] ?? event.mode}
                </p>
                <p>{event.motif}</p>
                <p className="text-xs text-muted-foreground">
                  {event.encaisse_le.slice(0, 19).replace("T", " ")} · Paiement
                  #{event.paiement_id}
                </p>
              </div>
            ))}
          </div>
        </details>
      )}
    </Card>
  );
}
function RefundForm({
  order,
  sessionId,
  onSuccess,
}: {
  order: CorrectionOrder;
  sessionId: number;
  onSuccess: () => void;
}) {
  const payments = order.payments.filter(
    (payment) => Number(payment.disponible) > 0,
  );
  const [id, setId] = useState(payments[0]?.id ?? 0);
  const payment = payments.find((row) => row.id === id);
  const maximum = Math.min(
    Number(order.a_rembourser ?? 0),
    Number(payment?.disponible ?? 0),
  );
  return (
    <OperationForm
      kind="refund"
      label="Confirmer le remboursement"
      onSuccess={onSuccess}
    >
      <input type="hidden" name="id" value={sessionId} />
      <Label htmlFor={`refund-payment-${order.id}`}>Paiement d’origine</Label>
      <NativeSelect
        id={`refund-payment-${order.id}`}
        name="paiement_id"
        value={id}
        onChange={(event) => setId(Number(event.target.value))}
      >
        {payments.map((row) => (
          <option value={row.id} key={row.id}>
            #{row.id} · {paymentModeLabels[row.mode] ?? row.mode} ·{" "}
            {money(row.disponible)} disponible
          </option>
        ))}
      </NativeSelect>
      <label htmlFor={`refund-amount-${order.id}`} className="grid gap-2">
        Montant à rembourser (FCFA)
        <Input
          key={`${id}-${maximum}`}
          id={`refund-amount-${order.id}`}
          name="montant"
          type="number"
          min="0.01"
          max={maximum.toFixed(2)}
          step="0.01"
          defaultValue={maximum.toFixed(2)}
          required
        />
      </label>
      <label htmlFor={`refund-reason-${order.id}`} className="grid gap-2">
        Motif du remboursement
        <Input
          id={`refund-reason-${order.id}`}
          name="motif"
          required
          minLength={3}
          maxLength={1000}
        />
      </label>
    </OperationForm>
  );
}
