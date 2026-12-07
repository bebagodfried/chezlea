"use client";

import { useEffect, useState } from "react";
import { CreateOrderClient } from "@/app/(workspace)/orders/create/create-order-client";
import { OrdersClient } from "@/app/(workspace)/orders/orders-client";
import { BrandLoader } from "@/components/brand-loader";
import { Alert } from "@/components/ui/alert";
import { readOrdersCache } from "@/lib/client-order-store";
import type { OfflineSnapshot } from "../../public/offline/store.mjs";
import { createOfflineStore } from "../../public/offline/store.mjs";
import { WorkspaceFrame } from "./frame";

// Anonymous cached application shell. It mounts the very same screens as the
// authenticated routes; identity and data are restored only on the device.
export function UnifiedOrderShell() {
  const [snapshot, setSnapshot] = useState<OfflineSnapshot | null>();
  const [path, setPath] = useState("");
  useEffect(() => {
    const changed = () => {
      try {
        const profile = createOfflineStore(localStorage).profile();
        setSnapshot((current) =>
          current?.user.id === profile?.id ? current : null,
        );
      } catch {
        setSnapshot(null);
      }
    };
    try {
      const store = createOfflineStore(localStorage),
        profile = store.profile();
      setSnapshot(profile ? store.snapshot(profile.id) : null);
      setPath(window.location.pathname);
    } catch {
      setSnapshot(null);
    }
    window.addEventListener("storage", changed);
    return () => window.removeEventListener("storage", changed);
  }, []);
  if (snapshot === undefined) return <BrandLoader className="min-h-svh" />;
  if (!snapshot)
    return (
      <div className="p-6">
        <Alert message="Connectez-vous une première fois avec le serveur disponible pour préparer cet appareil." />
        <a href="/login" className="mt-4 inline-block text-primary underline">
          Se connecter
        </a>
      </div>
    );
  const complementId = path.match(
    /^\/orders\/([1-9][0-9]*)\/complement\/?$/,
  )?.[1];
  const complement = complementId
    ? readOrdersCache(snapshot.user.id).find(
        (order) => order.id === Number(complementId),
      )
    : undefined;
  const create = path === "/orders/create" || Boolean(complement);
  return (
    <WorkspaceFrame
      name={snapshot.user.name}
      roles={["serveur"]}
      userId={snapshot.user.id}
    >
      {complementId && !complement ? (
        <Alert message="Cette commande n’est pas disponible sur cet appareil. Retrouvez-la après reconnexion." />
      ) : create ? (
        <CreateOrderClient
          userId={snapshot.user.id}
          {...snapshot.catalog}
          complement={complement}
        />
      ) : (
        <OrdersClient
          userId={snapshot.user.id}
          initialOrders={null}
          canCreate
          canServe
          canCollect={false}
        />
      )}
    </WorkspaceFrame>
  );
}
