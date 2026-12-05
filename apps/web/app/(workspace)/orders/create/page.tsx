import type { Metadata } from "next";
import { redirect } from "next/navigation";
import { Suspense } from "react";
import { Alert } from "@/components/ui/alert";
import { getCatalog } from "@/lib/ordering";
import { getSessionUser } from "@/lib/session";
import { CreateOrderClient } from "./create-order-client";

export const metadata: Metadata = {
  title: "Passe commande",
};

export default function CreateOrderPage() {
  return (
    <Suspense
      fallback={
        <div className="h-[60vh] animate-pulse rounded-3xl bg-white/70" />
      }
    >
      <CreateOrderContent />
    </Suspense>
  );
}

async function CreateOrderContent() {
  const session = await getSessionUser();
  if (session.kind === "unauthenticated") redirect("/login");
  if (session.kind === "expired") redirect("/session-expired");
  if (session.kind === "unverified") redirect("/verify-email");
  if (session.kind === "error")
    return <Alert variant="error" message={session.message} />;
  if (
    !session.user.roles.some((role) =>
      ["admin", "caissier", "serveur"].includes(role),
    )
  )
    return (
      <Alert
        variant="error"
        message="Votre compte ne peut pas créer de commande."
      />
    );
  const { families, articles, tables } = await getCatalog(true);
  return (
    <CreateOrderClient
      key={session.user.id}
      userId={session.user.id}
      families={families}
      articles={articles}
      tables={tables}
    />
  );
}
