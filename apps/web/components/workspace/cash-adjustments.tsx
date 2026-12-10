"use client";

import { type ReactElement, useState } from "react";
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
import { NativeSelect } from "@/components/ui/native-select";
import { CashOpeningForm } from "@/components/workspace/cash-opening";
import { OperationForm } from "@/components/workspace/operation-form";
import {
  type CashBalance,
  type CashData,
  money,
  paymentModeLabels,
  paymentModes,
} from "@/lib/operations";

export function OptionalCashSession({ today }: { today: string }) {
  const [open, setOpen] = useState(false);
  return (
    <Dialog open={open} onOpenChange={setOpen}>
      <DialogTrigger render={<Button variant="outline" />}>
        Démarrer ma session
      </DialogTrigger>
      <DialogContent>
        <DialogTitle>Session de caisse</DialogTitle>
        <DialogDescription>
          Ouvrez votre propre session pour encaisser, rembourser ou enregistrer
          une sortie d’espèces.
        </DialogDescription>
        <CashOpeningForm today={today} onSuccess={() => setOpen(false)} />
      </DialogContent>
    </Dialog>
  );
}
export function CashReconciliation({ balance }: { balance: CashBalance }) {
  return (
    <div className="grid gap-3 rounded-xl border bg-card p-4">
      <h2 className="font-semibold">Rapprochement des espèces</h2>
      <dl className="grid grid-cols-2 gap-3 text-sm md:grid-cols-5">
        {[
          ["Fond initial", balance.fond_initial],
          ["+ Encaissements", balance.encaissements_especes],
          ["− Remboursements", balance.remboursements_especes],
          ["− Sorties", balance.decaissements],
          ["= Espèces attendues", balance.attendu],
        ].map(([label, amount]) => (
          <div key={label}>
            <dt className="text-xs text-muted-foreground">{label}</dt>
            <dd className="font-semibold">{money(amount)}</dd>
          </div>
        ))}
      </dl>
      <details className="text-sm">
        <summary className="cursor-pointer text-muted-foreground">
          Détail par mode de règlement
        </summary>
        <div className="mt-3 grid gap-2">
          {Object.entries(balance.modes).map(([mode, row]) => (
            <p key={mode}>
              {paymentModeLabels[mode] ?? mode} : {money(row.encaissements)}{" "}
              encaissés − {money(row.remboursements)} remboursés ={" "}
              {money(row.net)}
            </p>
          ))}
        </div>
      </details>
    </div>
  );
}
export function CashOutflow({
  session,
  trigger,
}: {
  session: NonNullable<CashData["current"]>;
  trigger: ReactElement;
}) {
  const [open, setOpen] = useState(false);
  const [notice, setNotice] = useState(false);
  const current = session;
  return (
    <Dialog
      open={open}
      onOpenChange={(value) => {
        setOpen(value);
        if (value) setNotice(false);
      }}
    >
      <DialogTrigger render={trigger} />
      <DialogContent>
        <DialogTitle>Sortie d’espèces</DialogTitle>
        <DialogDescription>
          Cette opération diminue les espèces attendues dans votre caisse. Pour
          rendre un paiement à un client, utilisez le remboursement rattaché à
          sa commande.
        </DialogDescription>
        {notice ? (
          <>
            <Alert
              variant="success"
              message="Sortie d’espèces enregistrée dans votre session."
            />
            <Button onClick={() => setOpen(false)}>Fermer</Button>
          </>
        ) : (
          <OperationForm
            kind="outflow"
            label="Confirmer la sortie"
            onSuccess={() => {
              setNotice(true);
            }}
          >
            <input type="hidden" name="id" value={current.id} />
            <label htmlFor="outflow-amount" className="grid gap-2">
              Montant (FCFA)
              <Input
                id="outflow-amount"
                name="montant"
                type="number"
                step="0.01"
                min="0.01"
                max={current.attendu ?? "0"}
                required
              />
            </label>
            <label htmlFor="outflow-category" className="grid gap-2">
              Catégorie
              <NativeSelect id="outflow-category" name="categorie">
                <option value="achat">Achat / dépense</option>
                <option value="transport">Transport</option>
                <option value="retrait">Retrait / dépôt au coffre</option>
                <option value="autre">Autre</option>
              </NativeSelect>
            </label>
            <label htmlFor="outflow-reason" className="grid gap-2">
              Motif
              <Input
                id="outflow-reason"
                name="motif"
                minLength={3}
                maxLength={1000}
                required
              />
            </label>
            <label htmlFor="outflow-reference" className="grid gap-2">
              Référence du justificatif (facultative)
              <Input id="outflow-reference" name="reference" maxLength={100} />
            </label>
          </OperationForm>
        )}
      </DialogContent>
    </Dialog>
  );
}
export function CashPolicyDialog({ cash }: { cash: CashData }) {
  const [open, setOpen] = useState(false);
  const [notice, setNotice] = useState(false);
  if (!cash.can_configure || !cash.policy) return null;
  const policy = cash.policy;
  return (
    <div className="grid gap-3">
      <Dialog open={open} onOpenChange={setOpen}>
        <DialogTrigger render={<Button variant="outline" />}>
          Configuration des règlements
        </DialogTrigger>
        <DialogContent>
          <DialogTitle>Configuration de la caisse</DialogTitle>
          <DialogDescription>
            Ces règles s’appliquent aux nouveaux encaissements. Les paiements
            existants et leurs remboursements restent conservés.
          </DialogDescription>
          <OperationForm
            kind="cash-policy"
            label="Enregistrer les règles"
            onSuccess={() => {
              setOpen(false);
              setNotice(true);
            }}
          >
            <fieldset className="grid gap-3">
              <legend className="mb-3 font-medium">
                Modes de règlement actifs
              </legend>
              {Object.entries(paymentModes).map(([mode, label]) => (
                <label className="flex items-center gap-2" key={mode}>
                  <input
                    type="checkbox"
                    name={`mode_${mode}`}
                    value="1"
                    defaultChecked={policy.modes[mode]}
                    className="size-4 accent-primary"
                  />
                  {label}
                </label>
              ))}
            </fieldset>
            <label className="flex items-center gap-2">
              <input
                type="checkbox"
                name="partial_payments"
                value="1"
                defaultChecked={policy.partial_payments}
                className="size-4 accent-primary"
              />
              Autoriser les paiements partiels
            </label>
            <label className="flex items-center gap-2">
              <input
                type="checkbox"
                name="discounts"
                value="1"
                defaultChecked={policy.discounts}
                className="size-4 accent-primary"
              />
              Autoriser les remises en caisse
            </label>
          </OperationForm>
        </DialogContent>
      </Dialog>
      {notice && (
        <Alert variant="success" message="Règles de règlement enregistrées." />
      )}
    </div>
  );
}
export function CashCorrectionsHistory({ cash }: { cash: CashData }) {
  return (
    <div className="grid items-start gap-5 xl:grid-cols-2">
      <Card className="gap-4 p-5">
        <h2 className="text-lg font-semibold">Mes derniers remboursements</h2>
        {!cash.remboursements?.length && (
          <p className="text-muted-foreground">
            Aucun remboursement enregistré.
          </p>
        )}
        <div className="grid max-h-96 gap-3 overflow-y-auto">
          {cash.remboursements?.map((row) => (
            <div key={row.id} className="rounded-lg border p-3 text-sm">
              <p className="font-medium">
                #{row.id} · Commande #{row.order_id} · {money(row.montant)} ·{" "}
                {paymentModeLabels[row.mode] ?? row.mode}
              </p>
              <p className="my-1 whitespace-pre-wrap break-words">
                {row.motif}
              </p>
              <p className="text-xs text-muted-foreground">
                {row.encaisse_le.slice(0, 19).replace("T", " ")} · Paiement #
                {row.paiement_id} · Session #{row.session_caisse_id}
              </p>
            </div>
          ))}
        </div>
      </Card>
      <Card className="gap-4 p-5">
        <h2 className="text-lg font-semibold">
          Mes dernières sorties d’espèces
        </h2>
        {!cash.decaissements?.length && (
          <p className="text-muted-foreground">Aucune sortie enregistrée.</p>
        )}
        <div className="grid max-h-96 gap-3 overflow-y-auto">
          {cash.decaissements?.map((row) => (
            <div key={row.id} className="rounded-lg border p-3 text-sm">
              <p className="font-medium">
                #{row.id} · {money(row.montant)} · {row.categorie}
              </p>
              <p className="my-1 whitespace-pre-wrap break-words">
                {row.motif}
              </p>
              {row.reference && <p>Justificatif : {row.reference}</p>}
              <p className="text-xs text-muted-foreground">
                {row.survenu_le.slice(0, 19).replace("T", " ")} · Session #
                {row.session_caisse_id}
              </p>
            </div>
          ))}
        </div>
      </Card>
    </div>
  );
}
