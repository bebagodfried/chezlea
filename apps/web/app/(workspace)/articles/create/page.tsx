import { redirect } from "next/navigation";
import { Suspense } from "react";
import { BrandLoader } from "@/components/brand-loader";
import { Alert } from "@/components/ui/alert";
import { Card } from "@/components/ui/card";
import { CatalogCreateForm } from "@/components/workspace/catalog-create-form";
import { PageHeading } from "@/components/workspace/page-heading";
import { apiFetch } from "@/lib/api";
import type { Family } from "@/lib/ordering";
import { getSessionUser } from "@/lib/session";
export const metadata = { title: "Nouvel article" };
export default function Page() {
  return (
    <Suspense fallback={<BrandLoader />}>
      <Content />
    </Suspense>
  );
}
async function Content() {
  const session = await getSessionUser();
  if (session.kind !== "authenticated") redirect("/login");
  if (
    !(
      session.user.roles.includes("admin") &&
      !session.user.roles.includes("superviseur")
    )
  )
    return (
      <Alert variant="error" message="Création réservée aux administrateurs." />
    );
  const families = await apiFetch<Family[]>("/families", {
    token: session.token,
  });
  if (!families.ok || !families.data?.length)
    return (
      <Alert
        variant="error"
        message="Aucune famille disponible. Vérifiez le catalogue avant de créer un article."
      />
    );
  return (
    <div className="grid gap-6">
      <PageHeading backHref="/articles">Nouvel article</PageHeading>
      <Card className="w-full max-w-lg p-6">
        <CatalogCreateForm kind="article" families={families.data} />
      </Card>
    </div>
  );
}
