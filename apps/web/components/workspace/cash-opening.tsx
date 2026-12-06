"use client";
import { usePathname, useRouter } from "next/navigation";
import { type ReactNode, useEffect, useRef } from "react";
import { logoutAction } from "@/app/actions/auth";
import { Button } from "@/components/ui/button";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogTitle,
} from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { OperationForm } from "./operation-form";
export function CashOpeningForm({
  today,
  onSuccess,
}: {
  today: string;
  onSuccess?: () => void;
}) {
  return (
    <OperationForm kind="open" label="Ouvrir la caisse" onSuccess={onSuccess}>
      <label htmlFor="opening-date" className="grid gap-2">
        Date opérationnelle
        <Input
          id="opening-date"
          name="date_operationnelle"
          type="date"
          required
          defaultValue={today}
        />
      </label>
      <label htmlFor="opening-fund" className="grid gap-2">
        Fond initial (FCFA)
        <Input
          id="opening-fund"
          name="fond_initial"
          type="number"
          min="0"
          step="0.01"
          defaultValue="0"
          required
        />
      </label>
    </OperationForm>
  );
}
export function RequiredCashOpening({
  today,
  error,
}: {
  today?: string;
  error?: string;
}) {
  const router = useRouter();
  return (
    <Dialog
      open
      disablePointerDismissal
      onOpenChange={(_open, details) => details.cancel()}
    >
      <DialogContent showCloseButton={false}>
        <DialogTitle>Ouvrir votre caisse</DialogTitle>
        <DialogDescription>
          Avant de commencer votre service, ouvrez une caisse. Cette étape est
          obligatoire pour accéder aux fonctionnalités.
        </DialogDescription>
        {error || !today ? (
          <div role="alert" className="grid gap-3">
            <p>{error ?? "Impossible de vérifier la caisse."}</p>
            <Button variant="outline" onClick={() => router.refresh()}>
              Réessayer
            </Button>
          </div>
        ) : (
          <CashOpeningForm
            today={today}
            onSuccess={() => router.replace("/caisse")}
          />
        )}
        <form action={logoutAction}>
          <Button type="submit" variant="ghost" className="w-full">
            Se déconnecter
          </Button>
        </form>
      </DialogContent>
    </Dialog>
  );
}
export function CashSessionRefresh({ children }: { children: ReactNode }) {
  const router = useRouter();
  const pathname = usePathname();
  const previous = useRef(pathname);
  useEffect(() => {
    if (previous.current !== pathname) {
      previous.current = pathname;
      router.refresh();
    }
  }, [pathname, router]);
  useEffect(() => {
    const refresh = () => router.refresh();
    window.addEventListener("focus", refresh);
    return () => window.removeEventListener("focus", refresh);
  }, [router]);
  return children;
}
