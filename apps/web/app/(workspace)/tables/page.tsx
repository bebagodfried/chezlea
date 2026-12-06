import type { Metadata } from "next";
import { Suspense } from "react";
import { getCatalog } from "@/lib/ordering";
import { canCreateOrders } from "@/lib/roles";
import { getSessionUser } from "@/lib/session";
import { TablesClient } from "./tables-client";

export const metadata: Metadata = {
  title: "Gestion des tables",
};

export default function TablesPage() {
  return (
    <Suspense
      fallback={
        <div className="h-[50vh] animate-pulse rounded-3xl bg-white/70" />
      }
    >
      <TablesContent />
    </Suspense>
  );
}

async function TablesContent() {
  const [{ tables }, session] = await Promise.all([
    getCatalog(),
    getSessionUser(),
  ]);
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
