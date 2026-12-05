import { Suspense } from "react";
import { CatalogClient } from "@/components/workspace/catalog-client";
import { getPersonnel } from "@/lib/workspace";
export const metadata = { title: "Gestion du personnel" };
export default function UsersPage() {
  return (
    <Suspense fallback={<p>Chargement du personnel…</p>}>
      <Content />
    </Suspense>
  );
}
async function Content() {
  const { users, available, message } = await getPersonnel();
  return (
    <CatalogClient users={users} message={available ? undefined : message} />
  );
}
