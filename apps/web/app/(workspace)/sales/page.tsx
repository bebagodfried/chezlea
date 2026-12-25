import { Suspense } from "react";
import { BrandLoader } from "@/components/brand-loader";
import { Alert } from "@/components/ui/alert";
import { ReplicaOverviewPanel } from "@/components/workspace/replica-overview";
import { SalesClient } from "@/components/workspace/sales-client";
import { apiFetch } from "@/lib/api";
import { getReplicaOverview } from "@/lib/replica";
import { type SalesReport, salesQueryKeys } from "@/lib/sales";
import { getAccessToken, getSessionUser } from "@/lib/session";
export const metadata = { title: "Rapports des ventes" };
type Props = {
  searchParams: Promise<Record<string, string | string[] | undefined>>;
};
export default function SalesPage({ searchParams }: Props) {
  return (
    <Suspense fallback={<BrandLoader />}>
      <Content searchParams={searchParams} />
    </Suspense>
  );
}
async function Content({ searchParams }: Props) {
  const params = await searchParams;
  const token = await getAccessToken();
  const [remote, session] = await Promise.all([getReplicaOverview(token), getSessionUser()]);
  const user = session.kind === "authenticated" ? session.user : null;
  const cashierOnly = !!user?.roles?.includes("caissier") && !user?.roles?.includes("admin") && !user?.roles?.includes("superviseur");
  if (remote.ok && remote.data?.mode === "replica")
    return <ReplicaOverviewPanel data={remote.data} section="sales" />;
  const query: Record<string, string> = {};
  for (const key of [...salesQueryKeys, "view"]) {
    const value = params[key];
    if (typeof value === "string" && value) query[key] = value;
  }
  if (cashierOnly && user) {
    delete query.server_id;
    query.cashier_id = String(user.id);
  }
  const apiQuery = new URLSearchParams();
  for (const key of salesQueryKeys)
    if (query[key]) apiQuery.set(key, query[key]);
  const result = await apiFetch<SalesReport>(`/reports/sales?${apiQuery}`, {
    token,
  });
  if (result.status === 401)
    return (
      <Alert
        variant="error"
        message="Votre session a expiré. Reconnectez-vous pour consulter les rapports."
      />
    );
  const error = result.ok
    ? undefined
    : result.status === 403
      ? "L’accès aux rapports est réservé aux administrateurs, superviseurs et caissiers."
      : result.status === 422
        ? "Filtres invalides : vérifiez les dates (366 jours maximum) le serveur et le type sélectionnés."
        : "Impossible de charger les rapports. Vérifiez la connexion à l’API et réessayez.";
  return (
    <SalesClient
      key={new URLSearchParams(query).toString()}
      report={result.ok ? result.data : null}
      query={query}
      error={error}
      lockedServerName={cashierOnly ? (user?.username ?? "Moi") : null}
    />
  );
}
