"use client";
import Link from "next/link";
import { useRef, useState } from "react";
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
import {
  type CashData,
  money,
  paymentModeLabels,
  paymentModes,
} from "@/lib/operations";
import type { Order } from "@/lib/ordering";
import { prepareReceiptPrint } from "@/lib/receipt-printing";
import {
  CashCorrectionsHistory,
  CashPolicyDialog,
  CashReconciliation,
  OptionalCashSession,
} from "./cash-adjustments";
import { CashPaymentFields } from "./cash-payment-fields";
import { OperationForm } from "./operation-form";
import { PageHeading } from "./page-heading";
export function CashClient({
  cash,
  orders,
  selected,
  ordersError,
}: {
  cash: CashData;
  orders: Order[];
  selected: number[];
  ordersError: boolean;
}) {
  const [ids, setIds] = useState(selected);
  const modes = Object.entries(cash.policy?.modes ?? paymentModes)
    .filter(([mode, enabled]) => mode in paymentModes && Boolean(enabled))
    .map(([mode]) => mode);
  const [selectedMode, setPaymentMode] = useState(modes[0] ?? "");
  const paymentMode = modes.includes(selectedMode)
    ? selectedMode
    : (modes[0] ?? "");
  const [remise, setRemise] = useState("0");
  const [receipt, setReceipt] = useState<number | null>(null);
  const printRequest = useRef<ReturnType<typeof prepareReceiptPrint> | null>(
    null,
  );
  const closeReportWindow = useRef<Window | null>(null);
  const [printUnavailable, setPrintUnavailable] = useState(false);
  const [change, setChange] = useState<string | null>(null);
  const [closing, setClosing] = useState(false);
  const due = orders
    .filter((o) => ids.includes(o.id))
    .reduce((sum, o) => sum + Number(o.solde ?? o.total), 0);
  const effectiveDiscount = cash.policy?.discounts === false ? "0" : remise;
  const payable = Math.max(
    0,
    Math.round((due - (Number(effectiveDiscount) || 0)) * 100) / 100,
  );
  const current = cash.current;
  return (
    <div className="grid gap-6">
      <PageHeading
        actions={
          <div className="flex flex-wrap gap-2">
            {cash.can_manage && !current && (
              <OptionalCashSession today={cash.today} />
            )}
            <CashPolicyDialog cash={cash} />
            <Button
              variant="outline"
              render={<Link href="/corrections" />}
              nativeButton={false}
            >
              Annulations et remboursements
            </Button>
            <Button
              variant="outline"
              render={<Link href="/orders" />}
              nativeButton={false}
            >
              Commandes
            </Button>
          </div>
        }
      >
        Caisse
      </PageHeading>
      {!cash.can_manage && (
        <Alert message="Consultation des caisses en lecture seule." />
      )}
      {current?.bilan && <CashReconciliation balance={current.bilan} />}
      {receipt && (
        <Alert variant="success">
          <p>Encaissement enregistré.</p>
          {printUnavailable && (
            <p>
              L’impression automatique n’a pas pu s’ouvrir. Utilisez le lien
              ci-dessous pour imprimer le reçu.
            </p>
          )}
          {change !== null && (
            <p className="text-lg font-semibold">
              Monnaie à rendre : {money(change)}
            </p>
          )}
          <a
            className="underline"
            href={`/caisse/recu/${receipt}`}
            target="_blank"
            rel="noreferrer"
          >
            Ouvrir et imprimer le reçu
          </a>
        </Alert>
      )}
      {current ? (
        <>
          <div className="grid gap-4 md:grid-cols-3">
            <Card className="gap-2 p-5">
              <p className="text-muted-foreground">
                Caisse ouverte · {current.date_operationnelle}
              </p>
              <strong className="text-xl">Session #{current.id}</strong>
            </Card>
            <Card className="gap-2 p-5">
              <p className="text-muted-foreground">Fond initial</p>
              <strong className="text-xl">{money(current.fond_initial)}</strong>
            </Card>
            <Card className="gap-2 p-5">
              <p className="text-muted-foreground">Espèces attendues</p>
              <strong className="text-xl">
                {money(current.attendu ?? "0")}
              </strong>
            </Card>
          </div>
          <div className="flex justify-end">
            <Dialog open={closing} onOpenChange={setClosing}>
              <DialogTrigger render={<Button variant="outline" />}>
                Clôturer la caisse
              </DialogTrigger>
              <DialogContent>
                <DialogTitle>Clôture de la session #{current.id}</DialogTitle>
                <DialogDescription>
                  Espèces attendues : {money(current.attendu ?? "0")}. Comptez
                  le contenu de la caisse, fond initial inclus. Un motif est
                  obligatoire en cas d’écart.
                </DialogDescription>
                <OperationForm
                  kind="close"
                  label="Confirmer la clôture"
                  onStart={() => {
                    closeReportWindow.current = window.open("", "_blank");
                  }}
                  onFailure={() => {
                    try { closeReportWindow.current?.close(); } catch {}
                    closeReportWindow.current = null;
                  }}
                  onSuccess={() => {
                    const target = closeReportWindow.current;
                    closeReportWindow.current = null;
                    const url = `/caisse/rapport/${current.id}`;
                    if (target && !target.closed) {
                      try { target.opener = null; target.location.assign(url); } catch { window.open(url, "_blank", "noopener,noreferrer"); }
                    } else {
                      window.open(url, "_blank", "noopener,noreferrer");
                    }
                    setClosing(false);
                  }}
                >
                  <input type="hidden" name="id" value={current.id} />
                  <label htmlFor="montant_compte" className="grid gap-2">
                    Espèces comptées (FCFA)
                    <Input
                      id="montant_compte"
                      name="montant_compte"
                      type="number"
                      min="0"
                      step="0.01"
                      required
                    />
                  </label>
                  <label htmlFor="motif_ecart" className="grid gap-2">
                    Motif d’écart
                    <Input
                      id="motif_ecart"
                      name="motif_ecart"
                      maxLength={1000}
                    />
                  </label>
                </OperationForm>
              </DialogContent>
            </Dialog>
          </div>
          <Card className="gap-5 p-5 sm:p-6">
            <h2 className="text-xl font-semibold">Encaisser des commandes</h2>
            <p className="text-sm text-muted-foreground">
              Sélectionnez une ou plusieurs commandes. Les paiements partiels
              sont acceptés ; le solde est recalculé après chaque encaissement.
            </p>
            {ordersError ? (
              <Alert
                variant="error"
                message="Impossible de charger les commandes. Actualisez la page."
              />
            ) : orders.length === 0 ? (
              <Alert message="Aucune commande à encaisser." />
            ) : (
              <OperationForm
                kind="payment"
                label="Confirmer l’encaissement"
                onStart={() => {
                  printRequest.current = prepareReceiptPrint();
                  setPrintUnavailable(false);
                }}
                onFailure={() => {
                  printRequest.current?.complete();
                  printRequest.current = null;
                }}
                onSuccess={(id, change) => {
                  setPrintUnavailable(!printRequest.current?.complete(id));
                  printRequest.current = null;
                  setChange(change ?? null);
                  setReceipt(id ?? null);
                  setIds([]);
                  setRemise("0");
                }}
              >
                <input type="hidden" name="id" value={current.id} />
                <div className="grid max-h-80 gap-2 overflow-y-auto">
                  {orders.map((o) => (
                    <label
                      key={o.id}
                      className="flex items-center gap-3 rounded-lg border p-3"
                    >
                      <input
                        className="size-4 accent-primary"
                        type="checkbox"
                        name="order_ids"
                        value={o.id}
                        checked={ids.includes(o.id)}
                        onChange={(e) =>
                          setIds(
                            e.target.checked
                              ? [...ids, o.id]
                              : ids.filter((id) => id !== o.id),
                          )
                        }
                      />
                      <span className="flex-1">
                        <span className="font-medium">
                          {o.table ?? "À emporter"} · #{o.id}
                        </span>
                        <span className="block text-xs text-muted-foreground">
                          Serveur :{" "}
                          {o.server?.name ??
                            o.server?.username ??
                            "Non renseigné"}{" "}
                          · #{o.server_id}
                        </span>
                        <span className="block text-xs text-muted-foreground">
                          Total initial {money(o.total)} · Remise{" "}
                          {money(o.remise ?? 0)}
                          {Number(o.montant_annule ?? 0) > 0 && (
                            <> · Net annulé {money(o.montant_annule ?? 0)}</>
                          )}
                        </span>
                      </span>
                      <strong>{money(o.solde ?? o.total)}</strong>
                    </label>
                  ))}
                </div>
                <div className="grid items-start gap-4 sm:grid-cols-3">
                  <label
                    htmlFor="remise"
                    className="grid content-start gap-1.5"
                  >
                    Remise supplémentaire (FCFA)
                    <Input
                      id="remise"
                      name="remise"
                      type="number"
                      min="0"
                      max={due}
                      step="0.01"
                      value={effectiveDiscount}
                      readOnly={cash.policy?.discounts === false}
                      onChange={(e) => setRemise(e.target.value)}
                      required
                    />
                  </label>
                  <CashPaymentFields
                    key={payable}
                    payable={payable}
                    mode={paymentMode}
                    onModeChange={setPaymentMode}
                    allowedModes={modes}
                    partialPayments={cash.policy?.partial_payments ?? true}
                  />
                </div>
                <p className="font-semibold">
                  Solde sélectionné après remise : {money(payable)}
                </p>
              </OperationForm>
            )}
          </Card>
        </>
      ) : null}
      <section className="grid min-w-0 gap-4">
        <h2 className="text-xl font-semibold">
          {cash.can_manage
            ? "Mes 50 derniers encaissements"
            : "50 derniers encaissements · toutes caisses"}
        </h2>
        <div className="overflow-x-auto rounded-xl border bg-card">
          <table className="w-full min-w-[650px] text-left text-sm">
            <thead className="bg-muted">
              <tr>
                {[
                  "Date",
                  "Caissier",
                  "Commandes",
                  "Mode",
                  "Remise",
                  "Encaissé",
                  "Reçu / rendu",
                  ...(cash.can_manage ? ["Reçu"] : []),
                ].map((h) => (
                  <th className="p-3" key={h}>
                    {h}
                  </th>
                ))}
              </tr>
            </thead>
            <tbody>
              {cash.encaissements.map((e) => (
                <tr key={e.id} className="border-t">
                  <td className="p-3">
                    {e.encaisse_le.replace("T", " ").slice(0, 19)}
                  </td>
                  <td className="p-3">{e.cashier ?? "—"}</td>
                  <td className="p-3">
                    {e.order_ids.map((id) => `#${id}`).join(", ")}
                  </td>
                  <td className="p-3">{paymentModeLabels[e.mode] ?? e.mode}</td>
                  <td className="p-3">{money(e.remise)}</td>
                  <td className="p-3 font-medium">{money(e.montant)}</td>
                  <td className="p-3 text-xs">
                    {e.montant_recu == null ? (
                      "—"
                    ) : (
                      <>
                        <span className="block">
                          Reçu : {money(e.montant_recu)}
                        </span>
                        <span className="block">
                          Rendu : {money(e.monnaie_rendue ?? 0)}
                        </span>
                      </>
                    )}
                  </td>
                  {cash.can_manage && (
                    <td className="p-3">
                      <a
                        className="text-primary underline"
                        href={`/caisse/recu/${e.id}`}
                        target="_blank"
                        rel="noreferrer"
                      >
                        Imprimer
                      </a>
                    </td>
                  )}
                </tr>
              ))}
            </tbody>
          </table>
          {!cash.encaissements.length && (
            <p className="p-5 text-muted-foreground">
              Aucun encaissement enregistré.
            </p>
          )}
        </div>
      </section>
      <CashCorrectionsHistory cash={cash} />
      <section className="grid min-w-0 gap-4">
        <h2 className="text-xl font-semibold">
          {cash.can_manage
            ? "Mes 30 dernières sessions"
            : "30 dernières sessions · toutes caisses"}
        </h2>
        <div className="overflow-x-auto rounded-xl border bg-card">
          <table className="w-full min-w-[600px] text-left text-sm">
            <thead className="bg-muted">
              <tr>
                {[
                  "Session",
                  "Caissier",
                  "Date",
                  "Fond initial",
                  "Attendu",
                  "Compté",
                  "Écart",
                  "Motif d’écart",
                  "État",
                ].map((h) => (
                  <th className="p-3" key={h}>
                    {h}
                  </th>
                ))}
              </tr>
            </thead>
            <tbody>
              {cash.sessions.map((s) => (
                <tr key={s.id} className="border-t">
                  <td className="p-3">#{s.id}</td>
                  <td className="p-3">{s.cashier ?? "—"}</td>
                  <td className="p-3">{s.date_operationnelle}</td>
                  <td className="p-3">{money(s.fond_initial)}</td>
                  <td className="p-3">
                    {s.montant_attendu == null ? "—" : money(s.montant_attendu)}
                  </td>
                  <td className="p-3">
                    {s.montant_compte == null ? "—" : money(s.montant_compte)}
                  </td>
                  <td className="p-3">
                    {s.ecart == null ? "—" : money(s.ecart)}
                  </td>
                  <td className="min-w-40 max-w-72 whitespace-pre-wrap break-words p-3">
                    {s.motif_ecart || "—"}
                  </td>
                  <td className="p-3">
                    {s.cloturee_le ? "Clôturée" : "Ouverte"}
                    {s.cloturee_le && (
                      <div className="pt-1">
                        <a
                          href={`/caisse/rapport/${s.id}`}
                          target="_blank"
                          rel="noreferrer"
                          className="inline-block rounded-md border px-2 py-1 text-xs font-medium hover:bg-muted"
                        >
                          Rapport
                        </a>
                      </div>
                    )}
                    {s.bilan_cloture && (
                      <details className="mt-2">
                        <summary className="cursor-pointer underline">
                          Bilan de clôture
                        </summary>
                        <div className="mt-2 min-w-72">
                          <CashReconciliation balance={s.bilan_cloture} />
                        </div>
                      </details>
                    )}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
          {!cash.sessions.length && (
            <p className="p-5 text-muted-foreground">
              Aucune session enregistrée.
            </p>
          )}
        </div>
      </section>
    </div>
  );
}
