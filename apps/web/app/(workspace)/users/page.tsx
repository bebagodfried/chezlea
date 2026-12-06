import { Suspense } from "react";
import { BrandLoader } from "@/components/brand-loader";
import { CatalogClient } from "@/components/workspace/catalog-client";
import { apiFetch } from "@/lib/api";
import { getSessionUser } from "@/lib/session";
import type { Role } from "@/lib/types";
import { getPersonnel } from "@/lib/workspace";
export const metadata = { title: "Gestion du personnel" };
export default function UsersPage() {
  return (
    <Suspense fallback={<BrandLoader />}>
      <Content />
    </Suspense>
  );
}
async function Content() {
  const [{ users, available, message }, session] = await Promise.all([
    getPersonnel(),
    getSessionUser(),
  ]);
  const roles =
    session.kind === "authenticated" && session.user.roles.includes("admin")
      ? await apiFetch<Role[]>("/roles", { token: session.token })
      : null;
  return (
    <CatalogClient
      availableRoles={
        roles?.ok ? (roles.data ?? []).map((role) => role.name) : []
      }
      currentUserId={
        session.kind === "authenticated" ? session.user.id : undefined
      }
      canManageUsers={
        session.kind === "authenticated" &&
        session.user.roles.includes("admin") &&
        !session.user.roles.includes("superviseur")
      }
      users={users}
      message={available ? undefined : message}
    />
  );
}
