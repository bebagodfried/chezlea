import type { Metadata } from "next";
import { Suspense } from "react";
import { Alert } from "@/components/ui/alert";
import { apiFetch } from "@/lib/api";
import type { Order } from "@/lib/ordering";
import { canCreateOrders, canManageCash } from "@/lib/roles";
import { getSessionUser } from "@/lib/session";
import { OrdersClient } from "./orders-client";

export const metadata: Metadata = {
  title: "Gestion des commandes",
};

export default function OrdersPage() {
  return (
    <Suspense
      fallback={
        <div className="h-[50vh] animate-pulse rounded-3xl bg-white/70" />
      }
    >
      <OrdersContent />
    </Suspense>
  );
}

async function OrdersContent() {
  const session = await getSessionUser();
  if (session.kind !== "authenticated")
    return (
      <Alert
        variant="error"
        message="Reconnectez-vous pour consulter les commandes."
      />
    );
  const result = await apiFetch<Order[]>("/orders", { token: session.token });
  if (result.status === 401 || result.status === 403)
    return (
      <Alert
        variant="error"
        message="Votre compte ne peut pas consulter ces commandes."
      />
    );
  const canCollect = canManageCash(session.user.roles);
  const canCreate = canCreateOrders(session.user.roles);
  return (
    <OrdersClient
      key={session.user.id}
      userId={session.user.id}
      initialOrders={result.ok ? (result.data ?? []) : null}
      canCollect={canCollect}
      canServe={
        !session.user.roles.includes("superviseur") &&
        session.user.roles.some((role) => ["admin", "serveur"].includes(role))
      }
      canCreate={canCreate}
    />
  );
}
