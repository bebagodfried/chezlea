import { Coins, Package, Users, Utensils } from "lucide-react";
import Link from "next/link";
import { Suspense } from "react";
import { Card, CardContent } from "@/components/ui/card";
import { PageHeading } from "@/components/workspace/page-heading";
import { getCatalog, listOrders } from "@/lib/ordering";
import { getPersonnel } from "@/lib/workspace";
export const metadata = { title: "Tableau de bord" };
export default function DashboardPage() {
  return (
    <Suspense fallback={<p>Chargement du tableau de bord…</p>}>
      <Content />
    </Suspense>
  );
}
async function Content() {
  const [catalog, orders, personnel] = await Promise.all([
    getCatalog(),
    listOrders(),
    getPersonnel(),
  ]);
  const stats = [
    {
      label: "Articles",
      value: catalog.articles.length,
      icon: Package,
      color: "bg-sky-50 text-sky-600",
      href: "/articles",
    },
    {
      label: "Commandes",
      value: orders.length,
      icon: Coins,
      color: "bg-emerald-50 text-emerald-600",
      href: "/orders",
    },
    {
      label: "Utilisateurs",
      value: personnel.available ? personnel.users.length : "—",
      icon: Users,
      color: "bg-cyan-50 text-cyan-600",
      href: "/users",
    },
    {
      label: "Tables",
      value: catalog.tables.length,
      icon: Utensils,
      color: "bg-amber-50 text-amber-600",
      href: "/tables",
    },
  ];
  return (
    <div className="grid gap-6">
      <PageHeading>Tableau de bord</PageHeading>
      <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        {stats.map((stat) => (
          <Link
            href={stat.href}
            key={stat.label}
            className="rounded-xl outline-none transition-shadow hover:shadow-md focus-visible:ring-3 focus-visible:ring-ring/50"
          >
            <Card className="py-0">
              <CardContent className="flex items-center gap-4 p-5">
                <span
                  className={`grid size-12 shrink-0 place-items-center rounded-xl ${stat.color}`}
                >
                  <stat.icon className="size-6" aria-hidden="true" />
                </span>
                <div className="grid gap-1">
                  <span className="text-sm text-muted-foreground">
                    {stat.label}
                  </span>
                  <strong className="text-2xl font-semibold tabular-nums">
                    {stat.value}
                  </strong>
                </div>
              </CardContent>
            </Card>
          </Link>
        ))}
      </div>
    </div>
  );
}
