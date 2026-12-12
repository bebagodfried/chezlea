"use client";
import { Printer, RefreshCw } from "lucide-react";
import { useRouter } from "next/navigation";
import { useEffect, useRef, useState, useTransition } from "react";
import {
  configurePrinting,
  duplicatePrintJob,
  retryPrintJob,
  testNetworkPrinter,
} from "@/app/actions/printing";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { NativeSelect } from "@/components/ui/native-select";
import {
  type NetworkPrinting,
  type PrinterEndpoint,
  printDocumentLabels,
  printStatusLabels,
} from "@/lib/network-printing";
import { createRequestKey } from "@/lib/request-key";
import { PageHeading } from "./page-heading";

const emptyEndpoint = (): PrinterEndpoint => ({
  host: "",
  port: 9100,
  dots: 576,
  cut: true,
});
export function PrintingClient({
  data,
  userId,
}: {
  data: NetworkPrinting;
  userId: number;
}) {
  const router = useRouter();
  const [busy, startTransition] = useTransition();
  const [message, setMessage] = useState<{
    ok: boolean;
    message: string;
  } | null>(null);
  const [mode, setMode] = useState(data.mode);
  const [printers, setPrinters] = useState<
    Record<"caisse" | "cuisine", PrinterEndpoint>
  >({
    caisse: data.printers?.caisse ?? emptyEndpoint(),
    cuisine: data.printers?.cuisine ?? emptyEndpoint(),
  });
  const [duplicateId, setDuplicateId] = useState<number | null>(null);
  const [reason, setReason] = useState("");
  const duplicateKey = useRef<string | null>(null);
  const testKeys = useRef<Partial<Record<"caisse" | "cuisine", string>>>({});
  useEffect(() => {
    if (
      !data.jobs.some((job) =>
        ["pending", "processing", "sending"].includes(job.status),
      )
    )
      return;
    const timer = setInterval(() => router.refresh(), 1500);
    return () => clearInterval(timer);
  }, [data.jobs, router]);
  function run(action: () => Promise<{ ok: boolean; message: string }>) {
    startTransition(async () => {
      try {
        const result = await action();
        setMessage(result);
        if (result.ok) {
          setDuplicateId(null);
          duplicateKey.current = null;
          router.refresh();
        }
      } catch {
        setMessage({
          ok: false,
          message:
            "Connexion interrompue. Consultez le suivi avant de recommencer.",
        });
      }
    });
  }
  return (
    <div className="grid gap-6">
      <PageHeading>Impressions</PageHeading>
      {message && (
        <Alert
          variant={message.ok ? undefined : "error"}
          message={message.message}
        />
      )}
      <p className="text-sm text-muted-foreground">
        Bons cuisine vers Cuisine ; tickets de table, tickets à régler et reçus
        vers Caisse. « Transmis » confirme l’envoi réseau, pas la sortie du
        papier.
      </p>
      {data.can_configure && (
        <Card>
          <CardHeader>
            <CardTitle>Imprimantes du restaurant</CardTitle>
          </CardHeader>
          <CardContent>
            <form
              className="grid gap-5"
              onSubmit={(event) => {
                event.preventDefault();
                run(() =>
                  configurePrinting(
                    mode,
                    mode === "network" ||
                      (printers.caisse.host && printers.cuisine.host)
                      ? printers
                      : {},
                  ),
                );
              }}
            >
              <label
                htmlFor="printing-mode"
                className="grid max-w-md gap-2 text-sm"
              >
                Circuit d’impression
                <NativeSelect
                  id="printing-mode"
                  value={mode}
                  onChange={(event) =>
                    setMode(event.target.value as typeof mode)
                  }
                >
                  <option value="browser">
                    Navigateur / impression du poste
                  </option>
                  <option value="network">
                    Réseau centralisé sur le serveur
                  </option>
                </NativeSelect>
              </label>
              <div className="grid gap-5 md:grid-cols-2">
                {(["caisse", "cuisine"] as const).map((destination) => (
                  <fieldset
                    key={destination}
                    className="grid gap-3 rounded-xl border p-4"
                  >
                    <legend className="px-2 font-medium">
                      {destination === "caisse" ? "Caisse" : "Cuisine"}
                    </legend>
                    <label
                      htmlFor={`printer-${destination}-host`}
                      className="grid gap-2 text-sm"
                    >
                      Adresse IPv4 locale
                      <Input
                        id={`printer-${destination}-host`}
                        placeholder="192.168.1.50"
                        value={printers[destination].host}
                        required={mode === "network"}
                        onChange={(event) =>
                          setPrinters({
                            ...printers,
                            [destination]: {
                              ...printers[destination],
                              host: event.target.value,
                            },
                          })
                        }
                      />
                    </label>
                    <div className="grid grid-cols-2 gap-3">
                      <label
                        htmlFor={`printer-${destination}-port`}
                        className="grid gap-2 text-sm"
                      >
                        Port TCP
                        <Input
                          id={`printer-${destination}-port`}
                          type="number"
                          min={1}
                          max={65535}
                          required
                          value={printers[destination].port}
                          onChange={(event) =>
                            setPrinters({
                              ...printers,
                              [destination]: {
                                ...printers[destination],
                                port: Number(event.target.value),
                              },
                            })
                          }
                        />
                      </label>
                      <label
                        htmlFor={`printer-${destination}-dots`}
                        className="grid gap-2 text-sm"
                      >
                        Largeur
                        <NativeSelect
                          id={`printer-${destination}-dots`}
                          value={printers[destination].dots}
                          onChange={(event) =>
                            setPrinters({
                              ...printers,
                              [destination]: {
                                ...printers[destination],
                                dots: Number(event.target.value),
                              },
                            })
                          }
                        >
                          <option value={576}>80 mm / 576 points</option>
                          <option value={416}>58 mm / 416 points</option>
                        </NativeSelect>
                      </label>
                    </div>
                    <label className="flex items-center gap-2 text-sm">
                      <input
                        type="checkbox"
                        checked={printers[destination].cut}
                        onChange={(event) =>
                          setPrinters({
                            ...printers,
                            [destination]: {
                              ...printers[destination],
                              cut: event.target.checked,
                            },
                          })
                        }
                      />
                      Coupe automatique
                    </label>
                  </fieldset>
                ))}
              </div>
              <p className="text-sm text-muted-foreground">
                Pour les imprimantes ESC/POS compatibles, notamment les
                TM-T20III équipées d’une interface réseau. Relever l’IP dans la
                configuration de l’imprimante ou du routeur et lui réserver une
                adresse stable. Les imprimantes USB seules nécessitent le
                circuit du poste.
              </p>
              <p className="text-sm text-muted-foreground">
                Les demandes déjà enregistrées gardent leur ancienne
                destination. Une reprise ou un duplicata explicitement demandé
                utilisera la configuration actuelle. Le mode navigateur suspend
                les demandes réseau en attente ; leur reprise reste manuelle
                après réactivation.
              </p>
              <Button type="submit" disabled={busy} className="w-fit">
                Enregistrer la configuration
              </Button>
              {data.mode === "network" && (
                <p className="text-sm text-muted-foreground">
                  Enregistrez les paramètres avant de tester. Les tickets de
                  test utilisent les paramètres enregistrés.
                </p>
              )}
              {data.mode === "network" && (
                <div className="flex flex-wrap gap-2">
                  {(["caisse", "cuisine"] as const).map((destination) => (
                    <Button
                      key={destination}
                      type="button"
                      variant="outline"
                      disabled={busy}
                      onClick={() => {
                        let key = testKeys.current[destination];
                        if (!key) {
                          try {
                            key = createRequestKey();
                          } catch {
                            setMessage({
                              ok: false,
                              message:
                                "Ce navigateur ne peut pas générer de clé de test sécurisée.",
                            });
                            return;
                          }
                          testKeys.current[destination] = key;
                        }
                        run(async () => {
                          const result = await testNetworkPrinter(
                            destination,
                            key,
                          );
                          if (result.ok) delete testKeys.current[destination];
                          return result;
                        });
                      }}
                    >
                      Tester {destination === "caisse" ? "Caisse" : "Cuisine"}
                    </Button>
                  ))}
                </div>
              )}
            </form>
          </CardContent>
        </Card>
      )}
      <div className="flex flex-wrap items-center justify-between gap-3">
        <h2 className="text-lg font-semibold">50 dernières demandes</h2>
        <Button
          variant="outline"
          onClick={() => router.refresh()}
          disabled={busy}
        >
          <RefreshCw />
          Actualiser
        </Button>
      </div>
      {data.mode === "browser" && (
        <Alert message="Circuit navigateur actif. Les demandes réseau en attente restent suspendues." />
      )}
      {!data.jobs.length && (
        <p className="text-sm text-muted-foreground">
          Aucune demande réseau enregistrée.
        </p>
      )}
      <div className="grid gap-4 lg:grid-cols-2">
        {data.jobs.map((job) => (
          <Card key={job.id}>
            <CardContent className="grid gap-3">
              <div className="flex items-start justify-between gap-3">
                <div>
                  <h3 className="flex items-center gap-2 font-medium">
                    <Printer className="size-4" />
                    {job.destination === "cuisine" ? "Cuisine" : "Caisse"} —{" "}
                    {printDocumentLabels[job.document_type] ??
                      job.document_type}
                  </h3>
                  <p className="mt-1 text-sm">{job.reference}</p>
                  <p className="mt-1 break-all text-xs text-muted-foreground">
                    #{job.id} · {job.uuid}
                  </p>
                </div>
                <span className="rounded-full bg-muted px-3 py-1 text-xs">
                  {printStatusLabels[job.status] ?? job.status}
                </span>
              </div>
              <p className="text-xs text-muted-foreground">
                {new Date(job.created_at).toLocaleString("fr-FR")} ·{" "}
                {job.attempts} tentative(s)
                {job.original_id ? ` · Duplicata de #${job.original_id}` : ""}
              </p>
              {job.error && <Alert variant="error" message={job.error} />}
              {job.motif && <p className="text-sm">Motif : {job.motif}</p>}
              {job.user_id === userId && data.mode === "network" && (
                <div className="flex flex-wrap gap-2">
                  {["failed", "paused"].includes(job.status) && (
                    <Button
                      variant="outline"
                      disabled={busy}
                      onClick={() => {
                        if (
                          window.confirm(
                            "Vérifiez qu’aucune copie n’a déjà été imprimée. Envoyer avec l’imprimante actuellement configurée pour cette destination ?",
                          )
                        )
                          run(() => retryPrintJob(job.id));
                      }}
                    >
                      Réessayer l’envoi
                    </Button>
                  )}
                  {["sent", "uncertain"].includes(job.status) && (
                    <Button
                      variant="outline"
                      disabled={busy}
                      onClick={() => {
                        setDuplicateId(job.id);
                        setReason("");
                        duplicateKey.current = null;
                      }}
                    >
                      Demander un duplicata
                    </Button>
                  )}
                </div>
              )}
              {duplicateId === job.id && (
                <form
                  className="grid gap-3 border-t pt-3"
                  onSubmit={(event) => {
                    event.preventDefault();
                    if (
                      !window.confirm(
                        "J’ai contrôlé le papier. Envoyer un duplicata à la destination actuellement configurée ?",
                      )
                    )
                      return;
                    if (!duplicateKey.current) {
                      try {
                        duplicateKey.current = createRequestKey();
                      } catch {
                        setMessage({
                          ok: false,
                          message:
                            "Ce navigateur ne peut pas générer de clé de duplicata sécurisée.",
                        });
                        return;
                      }
                    }
                    const key = duplicateKey.current;
                    run(() => duplicatePrintJob(job.id, key, reason));
                  }}
                >
                  <p className="text-sm">
                    Contrôlez l’imprimante et le papier avant de confirmer. Un
                    envoi incertain peut déjà avoir produit un ticket.
                  </p>
                  <label
                    htmlFor={`duplicate-${job.id}`}
                    className="grid gap-2 text-sm"
                  >
                    Motif du duplicata
                    <Input
                      id={`duplicate-${job.id}`}
                      value={reason}
                      onChange={(event) => setReason(event.target.value)}
                      required
                      minLength={3}
                      maxLength={500}
                    />
                  </label>
                  <div className="flex gap-2">
                    <Button type="submit" disabled={busy}>
                      Confirmer le duplicata
                    </Button>
                    <Button
                      type="button"
                      variant="ghost"
                      disabled={busy}
                      onClick={() => setDuplicateId(null)}
                    >
                      Annuler
                    </Button>
                  </div>
                </form>
              )}
            </CardContent>
          </Card>
        ))}
      </div>
    </div>
  );
}
