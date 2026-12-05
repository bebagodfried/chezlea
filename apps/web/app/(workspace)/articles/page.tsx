import { Suspense } from "react";
import { CatalogClient } from "@/components/workspace/catalog-client";
import { getCatalog } from "@/lib/ordering";
export const metadata = { title: "Gestion des articles" };
export default function ArticlesPage() {
  return (
    <Suspense fallback={<p>Chargement des articles…</p>}>
      <Content />
    </Suspense>
  );
}
async function Content() {
  const { articles, families } = await getCatalog();
  return <CatalogClient articles={articles} families={families} />;
}
