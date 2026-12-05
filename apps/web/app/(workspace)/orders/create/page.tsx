import type { Metadata } from "next";
import { Suspense } from "react";

import { getCatalog } from "@/lib/ordering";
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
  const { families, articles, tables } = await getCatalog();
  return (
    <CreateOrderClient
      families={families}
      articles={articles}
      tables={tables}
    />
  );
}
