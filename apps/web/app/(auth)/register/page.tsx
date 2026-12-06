import type { Metadata } from "next";
import { redirect } from "next/navigation";
import { Suspense } from "react";
import { Alert } from "@/components/ui/alert";
import { apiFetch } from "@/lib/api";
import { getSessionUser } from "@/lib/session";
import type { Role } from "@/lib/types";

import { RegisterForm } from "./register-form";

export const metadata: Metadata = {
  title: "Créer un utilisateur",
};

export default function RegisterPage() {
  return (
    <Suspense fallback={<RegisterSkeleton />}>
      <RegisterContent />
    </Suspense>
  );
}

async function RegisterContent() {
  const session = await getSessionUser();

  if (session.kind === "unauthenticated") {
    redirect("/login");
  }

  if (session.kind === "expired") {
    redirect("/session-expired");
  }

  if (session.kind === "unverified") {
    redirect("/verify-email");
  }

  if (session.kind === "error") {
    return <Alert variant="error" message={session.message} />;
  }

  if (
    !(
      session.user.roles.includes("admin") &&
      !session.user.roles.includes("superviseur")
    )
  ) {
    redirect("/dashboard");
  }

  const rolesResult = await apiFetch<Role[]>("/roles", {
    token: session.token,
  });

  if (!rolesResult.ok || !rolesResult.data) {
    return (
      <Alert
        variant="error"
        message={rolesResult.message ?? "Impossible de charger les rôles."}
      />
    );
  }

  return <RegisterForm roles={rolesResult.data} />;
}

function RegisterSkeleton() {
  return (
    <div className="grid gap-4">
      <div className="size-10 animate-pulse rounded-lg bg-muted" />
      <div className="h-7 w-40 animate-pulse rounded bg-muted" />
      <div className="h-4 w-full animate-pulse rounded bg-muted" />
      <div className="h-11 w-full animate-pulse rounded-xl bg-muted" />
      <div className="h-11 w-full animate-pulse rounded-xl bg-muted" />
    </div>
  );
}
