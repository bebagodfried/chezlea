import type { Metadata } from "next";
import { Suspense } from "react";

import { getCatalog } from "@/lib/ordering";
import { TablesClient } from "./tables-client";

export const metadata: Metadata = {
  title: "Passe commande",
};

export default function TablesPage() {
  return (
    <Suspense fallback={<div className="h-[50vh] animate-pulse rounded-3xl bg-white/70" />}>
      <TablesContent />
    </Suspense>
  );
}

async function TablesContent() {
  const { tables } = await getCatalog();
  return <TablesClient initialTables={tables} />;
}
