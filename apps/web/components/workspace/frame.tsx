import Image from "next/image";
import Link from "next/link";
import type { ReactNode } from "react";
import type { CashData } from "@/lib/operations";
import { canCreateOrders, getHomePath } from "@/lib/roles";
import { HeaderActions } from "./header-actions";
import { WorkspaceNavigation } from "./navigation";
import { OfflineOrdersSetup } from "./offline-orders-setup";
export function WorkspaceFrame({
  children,
  name,
  roles,
  userId,
  cashSession = null,
  readOnly = false,
}: {
  children: ReactNode;
  name: string;
  roles: string[];
  userId: number;
  cashSession?: CashData["current"];
  readOnly?: boolean;
}) {
  return (
    <div className="min-h-svh bg-zinc-50 pt-24 print:pt-0 font-sans text-sm text-foreground print:bg-white">
      <header className="fixed inset-x-0 top-0 z-40 flex h-24 items-center justify-between gap-4 border-b border-zinc-200/70 bg-zinc-50/95 px-4 backdrop-blur sm:px-6 lg:px-12 print:hidden">
        <Link href={getHomePath(roles)} aria-label="Accueil Chez Léa">
          <Image
            src="/images/brand-logo-2x.png"
            alt="Chez Léa"
            width={56}
            height={56}
            className="size-14 object-contain"
            unoptimized
            priority
          />
        </Link>
        <HeaderActions name={name} />
      </header>
      <main className="mx-auto w-full max-w-[1920px] px-4 pt-6 pb-28 sm:px-6 lg:px-12 print:p-0">
        <OfflineOrdersSetup userId={userId} allowed={canCreateOrders(roles)} />
        {children}
      </main>
      <WorkspaceNavigation
        roles={roles}
        cashSession={cashSession}
        readOnly={readOnly}
      />
    </div>
  );
}
