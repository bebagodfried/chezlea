"use client";
import {
  BarChart3,
  CalendarDays,
  CircleCheck,
  Coins,
  Package,
  Plus,
  Users,
} from "lucide-react";
import Link from "next/link";
import { usePathname } from "next/navigation";
import { Button } from "@/components/ui/button";
import { cn } from "@/lib/utils";

const links = [
  {
    href: "/dashboard",
    label: "Tableau de bord",
    icon: BarChart3,
    roles: ["admin"],
  },
  {
    href: "/sales",
    label: "Ventes",
    icon: CalendarDays,
    roles: ["admin", "caissier"],
  },
  { href: "/articles", label: "Articles", icon: Package, roles: ["admin"] },
  {
    href: "/tables",
    label: "Tables",
    icon: CircleCheck,
    roles: ["admin", "caissier", "serveur"],
  },
  { href: "/users", label: "Personnel", icon: Users, roles: ["admin"] },
  {
    href: "/orders",
    label: "Commandes",
    icon: Coins,
    roles: ["admin", "caissier", "serveur"],
  },
];
export function WorkspaceNavigation({ roles }: { roles: string[] }) {
  const pathname = usePathname();
  return (
    <nav
      aria-label="Navigation principale"
      className="fixed bottom-4 left-1/2 z-40 flex max-w-[calc(100vw-1.5rem)] -translate-x-1/2 items-center justify-center gap-1 rounded-2xl border border-white/10 bg-zinc-900 p-2 shadow-lg sm:gap-3 sm:px-5 print:hidden"
    >
      {links
        .filter((link) => link.roles.some((role) => roles.includes(role)))
        .map((link) => (
          <Button
            key={link.href}
            render={<Link href={link.href} />}
            nativeButton={false}
            variant="ghost"
            size="icon"
            className={cn(
              "size-9 rounded-full text-sky-400 hover:bg-white/10 hover:text-sky-300 sm:size-10",
              (pathname === link.href ||
                pathname.startsWith(`${link.href}/`)) &&
                "bg-white/10 text-sky-300",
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
      <span className="mx-1 h-5 w-px shrink-0 bg-white/10" aria-hidden="true" />
      <Button
        render={
          <Link href={pathname === "/users" ? "/register" : "/orders/create"} />
        }
        nativeButton={false}
        size="icon"
        className="size-9 rounded-full bg-emerald-600 text-white hover:bg-emerald-500 sm:size-10"
        aria-label={
          pathname === "/users" ? "Ajouter un utilisateur" : "Nouvelle commande"
        }
        title={
          pathname === "/users" ? "Ajouter un utilisateur" : "Nouvelle commande"
        }
      >
        <Plus className="size-5" />
      </Button>
    </nav>
  );
}
