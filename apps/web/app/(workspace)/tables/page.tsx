import type { Metadata } from "next";
import { redirect } from "next/navigation";
import { Suspense } from "react";
import { BrandLoader } from "@/components/brand-loader";
import { getCatalog } from "@/lib/ordering";
import { canCreateOrders, getHomePath } from "@/lib/roles";
import { getSessionUser } from "@/lib/session";
import { TablesClient } from "./tables-client";

export const metadata: Metadata = {
  title: "Gestion des tables",
};

export default function TablesPage() {
  return (
    <Suspense fallback={<BrandLoader />}>
      <TablesContent />
    </Suspense>
  );
}

async function TablesContent() {
  const [{ tables }, session] = await Promise.all([
    getCatalog(),
    getSessionUser(),
  ]);
  if (
    session.kind === "authenticated" &&
    !session.user.roles.some((role) => ["admin", "serveur"].includes(role))
  )
    redirect(getHomePath(session.user.roles));
  return (
    <TablesClient
      initialTables={tables}
      canCreateOrder={
        session.kind === "authenticated" && canCreateOrders(session.user.roles)
      }
      canManage={
        session.kind === "authenticated" &&
        session.user.roles.includes("admin") &&
        !session.user.roles.includes("superviseur")
      }
    />
  );
}
