import { Suspense } from "react";
import { BrandLoader } from "@/components/brand-loader";
import { Alert } from "@/components/ui/alert";
import { PrintingClient } from "@/components/workspace/printing-client";
import { apiFetch } from "@/lib/api";
import type { NetworkPrinting } from "@/lib/network-printing";
import { getSessionUser } from "@/lib/session";

export const metadata = { title: "Impressions" };
export default function Page() {
  return (
    <Suspense fallback={<BrandLoader />}>
      <Content />
    </Suspense>
  );
}
async function Content() {
  const session = await getSessionUser();
  if (session.kind !== "authenticated")
    return <Alert message="Reconnectez-vous pour consulter les impressions." />;
  const result = await apiFetch<NetworkPrinting>("/printing", {
    token: session.token,
  });
  if (!result.ok || !result.data)
    return (
      <Alert
        variant="error"
        message={
          result.status === 403
            ? "Vous n’avez pas accès aux impressions."
            : "Impossible de charger les impressions."
        }
      />
    );
  return <PrintingClient data={result.data} userId={session.user.id} />;
}
