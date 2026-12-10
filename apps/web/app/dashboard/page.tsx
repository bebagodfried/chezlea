import { Coins, Package, Users, Utensils } from "lucide-react";
import Link from "next/link";
import { redirect } from "next/navigation";
import { Suspense } from "react";
import { BrandLoader } from "@/components/brand-loader";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Card, CardContent } from "@/components/ui/card";
import { DashboardCharts } from "@/components/workspace/dashboard-charts";
import { PageHeading } from "@/components/workspace/page-heading";
import { ReplicaOverviewPanel } from "@/components/workspace/replica-overview";
import { apiFetch } from "@/lib/api";
import { money } from "@/lib/operations";
import type { Article, Order, Table } from "@/lib/ordering";
import { getReplicaOverview } from "@/lib/replica";
import { getHomePath } from "@/lib/roles";
import type { SalesReport } from "@/lib/sales";
import { getSessionUser } from "@/lib/session";
import { getPersonnel } from "@/lib/workspace";
export const metadata = { title: "Tableau de bord" };
export default function DashboardPage() {
  return (
    <Suspense fallback={<BrandLoader />}>
      <Content />
    </Suspense>
  );
}
async function Content() {
  const session = await getSessionUser();
  if (session.kind === "unauthenticated") redirect("/login");
  if (session.kind === "expired") redirect("/session-expired");
  if (session.kind === "unverified") redirect("/verify-email");
  if (session.kind === "error")
    return <Alert variant="error" message={session.message} />;
  if (
    !session.user.roles.some((role) => ["admin", "superviseur"].includes(role))
  )
    redirect(getHomePath(session.user.roles));
  const admin =
    session.user.roles.includes("admin") &&
    !session.user.roles.includes("superviseur");
  const token = session.token;
  const remote = await getReplicaOverview(token);
  if (remote.ok && remote.data?.mode === "replica")
    return <ReplicaOverviewPanel data={remote.data} section="dashboard" />;
  const [articles, tables, orders, personnel, report] = await Promise.all([
    apiFetch<Article[]>("/articles", { token }),
    apiFetch<Table[]>("/tables", { token }),
    apiFetch<Order[]>("/orders", { token }),
    admin ? getPersonnel() : Promise.resolve(null),
    apiFetch<SalesReport>("/reports/sales?period=month&per_page=1", { token }),
  ]);
  const data = report.ok ? report.data : null;
  const stats = [
    {
      label: "Articles",
      value: articles.ok ? (articles.data?.length ?? 0) : "—",
      icon: Package,
      color: "bg-primary/10 text-primary",
      href: admin ? "/articles" : undefined,
    },
    {
      label: "Commandes en cours",
      value: orders.ok ? (orders.data?.length ?? 0) : "—",
      icon: Coins,
      color: "bg-emerald-50 text-emerald-600",
      href: admin ? "/orders" : undefined,
    },
    ...(admin
      ? [
          {
            label: "Utilisateurs",
            value: personnel?.available ? personnel.users.length : "—",
            icon: Users,
            color: "bg-cyan-50 text-cyan-600",
            href: "/users",
          },
        ]
      : []),
    {
      label: "Tables",
      value: tables.ok ? (tables.data?.length ?? 0) : "—",
      icon: Utensils,
      color: "bg-amber-50 text-amber-600",
      href: admin ? "/tables" : undefined,
    },
  ];
  return (
    <div className="grid gap-6">
      <PageHeading
        actions={
          <Button
            variant="outline"
            render={<Link href="/sales" />}
            nativeButton={false}
          >
            Rapports des ventes
          </Button>
        }
      >
        Tableau de bord
      </PageHeading>
      <div
        className={`grid gap-4 sm:grid-cols-2 ${admin ? "xl:grid-cols-4" : "xl:grid-cols-3"}`}
      >
        {stats.map((stat) => {
          const card = (
            <Card key={stat.label} className="h-full py-0">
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
          );
          return stat.href ? (
            <Link
              href={stat.href}
              key={stat.label}
              className="rounded-xl outline-none transition-shadow hover:shadow-md focus-visible:ring-3 focus-visible:ring-ring/50"
            >
              {card}
            </Link>
          ) : (
            <div key={stat.label}>{card}</div>
          );
        })}
      </div>
      {data ? (
        <section className="grid gap-4">
          <div className="flex flex-wrap items-center justify-between gap-2">
            <h2 className="text-lg font-semibold">Activité du mois</h2>
            <p className="text-xs text-muted-foreground">
              Du {data.filters.start_date.split("-").reverse().join("/")} au{" "}
              {data.filters.end_date.split("-").reverse().join("/")}
            </p>
          </div>
          <div className="grid gap-4 sm:grid-cols-3">
            {[
              {
                label: "Ventes nettes",
                value: money(data.summary.net_revenue),
              },
              {
                label: "Encaissements nets",
                value: money(data.summary.net_collected),
              },
              {
                label: "Commandes annulées",
                value: String(data.summary.cancelled_orders),
              },
            ].map((s) => (
              <Card className="gap-1 p-4" key={s.label}>
                <span className="text-xs text-muted-foreground">{s.label}</span>
                <strong className="text-xl tabular-nums">{s.value}</strong>
              </Card>
            ))}
          </div>
        </section>
      ) : (
        <Alert message="Les graphiques de ventes sont momentanément indisponibles. Réessayez en actualisant la page." />
      )}
      <DashboardCharts
        report={data}
        articles={articles.ok ? articles.data : null}
      />
    </div>
  );
}
