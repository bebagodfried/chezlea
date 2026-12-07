import { redirect } from "next/navigation";
import { type ReactNode, Suspense } from "react";
import { BrandLoader } from "@/components/brand-loader";
import {
  CashSessionRefresh,
  RequiredCashOpening,
} from "@/components/workspace/cash-opening";
import { WorkspaceFrame } from "@/components/workspace/frame";
import { UnifiedOrderShell } from "@/components/workspace/unified-order-shell";
import { apiFetch } from "@/lib/api";
import type { CashData } from "@/lib/operations";
import { getReplicaOverview } from "@/lib/replica";
import { canManageCash } from "@/lib/roles";
import { getSessionUser } from "@/lib/session";

export default function WorkspaceLayout({ children }: { children: ReactNode }) {
  return (
    <Suspense fallback={<BrandLoader className="min-h-svh" />}>
      <WorkspaceShell>{children}</WorkspaceShell>
    </Suspense>
  );
}

async function WorkspaceShell({ children }: { children: ReactNode }) {
  const session = await getSessionUser();
  if (session.kind === "unauthenticated") redirect("/login");
  if (session.kind === "expired") redirect("/session-expired");
  if (session.kind === "unverified") redirect("/verify-email");
  if (session.kind === "error") return <UnifiedOrderShell />;
  const { user } = session;
  const remote = user.roles.some((role) =>
    ["admin", "superviseur"].includes(role),
  )
    ? await getReplicaOverview(session.token)
    : null;
  const readOnlyReplica =
    remote?.ok === true && remote.data?.mode === "replica";
  const isCashier = canManageCash(user.roles);
  let cashSession: CashData["current"] = null;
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
    cashSession = cash.data.current;
  }
  return (
    <WorkspaceFrame
      name={`${user.firstname} ${user.lastname}`}
      roles={user.roles}
      userId={user.id}
      cashSession={cashSession}
      readOnly={readOnlyReplica}
    >
      {isCashier ? (
        <CashSessionRefresh>{children}</CashSessionRefresh>
      ) : (
        children
      )}
    </WorkspaceFrame>
  );
}
