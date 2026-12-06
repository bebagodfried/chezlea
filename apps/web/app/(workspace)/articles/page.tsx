import { Suspense } from "react";
import { BrandLoader } from "@/components/brand-loader";
import { CatalogClient } from "@/components/workspace/catalog-client";
import { getCatalog } from "@/lib/ordering";
import { getSessionUser } from "@/lib/session";
export const metadata = { title: "Gestion des articles" };
export default function ArticlesPage() {
  return (
    <Suspense fallback={<BrandLoader />}>
      <Content />
    </Suspense>
  );
}
async function Content() {
  const [{ articles, families }, session] = await Promise.all([
    getCatalog(),
    getSessionUser(),
  ]);
  return (
    <CatalogClient
      articles={articles}
      families={families}
      canManageFamilies={
        session.kind === "authenticated" &&
        session.user.roles.includes("admin") &&
        !session.user.roles.includes("superviseur")
      }
    />
  );
}
