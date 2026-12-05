"use client";
import {
  BarChart3,
  CalendarDays,
  CircleCheck,
  Coins,
  Ellipsis,
  Package,
  Plus,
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
import { cn } from "@/lib/utils";

const links = [
  {
    href: "/inventory",
    label: "Inventaire",
    icon: Warehouse,
    roles: ["admin"],
  },
  {
    href: "/caisse",
    label: "Caisse",
    icon: Wallet,
    roles: ["admin", "caissier"],
  },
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
  const [more, setMore] = useState(false);
  const mobileRoutes = ["/inventory", "/caisse", "/tables", "/orders"];
  const visibleLinks = links.filter((link) =>
    link.roles.some((role) => roles.includes(role)),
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
            "size-9 shrink-0 rounded-full text-sky-400 hover:bg-white/10 hover:text-sky-300 sm:size-10",
            (pathname === link.href || pathname.startsWith(`${link.href}/`)) &&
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
      {visibleLinks.some((link) => !mobileRoutes.includes(link.href)) && (
        <Dialog open={more} onOpenChange={setMore}>
          <DialogTrigger
            render={
              <Button
                variant="ghost"
                size="icon"
                className="size-9 shrink-0 rounded-full text-sky-400 sm:hidden"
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
      <span className="mx-1 h-5 w-px shrink-0 bg-white/10" aria-hidden="true" />
      <Button
        render={
          <Link href={pathname === "/users" ? "/register" : "/orders/create"} />
        }
        nativeButton={false}
        size="icon"
        className="size-9 shrink-0 rounded-full bg-emerald-600 text-white hover:bg-emerald-500 sm:size-10"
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
