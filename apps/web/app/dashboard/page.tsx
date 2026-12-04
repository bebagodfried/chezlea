import {
  Clock,
  KeyRound,
  Mail,
  Server,
  ShieldCheck,
  UserPlus,
  UserRound,
  Users,
} from "lucide-react";
import type { Metadata } from "next";
import Link from "next/link";
import { redirect } from "next/navigation";
import { Suspense } from "react";

import {
  revokeAllSessionsAction,
  revokeSessionAction,
} from "@/app/actions/account";
import { PasswordForm } from "@/app/dashboard/password-form";
import { ProfileForm } from "@/app/dashboard/profile-form";
import { Alert } from "@/components/ui/alert";
import { Button, buttonVariants } from "@/components/ui/button";
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from "@/components/ui/card";
import { apiFetch } from "@/lib/api";
import { formatRole } from "@/lib/roles";
import { getSessionUser } from "@/lib/session";
import type { ApiInfo, Session } from "@/lib/types";
import { cn } from "@/lib/utils";

export const metadata: Metadata = {
  title: "Tableau de bord",
};

export default function DashboardPage() {
  return (
    <Suspense fallback={<DashboardSkeleton />}>
      <DashboardContent />
    </Suspense>
  );
}

async function DashboardContent() {
  const session = await getSessionUser();

  if (session.kind === "unauthenticated") {
    redirect("/login");
  }

  if (session.kind === "expired") {
    redirect("/session-expired");
  }

  if (session.kind === "unverified") {
    redirect("/verify-email");
  }

  if (session.kind === "error") {
    return (
      <div className="grid gap-4">
        <h1 className="text-2xl font-semibold tracking-tight">
          Tableau de bord
        </h1>
        <Alert variant="error" message={session.message} />
        <p className="text-sm text-muted-foreground">
          L'application web n'a pas pu joindre l'API. Démarrez-la sur le port
          8000, puis rechargez la page.
        </p>
      </div>
    );
  }

  const { user, token } = session;
  const [sessionsResult, infoResult] = await Promise.all([
    apiFetch<Session[]>("/auth/sessions", { token }),
    apiFetch<ApiInfo>("/"),
  ]);
  const sessions = Array.isArray(sessionsResult.data)
    ? sessionsResult.data
    : [];

  return (
    <div className="grid gap-6">
      <div className="flex flex-wrap items-end justify-between gap-4">
        <div className="grid gap-1">
          <p className="text-sm font-medium text-muted-foreground">Aperçu</p>
          <h1 className="text-2xl font-semibold tracking-tight sm:text-3xl">
            Bon retour, {user.firstname}.
          </h1>
          <p className="text-sm text-muted-foreground">
            Voici un aperçu de votre compte et des sessions connectées.
          </p>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          <RoleBadges roles={user.roles} />
          {user.roles.includes("admin") ? (
            <Link
              href="/register"
              className={cn(buttonVariants({ size: "sm", variant: "outline" }))}
            >
              <UserPlus />
              Nouvel utilisateur
            </Link>
          ) : null}
        </div>
      </div>

      <div className="grid gap-6 lg:grid-cols-[1.55fr_1fr]">
        <Card>
          <CardHeader>
            <CardTitle className="flex items-center gap-2">
              <UserRound className="size-4" />
              Profil
            </CardTitle>
            <CardDescription>
              Mettez à jour les informations liées à votre compte Chez Léa.
            </CardDescription>
          </CardHeader>
          <CardContent>
            <ProfileForm user={user} />
          </CardContent>
        </Card>

        <div className="grid gap-6">
          <Card>
            <CardHeader>
              <CardTitle className="flex items-center gap-2">
                <ShieldCheck className="size-4" />
                Compte
              </CardTitle>
              <CardDescription>
                Votre accès actuel en un coup d'œil.
              </CardDescription>
            </CardHeader>
            <CardContent>
              <dl className="grid gap-3 text-sm">
                <AccountRow label="Nom d'utilisateur" value={user.username} />
                <AccountRow label="E-mail" value={user.email} />
                <AccountRow
                  label="Statut de l'e-mail"
                  value={
                    <span
                      className={cn(
                        "inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium",
                        user.email_verified_at
                          ? "bg-emerald-500/10 text-emerald-700 dark:text-emerald-300"
                          : "bg-amber-500/10 text-amber-700 dark:text-amber-300",
                      )}
                    >
                      <Mail className="size-3" />
                      {user.email_verified_at ? "Vérifié" : "Non vérifié"}
                    </span>
                  }
                />
                <AccountRow
                  label="Double authentification"
                  value={user.two_fa_enabled ? "Activée" : "Désactivée"}
                />
                <AccountRow
                  label="Autorisations"
                  value={
                    user.permissions.length > 0
                      ? user.permissions.join(", ")
                      : "Aucune autorisation supplémentaire"
                  }
                />
              </dl>
            </CardContent>
          </Card>

          <Card>
            <CardHeader>
              <CardTitle className="flex items-center gap-2">
                <Server className="size-4" />
                API
              </CardTitle>
              <CardDescription>
                Le backend utilisé par ce tableau de bord.
              </CardDescription>
            </CardHeader>
            <CardContent>
              {infoResult.ok && infoResult.data ? (
                <dl className="grid gap-3 text-sm">
                  <AccountRow label="Service" value={infoResult.data.name} />
                  <AccountRow
                    label="Version"
                    value={`v${infoResult.data.version}`}
                  />
                  <AccountRow
                    label="Environnement"
                    value={
                      <span className="capitalize">
                        {infoResult.data.environment}
                      </span>
                    }
                  />
                </dl>
              ) : (
                <Alert
                  variant="error"
                  message={
                    infoResult.message ??
                    "Impossible de lire les informations de l'API."
                  }
                />
              )}
            </CardContent>
          </Card>
        </div>
      </div>

      <div className="grid gap-6 lg:grid-cols-2">
        <Card>
          <CardHeader>
            <CardTitle className="flex items-center gap-2">
              <KeyRound className="size-4" />
              Sécurité
            </CardTitle>
            <CardDescription>
              Modifiez le mot de passe utilisé pour vous connecter.
            </CardDescription>
          </CardHeader>
          <CardContent>
            <PasswordForm />
          </CardContent>
        </Card>

        <Card>
          <CardHeader className="gap-2">
            <div className="flex flex-wrap items-start justify-between gap-3">
              <div className="grid gap-1.5">
                <CardTitle className="flex items-center gap-2">
                  <Users className="size-4" />
                  Sessions
                </CardTitle>
                <CardDescription>
                  Appareils et jetons actuellement liés à votre compte.
                </CardDescription>
              </div>
              <form action={revokeAllSessionsAction}>
                <Button type="submit" variant="destructive" size="sm">
                  Se déconnecter partout
                </Button>
              </form>
            </div>
          </CardHeader>
          <CardContent>
            {sessionsResult.ok ? (
              sessions.length > 0 ? (
                <ul className="grid gap-3">
                  {sessions.map((session) => (
                    <SessionRow key={session.id} session={session} />
                  ))}
                </ul>
              ) : (
                <p className="text-sm text-muted-foreground">
                  Aucune session active trouvée.
                </p>
              )
            ) : (
              <Alert
                variant="error"
                message={
                  sessionsResult.message ??
                  "Impossible de charger les sessions."
                }
              />
            )}
          </CardContent>
        </Card>
      </div>
    </div>
  );
}

function RoleBadges({ roles }: { roles: string[] }) {
  if (roles.length === 0) {
    return null;
  }

  return (
    <div className="flex flex-wrap items-center gap-2">
      {roles.map((role) => (
        <span
          key={role}
          className="rounded-full border border-border/70 bg-background px-2.5 py-1 text-xs font-medium capitalize"
        >
          {formatRole(role)}
        </span>
      ))}
    </div>
  );
}

function AccountRow({
  label,
  value,
}: {
  label: string;
  value: React.ReactNode;
}) {
  return (
    <div className="grid grid-cols-[6.5rem_1fr] gap-3">
      <dt className="text-muted-foreground">{label}</dt>
      <dd className="min-w-0 break-words font-medium">{value}</dd>
    </div>
  );
}

function SessionRow({ session }: { session: Session }) {
  return (
    <li className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-border/70 px-3 py-2.5">
      <div className="grid min-w-0 gap-1">
        <p className="truncate text-sm font-medium">{session.name}</p>
        <p className="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-muted-foreground">
          <span className="inline-flex items-center gap-1">
            <Clock className="size-3" />
            Dernière utilisation {formatDate(session.last_used_at)}
          </span>
          <span>{session.abilities.join(", ")}</span>
        </p>
      </div>
      <form action={revokeSessionAction}>
        <input type="hidden" name="sessionId" value={session.id} />
        <Button type="submit" variant="ghost" size="xs">
          Révoquer
        </Button>
      </form>
    </li>
  );
}

function formatDate(value: string | null) {
  if (!value) {
    return "jamais";
  }

  const date = new Date(value);

  if (Number.isNaN(date.getTime())) {
    return value;
  }

  return new Intl.DateTimeFormat("fr-FR", {
    dateStyle: "medium",
    timeStyle: "short",
  }).format(date);
}

function DashboardSkeleton() {
  return (
    <div className="grid gap-6">
      <div className="grid gap-2">
        <div className="h-4 w-24 animate-pulse rounded bg-muted" />
        <div className="h-8 w-72 animate-pulse rounded bg-muted" />
        <div className="h-4 w-96 max-w-full animate-pulse rounded bg-muted" />
      </div>
      <div className="grid gap-6 lg:grid-cols-[1.55fr_1fr]">
        <div className="h-80 animate-pulse rounded-xl bg-muted" />
        <div className="grid gap-6">
          <div className="h-52 animate-pulse rounded-xl bg-muted" />
          <div className="h-40 animate-pulse rounded-xl bg-muted" />
        </div>
      </div>
      <div className="grid gap-6 lg:grid-cols-2">
        <div className="h-64 animate-pulse rounded-xl bg-muted" />
        <div className="h-64 animate-pulse rounded-xl bg-muted" />
      </div>
    </div>
  );
}
