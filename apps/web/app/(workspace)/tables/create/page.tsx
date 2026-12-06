import { redirect } from "next/navigation";
import { Suspense } from "react";
import { Alert } from "@/components/ui/alert";
import { Card } from "@/components/ui/card";
import { CatalogCreateForm } from "@/components/workspace/catalog-create-form";
import { PageHeading } from "@/components/workspace/page-heading";
import { getSessionUser } from "@/lib/session";
export const metadata = { title: "Nouvelle table" };
export default function Page() {
  return (
    <Suspense fallback={<p>Chargement…</p>}>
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

  return (
    <div className="grid gap-6">
      <PageHeading backHref="/tables">Nouvelle table</PageHeading>
      <Card className="w-full max-w-lg p-6">
        <CatalogCreateForm kind="table" />
      </Card>
    </div>
  );
}
