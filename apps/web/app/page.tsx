import { Activity, ArrowRight, Server, ShieldCheck, Users } from "lucide-react";
import Link from "next/link";
import { Suspense } from "react";

import { Brand } from "@/components/brand";
import { buttonVariants } from "@/components/ui/button";
import { apiFetch } from "@/lib/api";
import type { ApiInfo } from "@/lib/types";
import { cn } from "@/lib/utils";

const features = [
  {
    title: "Personnes et accès",
    description:
      "Les administrateurs gèrent les profils, les rôles et les autorisations.",
    icon: Users,
  },
  {
    title: "Sessions sécurisées",
    description:
      "Des jetons à durée de vie courte conservés dans des cookies httpOnly.",
    icon: ShieldCheck,
  },
  {
    title: "API connectée",
    description: "Communique avec l'API Laravel exécutée sur le port 8000.",
    icon: Server,
  },
];

export default function Home() {
  return (
    <div className="relative flex min-h-svh flex-col overflow-hidden">
      <div
        aria-hidden
        className="pointer-events-none absolute inset-x-0 top-0 h-[32rem] bg-[radial-gradient(ellipse_at_top,var(--color-primary)/0.07,transparent_65%)]"
      />

      <header className="relative z-10 mx-auto flex w-full max-w-6xl items-center justify-between gap-4 px-4 py-5 sm:px-6">
        <Brand />
        <nav className="flex items-center gap-2">
          <Link href="/login" className={cn(buttonVariants())}>
            Se connecter
          </Link>
        </nav>
      </header>

      <main className="relative z-10 mx-auto grid w-full max-w-6xl flex-1 gap-12 px-4 py-12 sm:px-6 lg:grid-cols-[1.1fr_0.9fr] lg:items-center lg:py-20">
        <div className="grid gap-6">
          <span className="inline-flex w-fit items-center gap-2 rounded-full border border-border/70 bg-background px-3 py-1 text-xs font-medium text-muted-foreground">
            <span className="size-1.5 rounded-full bg-emerald-500" />
            Des opérations de restaurant simplifiées
          </span>
          <div className="grid gap-4">
            <h1 className="max-w-2xl text-4xl font-semibold tracking-tight text-balance sm:text-5xl">
              Le back-office de{" "}
              <span className="text-muted-foreground">Chez Léa</span>.
            </h1>
            <p className="max-w-xl text-base text-muted-foreground sm:text-lg">
              Connectez-vous pour gérer votre équipe, tenir les informations de
              votre compte à jour et suivre les sessions connectées à votre
              espace de travail.
            </p>
          </div>
          <div className="flex flex-wrap items-center gap-3">
            <Link href="/login" className={cn(buttonVariants({ size: "lg" }))}>
              Se connecter à l'ERP
              <ArrowRight />
            </Link>
          </div>
          <p className="text-sm text-muted-foreground">
            Les comptes sont créés par les administrateurs. Demandez l'accès à
            votre responsable.
          </p>
        </div>

        <div className="grid gap-4">
          <div className="rounded-2xl border border-border/70 bg-background p-6 shadow-sm">
            <div className="flex items-center justify-between gap-4">
              <div className="flex items-center gap-2 text-sm font-medium">
                <Activity className="size-4" />
                État de l'API
              </div>
              <span className="rounded-full border border-border/70 px-2 py-0.5 text-[0.65rem] font-medium tracking-wide text-muted-foreground uppercase">
                :8000
              </span>
            </div>
            <Suspense fallback={<ApiStatusSkeleton />}>
              <ApiStatus />
            </Suspense>
          </div>

          <div className="grid gap-3">
            {features.map((feature) => (
              <div
                key={feature.title}
                className="flex items-start gap-3 rounded-xl border border-border/70 bg-background/70 p-4"
              >
                <span className="grid size-9 shrink-0 place-items-center rounded-lg bg-muted">
                  <feature.icon className="size-4" />
                </span>
                <div>
                  <p className="text-sm font-medium">{feature.title}</p>
                  <p className="text-sm text-muted-foreground">
                    {feature.description}
                  </p>
                </div>
              </div>
            ))}
          </div>
        </div>
      </main>

      <footer className="relative z-10 mx-auto flex w-full max-w-6xl flex-wrap items-center justify-between gap-2 px-4 py-6 text-xs text-muted-foreground sm:px-6">
        <p>Chez Léa ERP</p>
        <p>Next.js sur :3000 · API Laravel sur :8000</p>
      </footer>
    </div>
  );
}

async function ApiStatus() {
  const result = await apiFetch<ApiInfo>("/");

  if (!result.ok || !result.data) {
    return (
      <div className="mt-4 grid gap-2">
        <p className="text-sm font-medium text-destructive">API indisponible</p>
        <p className="text-sm text-muted-foreground">
          {result.message ??
            "Démarrez l'API sur le port 8000 et rechargez cette page."}
        </p>
      </div>
    );
  }

  const info = result.data;

  return (
    <div className="mt-4 grid gap-3">
      <div>
        <p className="text-lg font-semibold tracking-tight">{info.name}</p>
        <p className="text-sm text-muted-foreground">{info.description}</p>
      </div>
      <dl className="grid grid-cols-2 gap-2 text-sm">
        <div className="rounded-lg bg-muted/60 px-3 py-2">
          <dt className="text-xs text-muted-foreground">Version</dt>
          <dd className="font-medium">v{info.version}</dd>
        </div>
        <div className="rounded-lg bg-muted/60 px-3 py-2">
          <dt className="text-xs text-muted-foreground">Environnement</dt>
          <dd className="font-medium capitalize">{info.environment}</dd>
        </div>
      </dl>
      <p className="text-xs text-muted-foreground">
        Connecté · vérifié à{" "}
        {new Date(info.timestamp).toLocaleTimeString("fr-FR")}
      </p>
    </div>
  );
}

function ApiStatusSkeleton() {
  return (
    <div className="mt-4 grid gap-3">
      <div className="h-5 w-40 animate-pulse rounded bg-muted" />
      <div className="h-4 w-full animate-pulse rounded bg-muted" />
      <div className="grid grid-cols-2 gap-2">
        <div className="h-14 animate-pulse rounded-lg bg-muted" />
        <div className="h-14 animate-pulse rounded-lg bg-muted" />
      </div>
    </div>
  );
}
