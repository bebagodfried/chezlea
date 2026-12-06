import Link from "next/link";
import { Suspense } from "react";
import { BrandLoader } from "@/components/brand-loader";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Card } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { NativeSelect } from "@/components/ui/native-select";
import { OperationsPagination } from "@/components/workspace/operations-pagination";
import { PageHeading } from "@/components/workspace/page-heading";
import { apiFetch } from "@/lib/api";
import { getAccessToken } from "@/lib/session";

export const metadata = { title: "Journal d’audit" };
type Props = {
  searchParams: Promise<Record<string, string | string[] | undefined>>;
};
type Audit = {
  timezone: string;
  filters: { start_date: string; end_date: string };
  actions: string[];
  actors: { id: number; name: string }[];
  events: {
    page: number;
    last_page: number;
    total: number;
    data: {
      id: number;
      uuid: string;
      action: string;
      actor: string;
      object_type: string;
      object_uuid: string | null;
      reason: string | null;
      before: unknown;
      after: unknown;
      occurred_at: string;
    }[];
  };
};
export default function Page(props: Props) {
  return (
    <Suspense fallback={<BrandLoader />}>
      <Content {...props} />
    </Suspense>
  );
}
async function Content({ searchParams }: Props) {
  const params = await searchParams;
  const query: Record<string, string> = {};
  for (const key of [
    "start_date",
    "end_date",
    "actor_id",
    "action",
    "object_uuid",
    "page",
  ])
    if (typeof params[key] === "string" && params[key])
      query[key] = params[key];
  const result = await apiFetch<Audit>(`/audit?${new URLSearchParams(query)}`, {
    token: await getAccessToken(),
  });
  const data = result.ok ? result.data : null;
  const date = (value: string) =>
    new Intl.DateTimeFormat("fr-FR", {
      dateStyle: "short",
      timeStyle: "medium",
      timeZone: data?.timezone ?? "UTC",
    }).format(new Date(value));
  return (
    <div className="grid min-w-0 gap-6">
      <PageHeading>Journal d’audit</PageHeading>
      <p className="text-sm text-muted-foreground">
        Historique des opérations enregistrées : auteur, date, objet et valeurs
        avant/après. Consultation en lecture seule.
      </p>
      {!data ? (
        <div className="grid gap-3">
          <Alert
            variant="error"
            message={
              result.status === 403
                ? "Le journal est réservé aux administrateurs."
                : result.status === 422
                  ? "Filtres invalides : vérifiez les dates (366 jours maximum), l’auteur et l’identifiant UUID de l’objet."
                  : "Impossible de charger le journal. Réessayez."
            }
          />
          {result.status === 422 && (
            <Button
              variant="outline"
              render={<Link href="/audit" />}
              nativeButton={false}
            >
              Réinitialiser les filtres
            </Button>
          )}
        </div>
      ) : (
        <>
          <form
            action="/audit"
            className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3"
          >
            <label htmlFor="audit-start" className="grid gap-2">
              Du
              <Input
                id="audit-start"
                name="start_date"
                type="date"
                required
                defaultValue={data.filters.start_date}
              />
            </label>
            <label htmlFor="audit-end" className="grid gap-2">
              Au
              <Input
                id="audit-end"
                name="end_date"
                type="date"
                required
                defaultValue={data.filters.end_date}
              />
            </label>
            <label htmlFor="audit-actor" className="grid gap-2">
              Auteur
              <NativeSelect
                id="audit-actor"
                name="actor_id"
                defaultValue={query.actor_id ?? ""}
              >
                <option value="">Tous les auteurs</option>
                {data.actors.map((a) => (
                  <option key={a.id} value={a.id}>
                    {a.name}
                  </option>
                ))}
              </NativeSelect>
            </label>
            <label htmlFor="audit-action" className="grid gap-2">
              Action
              <NativeSelect
                id="audit-action"
                name="action"
                defaultValue={query.action ?? ""}
              >
                <option value="">Toutes les actions</option>
                {data.actions.map((a) => (
                  <option key={a} value={a}>
                    {a}
                  </option>
                ))}
              </NativeSelect>
            </label>
            <label htmlFor="audit-object" className="grid gap-2">
              Identifiant UUID de l’objet
              <Input
                id="audit-object"
                name="object_uuid"
                defaultValue={query.object_uuid}
                placeholder="Ex. : UUID d’une commande"
              />
            </label>
            <Button className="self-end" type="submit">
              Filtrer
            </Button>
          </form>
          <p className="text-xs text-muted-foreground">
            Du {data.filters.start_date} au {data.filters.end_date} · Fuseau{" "}
            {data.timezone} · Événements les plus récents en premier
          </p>
          <div className="grid min-w-0 gap-3">
            {data.events.data.map((event) => (
              <Card key={event.id} className="min-w-0 gap-3 p-4 sm:p-5">
                <div className="flex flex-wrap items-center justify-between gap-2">
                  <h2 className="break-words font-semibold">{event.action}</h2>
                  <time
                    className="text-xs text-muted-foreground"
                    dateTime={event.occurred_at}
                  >
                    {date(event.occurred_at)}
                  </time>
                </div>
                <p className="break-words text-sm">
                  {event.actor} · {event.object_type}
                </p>
                {event.object_uuid && (
                  <p className="break-all font-mono text-xs text-muted-foreground">
                    Objet : {event.object_uuid}
                  </p>
                )}
                {event.reason && (
                  <p className="break-words rounded-lg bg-muted p-3 text-sm">
                    <strong>Motif : </strong>
                    {event.reason}
                  </p>
                )}
                <details className="min-w-0">
                  <summary className="cursor-pointer text-sm font-medium text-primary">
                    Voir les valeurs avant / après
                  </summary>
                  <div className="mt-3 grid min-w-0 gap-3 lg:grid-cols-2">
                    {[
                      ["Avant", event.before],
                      ["Après", event.after],
                    ].map(([title, value]) => (
                      <div key={String(title)} className="min-w-0">
                        <h3 className="mb-2 text-xs font-medium text-muted-foreground">
                          {String(title)}
                        </h3>
                        <pre className="max-h-80 overflow-auto whitespace-pre-wrap break-all rounded-lg bg-muted p-3 text-xs">
                          {value == null
                            ? "Aucune valeur"
                            : JSON.stringify(value, null, 2)}
                        </pre>
                      </div>
                    ))}
                  </div>
                </details>
              </Card>
            ))}
          </div>
          {!data.events.data.length && (
            <Alert message="Aucun événement ne correspond aux filtres." />
          )}
          <OperationsPagination
            path="/audit"
            query={{
              ...query,
              start_date: data.filters.start_date,
              end_date: data.filters.end_date,
            }}
            param="page"
            page={data.events.page}
            last={data.events.last_page}
            total={data.events.total}
          />
        </>
      )}
    </div>
  );
}
