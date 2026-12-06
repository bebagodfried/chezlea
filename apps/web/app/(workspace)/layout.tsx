import Image from "next/image";
import Link from "next/link";
import { redirect } from "next/navigation";
import { type ReactNode, Suspense } from "react";
import {
  CashSessionRefresh,
  RequiredCashOpening,
} from "@/components/workspace/cash-opening";
import { HeaderActions } from "@/components/workspace/header-actions";
import { WorkspaceNavigation } from "@/components/workspace/navigation";
import { apiFetch } from "@/lib/api";
import type { CashData } from "@/lib/operations";
import { canManageCash } from "@/lib/roles";
import { getSessionUser } from "@/lib/session";

export default function WorkspaceLayout({ children }: { children: ReactNode }) {
  return (
    <Suspense
      fallback={
        <div
          className="p-6 text-sm text-muted-foreground h-full w-full flex items-center justify-center absolute z-50 animate-pulse"
          aria-live="polite"
        >
          <Image
            src="/images/brand-logo-2x.png"
            alt="Chez Léa"
            width={56}
            height={56}
            className="size-14 object-contain"
            priority
          />
        </div>
      }
    >
      <WorkspaceShell>{children}</WorkspaceShell>
    </Suspense>
  );
}

async function WorkspaceShell({ children }: { children: ReactNode }) {
  const session = await getSessionUser();
  if (session.kind === "unauthenticated") redirect("/login");
  if (session.kind === "expired") redirect("/session-expired");
  if (session.kind === "unverified") redirect("/verify-email");
  if (session.kind === "error")
    return (
      <div role="alert" className="p-6 text-red-600">
        {session.message}
      </div>
    );
  const { user } = session;
  const isCashier = canManageCash(user.roles);
  if (isCashier) {
    const cash = await apiFetch<CashData>("/caisse", { token: session.token });
    if (!cash.ok || !cash.data || !cash.data.current)
      return (
        <div className="min-h-svh bg-zinc-50">
          <RequiredCashOpening
            today={cash.ok ? cash.data?.today : undefined}
            error={
              !cash.ok
                ? "Impossible de vérifier votre caisse. Réessayez pour continuer."
                : undefined
            }
          />
        </div>
      );
  }
  return (
    <div className="min-h-svh bg-zinc-50 font-sans text-sm text-foreground print:bg-white">
      <header className="flex h-24 items-center justify-between gap-4 px-4 sm:px-6 lg:px-12 print:hidden">
        <Link
          href={
            user.roles.includes("cuisine") && !user.roles.includes("admin")
              ? "/kitchen"
              : "/dashboard"
          }
          aria-label="Accueil Chez Léa"
        >
          <Image
            src="/images/brand-logo-2x.png"
            alt="Chez Léa"
            width={56}
            height={56}
            className="size-14 object-contain"
            priority
          />
        </Link>
        <HeaderActions name={`${user.firstname} ${user.lastname}`} />
      </header>
      <main className="mx-auto w-full max-w-[1920px] px-4 pt-6 pb-28 sm:px-6 lg:px-12 print:p-0">
        {isCashier ? (
          <CashSessionRefresh>{children}</CashSessionRefresh>
        ) : (
          children
        )}
      </main>
      <WorkspaceNavigation roles={user.roles} />
    </div>
  );
}
