import { Suspense } from "react";
import { BrandLoader } from "@/components/brand-loader";
import { Alert } from "@/components/ui/alert";
import { apiFetch } from "@/lib/api";
import { getCatalog, type Order } from "@/lib/ordering";
import { canCreateOrders } from "@/lib/roles";
import { getSessionUser } from "@/lib/session";
import { CreateOrderClient } from "../../create/create-order-client";

export const metadata = { title: "Compléter une commande" };
export default function ComplementPage({
  params,
}: {
  params: Promise<{ id: string }>;
}) {
  return (
    <Suspense fallback={<BrandLoader />}>
      <Content params={params} />
    </Suspense>
  );
}
async function Content({ params }: { params: Promise<{ id: string }> }) {
  const { id } = await params;
  const session = await getSessionUser();
  if (session.kind !== "authenticated")
    return (
      <Alert
        variant="error"
        message="Reconnectez-vous pour compléter la commande."
      />
    );
  if (!/^\d+$/.test(id) || !canCreateOrders(session.user.roles))
    return (
      <Alert
        variant="error"
        message="Votre compte ne peut pas compléter cette commande."
      />
    );
  const order = await apiFetch<Order>(`/orders/${id}`, {
    token: session.token,
  });
  if (!order.ok || !order.data)
    return (
      <Alert variant="error" message="Commande indisponible ou accès refusé." />
    );
  if (order.data.status !== "pending")
    return (
      <Alert
        variant="error"
        message="Cette commande est terminée. Créez une nouvelle commande."
      />
    );
  const catalog = await getCatalog(true);
  return (
    <CreateOrderClient
      key={`${session.user.id}-${id}`}
      userId={session.user.id}
      complement={order.data}
      {...catalog}
    />
  );
}
