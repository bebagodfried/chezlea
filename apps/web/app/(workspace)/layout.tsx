import Image from "next/image";
import Link from "next/link";
import { redirect } from "next/navigation";
import { Suspense, type ReactNode } from "react";

import { logoutAction } from "@/app/actions/auth";
import { Clock } from "@/components/orders/clock";
import { getSessionUser } from "@/lib/session";

export default function WorkspaceLayout({ children }: { children: ReactNode }) {
  return (
    <Suspense fallback={<WorkspaceSkeleton />}>
      <WorkspaceShell>{children}</WorkspaceShell>
    </Suspense>
  );
}

async function WorkspaceShell({ children }: { children: ReactNode }) {
  const session = await getSessionUser();
  if (session.kind === "unauthenticated") redirect("/login");
  if (session.kind === "expired") redirect("/session-expired");
  if (session.kind === "unverified") redirect("/verify-email");
  if (session.kind === "error") {
    return <div className="p-6 text-sm text-red-600">{session.message}</div>;
  }

  const user = session.user;

  return (
    <div className="min-h-screen bg-[#f3f3f3] text-[#1f2937]">
      <header className="mb-2 flex items-center justify-between p-4">
        <div className="flex items-center gap-2">
          <Image
            src="/images/brand-logo.png"
            alt="Logo Chez Léa"
            width={64}
            height={64}
            className="size-16"
            priority
          />
          <h1 className="hidden text-3xl font-bold md:inline">Chez Léa</h1>
        </div>

        <div className="flex items-center gap-4">
          <Clock />

          <form
            action="#"
            className="flex items-center rounded-full bg-white p-1 shadow-[1px_1px_2px_rgba(0,0,0,0.25)]"
          >
            <input
              type="text"
              placeholder="Recherche..."
              className="m-0 hidden w-40 border-0 bg-transparent px-3 py-1 text-sm outline-none md:inline"
              name="q"
            />
            <button
              type="submit"
              className="m-0 grid size-8 place-items-center rounded-full bg-[#03a9f4] p-0 text-black"
              aria-label="Rechercher"
            >
              <svg viewBox="0 0 24 24" className="size-4 fill-none stroke-current stroke-2" aria-hidden="true">
                <circle cx="11" cy="11" r="7" />
                <path d="m20 20-3.5-3.5" />
              </svg>
            </button>
          </form>

          <details className="relative">
            <summary className="grid size-10 cursor-pointer list-none place-items-center rounded-full bg-white shadow-[1px_1px_2px_rgba(0,0,0,0.25)]">
              <svg viewBox="0 0 24 24" className="size-4 fill-current" aria-hidden="true">
                <path d="M12 12a4 4 0 1 0-4-4 4 4 0 0 0 4 4Zm0 2c-4.42 0-8 2.24-8 5v1h16v-1c0-2.76-3.58-5-8-5Z" />
              </svg>
              <span className="sr-only">Profil</span>
            </summary>
            <div className="absolute right-0 top-12 z-20 min-w-40 rounded-2xl bg-white p-2 shadow-[1px_1px_2px_rgba(0,0,0,0.25)]">
              <div className="px-2 py-1 text-sm">
                {user.firstname} {user.lastname}
              </div>
              <form action={logoutAction} className="m-0">
                <button className="w-full rounded-full bg-[#dc3545] px-3 py-2 text-xs text-white capitalize">
                  Deconnexion
                </button>
              </form>
            </div>
          </details>
        </div>
      </header>

      <main className="px-4 pb-28 md:px-6">{children}</main>

      <nav className="fixed bottom-6 left-1/2 z-30 flex -translate-x-1/2 items-center gap-3 rounded-full bg-[#1f1f1f] px-4 py-3 text-white shadow-lg">
        <Link
          href="/orders"
          className="grid size-9 place-items-center rounded-full hover:bg-white/10"
          title="Commandes"
          aria-label="Commandes"
        >
          <svg viewBox="0 0 24 24" className="size-5 fill-none stroke-current stroke-2" aria-hidden="true">
            <circle cx="12" cy="12" r="8" />
            <path d="M12 7v5l3 2" />
          </svg>
        </Link>
        <Link
          href="/tables"
          className="grid size-9 place-items-center rounded-full hover:bg-white/10"
          title="Tables"
          aria-label="Tables"
        >
          <svg viewBox="0 0 24 24" className="size-5 fill-none stroke-current stroke-2" aria-hidden="true">
            <circle cx="12" cy="12" r="8" />
            <path d="m8 12 3 3 5-6" />
          </svg>
        </Link>
        <Link
          href="/orders/create"
          className="grid size-9 place-items-center rounded-full bg-[#28a745] text-white hover:scale-105"
          title="Nouvelle commande"
          aria-label="Nouvelle commande"
        >
          <svg viewBox="0 0 24 24" className="size-5 fill-none stroke-current stroke-2" aria-hidden="true">
            <path d="M12 5v14M5 12h14" />
          </svg>
        </Link>
      </nav>
    </div>
  );
}

function WorkspaceSkeleton() {
  return <div className="min-h-screen bg-[#f3f3f3]" />;
}
