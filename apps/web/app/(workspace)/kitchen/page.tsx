import { Suspense } from "react";
import { BrandLoader } from "@/components/brand-loader";
import { Alert } from "@/components/ui/alert";
import { KitchenClient } from "@/components/workspace/kitchen-client";
import { getSessionUser } from "@/lib/session";

export const metadata = { title: "Cuisine" };
export default function KitchenPage() {
  return (
    <Suspense fallback={<BrandLoader />}>
      <Content />
    </Suspense>
  );
}
async function Content() {
  const session = await getSessionUser();
  if (session.kind !== "authenticated")
    return (
      <Alert
        variant="error"
        message="Reconnectez-vous pour consulter la cuisine."
      />
    );
  if (!session.user.roles.some((role) => ["admin", "cuisine"].includes(role)))
    return (
      <Alert
        variant="error"
        message="L’accès à la cuisine est réservé aux comptes habilités."
      />
    );
  return <KitchenClient key={session.user.id} />;
}
