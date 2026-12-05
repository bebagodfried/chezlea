"use client";
import { useState } from "react";
import { Input } from "@/components/ui/input";
import { NativeSelect } from "@/components/ui/native-select";
import { money, paymentModes } from "@/lib/operations";
export function CashPaymentFields({
  payable,
  mode,
  onModeChange,
  allowedModes,
  partialPayments = true,
}: {
  payable: number;
  mode: string;
  onModeChange: (mode: string) => void;
  allowedModes?: string[];
  partialPayments?: boolean;
}) {
  const [amount, setAmount] = useState(String(payable || ""));
  const [received, setReceived] = useState<string | null>(null);
  const settledAmount = partialPayments ? amount : String(payable || "");
  const tender = received ?? settledAmount;
  const change = Math.max(
    0,
    Math.round((Number(tender) - Number(settledAmount)) * 100) / 100,
  );
  return (
    <div className="grid gap-4 sm:col-span-2">
      <div className="grid gap-4 sm:grid-cols-2">
        <label htmlFor="montant" className="grid gap-2">
          Montant à régler (FCFA)
          <Input
            id="montant"
            name="montant"
            type="number"
            min="0.01"
            max={payable}
            step="0.01"
            value={settledAmount}
            readOnly={!partialPayments}
            onChange={(e) => setAmount(e.target.value)}
            required
          />
        </label>
        <label htmlFor="mode" className="grid gap-2">
          Mode de paiement
          <NativeSelect
            id="mode"
            name="mode"
            value={mode}
            onChange={(e) => onModeChange(e.target.value)}
          >
            {Object.entries(paymentModes)
              .filter(([key]) => !allowedModes || allowedModes.includes(key))
              .map(([key, label]) => (
                <option key={key} value={key}>
                  {label}
                </option>
              ))}
          </NativeSelect>
        </label>
      </div>
      {mode === "especes" && (
        <div className="grid gap-4 rounded-lg border bg-muted/40 p-4 sm:grid-cols-2">
          <label htmlFor="montant-recu" className="grid gap-2">
            Espèces remises par le client (FCFA)
            <Input
              id="montant-recu"
              name="montant_recu"
              type="number"
              min={settledAmount || "0.01"}
              step="0.01"
              max="999999999999.99"
              value={tender}
              onChange={(e) => setReceived(e.target.value)}
              required
            />
          </label>
          <output
            className="grid content-center gap-1"
            htmlFor="montant montant-recu"
            aria-live="polite"
          >
            <span className="text-sm text-muted-foreground">
              Monnaie à rendre
            </span>
            <strong className="text-2xl text-primary">{money(change)}</strong>
            {Number(tender) < Number(settledAmount) && (
              <p className="text-xs text-destructive">
                Le montant reçu est insuffisant.
              </p>
            )}
          </output>
        </div>
      )}
    </div>
  );
}
