import type { Metadata } from "next";
import { Suspense } from "react";

import { listOrders } from "@/lib/ordering";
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
  const orders = await listOrders();
  return <OrdersClient initialOrders={orders} />;
}
