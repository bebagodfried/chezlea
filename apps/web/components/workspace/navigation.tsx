"use client";
import {
  BarChart3,
  CalendarDays,
  ChefHat,
  CircleCheck,
  Coins,
  Ellipsis,
  Package,
  Plus,
  Printer,
  ScrollText,
  Undo2,
  Users,
  Wallet,
  Warehouse,
} from "lucide-react";
import Link from "next/link";
import { usePathname } from "next/navigation";
import { useState } from "react";
import { Button } from "@/components/ui/button";
import {
  Dialog,
  DialogContent,
  DialogTitle,
  DialogTrigger,
} from "@/components/ui/dialog";
import type { CashData } from "@/lib/operations";
import { canCreateOrders, canManageCash } from "@/lib/roles";
import { cn } from "@/lib/utils";
import { CashOutflow } from "./cash-adjustments";

const links = [
  {
    href: "/printing",
    label: "Impressions",
    icon: Printer,
    roles: ["admin", "serveur", "caissier"],
  },
  {
    href: "/audit",
    label: "Journal d’audit",
    icon: ScrollText,
    roles: ["admin"],
  },
  {
    href: "/corrections",
    label: "Annulations et remboursements",
    icon: Undo2,
    roles: ["admin", "caissier"],
  },
  {
    href: "/kitchen",
    label: "Cuisine",
    icon: ChefHat,
    roles: ["admin", "cuisine"],
  },
  {
    href: "/inventory",
    label: "Inventaire",
    icon: Warehouse,
    roles: ["admin", "superviseur"],
  },
  {
    href: "/caisse",
    label: "Caisse",
    icon: Wallet,
    roles: ["admin", "caissier", "superviseur"],
  },
  {
    href: "/dashboard",
    label: "Tableau de bord",
    icon: BarChart3,
    roles: ["admin", "superviseur"],
  },
  {
    href: "/sales",
    label: "Ventes",
    icon: CalendarDays,
    roles: ["admin", "caissier", "superviseur"],
  },
  { href: "/articles", label: "Articles", icon: Package, roles: ["admin"] },
  {
    href: "/tables",
    label: "Tables",
    icon: CircleCheck,
    roles: ["admin", "serveur"],
  },
  { href: "/users", label: "Personnel", icon: Users, roles: ["admin"] },
  {
    href: "/orders",
    label: "Commandes",
    icon: Coins,
    roles: ["admin", "caissier", "serveur"],
  },
];
const creationActions = [
  {
    section: "/articles",
    href: "/articles/create",
    label: "Nouvel article",
    roles: ["admin"],
  },
  {
    section: "/tables",
    href: "/tables/create",
    label: "Nouvelle table",
    roles: ["admin", "serveur"],
  },
  {
    section: "/users",
    href: "/register",
    label: "Nouvel utilisateur",
    roles: ["admin"],
  },
  {
    section: "/orders",
    href: "/orders/create",
    label: "Nouvelle commande",
    roles: ["serveur"],
  },
];
export function WorkspaceNavigation({
  roles,
  cashSession,
  readOnly = false,
}: {
  roles: string[];
  cashSession?: CashData["current"];
  readOnly?: boolean;
}) {
  const pathname = usePathname();
  const createAction = readOnly
    ? undefined
    : creationActions.find(
        (action) =>
          (pathname === action.section ||
            pathname.startsWith(`${action.section}/`)) &&
          pathname !== action.href &&
          (action.section !== "/orders" || canCreateOrders(roles)) &&
          !roles.includes("superviseur") &&
          action.roles.some((role) => roles.includes(role)),
      );
  const [more, setMore] = useState(false);
  const mobileRoutes = [
    "/kitchen",
    "/inventory",
    "/caisse",
    "/tables",
    "/orders",
  ];
  const visibleLinks = links.filter(
    (link) =>
      link.roles.some((role) => roles.includes(role)) &&
      (!readOnly ||
        ["/dashboard", "/inventory", "/caisse", "/sales"].includes(link.href)),
  );
  return (
    <nav
      aria-label="Navigation principale"
      className="fixed bottom-4 left-1/2 z-40 flex max-w-[calc(100vw-1.5rem)] overflow-x-auto -translate-x-1/2 items-center gap-1 rounded-2xl border border-white/10 bg-zinc-900 p-2 shadow-lg sm:gap-3 sm:px-5 print:hidden"
    >
      {visibleLinks.map((link) => (
        <Button
          key={link.href}
          render={<Link href={link.href} />}
          nativeButton={false}
          variant="ghost"
          size="icon"
          className={cn(
            !mobileRoutes.includes(link.href) && "hidden sm:inline-flex",
            "size-9 shrink-0 rounded-full text-zinc-200 hover:bg-white/10 hover:text-white focus-visible:ring-white/70 sm:size-10",
            (pathname === link.href || pathname.startsWith(`${link.href}/`)) &&
              "bg-primary text-white hover:bg-primary/90",
          )}
          aria-current={
            pathname === link.href || pathname.startsWith(`${link.href}/`)
              ? "page"
              : undefined
          }
          aria-label={link.label}
          title={link.label}
        >
          <link.icon className="size-5" />
        </Button>
      ))}
      {visibleLinks.some((link) => !mobileRoutes.includes(link.href)) && (
        <Dialog open={more} onOpenChange={setMore}>
          <DialogTrigger
            render={
              <Button
                variant="ghost"
                size="icon"
                className="size-9 shrink-0 rounded-full text-zinc-200 hover:bg-white/10 hover:text-white focus-visible:ring-white/70 sm:hidden"
              />
            }
            aria-label="Autres rubriques"
          >
            <Ellipsis className="size-5" />
          </DialogTrigger>
          <DialogContent>
            <DialogTitle>Navigation</DialogTitle>
            <div className="grid gap-2">
              {visibleLinks.map((link) => (
                <Button
                  key={link.href}
                  variant={
                    pathname.startsWith(link.href) ? "secondary" : "ghost"
                  }
                  className="justify-start"
                  render={<Link href={link.href} />}
                  nativeButton={false}
                  onClick={() => setMore(false)}
                >
                  <link.icon className="size-5" />
                  {link.label}
                </Button>
              ))}
            </div>
          </DialogContent>
        </Dialog>
      )}
      <div id="offline-status-action" className="contents" />
      <div id="order-ticket-action" className="contents" />
      <span className="mx-1 h-5 w-px shrink-0 bg-white/10" aria-hidden="true" />
      {!readOnly &&
      pathname === "/caisse" &&
      canManageCash(roles) &&
      cashSession ? (
        <CashOutflow
          session={cashSession}
          trigger={
            <Button
              size="icon"
              className="size-9 shrink-0 rounded-full bg-emerald-600 text-white hover:bg-emerald-500 sm:size-10"
              aria-label="Enregistrer une sortie d’espèces"
              title="Enregistrer une sortie d’espèces"
            >
              <Plus className="size-5" />
            </Button>
          }
        />
      ) : (
        <Button
          render={createAction ? <Link href={createAction.href} /> : undefined}
          nativeButton={!createAction}
          disabled={!createAction}
          size="icon"
          className={cn(
            "size-9 shrink-0 rounded-full sm:size-10",
            createAction
              ? "bg-emerald-600 text-white hover:bg-emerald-500"
              : "bg-zinc-600 text-zinc-300",
          )}
          aria-label={
            createAction?.label ?? "Nouveau (indisponible sur cet écran)"
          }
          title={createAction?.label ?? "Création indisponible sur cet écran"}
        >
          <Plus className="size-5" />
        </Button>
      )}
    </nav>
  );
}
