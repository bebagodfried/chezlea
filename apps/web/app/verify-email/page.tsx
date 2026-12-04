import type { Metadata } from "next";
import { redirect } from "next/navigation";
import { Suspense } from "react";

import { Brand } from "@/components/brand";
import { Alert } from "@/components/ui/alert";
import { Card } from "@/components/ui/card";
import { getEmailOtpToken, getSessionUser } from "@/lib/session";

import { VerifyEmailForm } from "./verify-email-form";

export const metadata: Metadata = {
  title: "Vérifier l'e-mail",
};

export default function VerifyEmailPage() {
  return (
    <div className="flex min-h-svh flex-col items-center justify-center bg-muted/30 px-4 py-10">
      <div className="flex w-full max-w-md flex-col gap-6">
        <Brand className="self-center" />
        <Card className="px-6 py-2 sm:px-8">
          <Suspense fallback={<VerifyEmailSkeleton />}>
            <VerifyEmailContent />
          </Suspense>
        </Card>
        <p className="text-center text-xs text-muted-foreground">
          Votre adresse e-mail doit être vérifiée avant de pouvoir utiliser le
          tableau de bord.
        </p>
      </div>
    </div>
  );
}

async function VerifyEmailContent() {
  const session = await getSessionUser();

  if (session.kind === "authenticated") {
    redirect("/dashboard");
  }

  if (session.kind === "unauthenticated") {
    redirect("/login");
  }

  if (session.kind === "expired") {
    redirect("/session-expired");
  }

  if (session.kind === "error") {
    return <Alert variant="error" message={session.message} />;
  }

  const otpToken = await getEmailOtpToken();

  return <VerifyEmailForm otpSent={Boolean(otpToken)} />;
}

function VerifyEmailSkeleton() {
  return (
    <div className="grid gap-4 py-4">
      <div className="size-10 animate-pulse rounded-lg bg-muted" />
      <div className="h-6 w-48 animate-pulse rounded bg-muted" />
      <div className="h-4 w-full animate-pulse rounded bg-muted" />
      <div className="h-9 w-full animate-pulse rounded-lg bg-muted" />
    </div>
  );
}
