"use client";
import { Filter, Printer } from "lucide-react";
import { useState } from "react";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Card, CardContent } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { NativeSelect } from "@/components/ui/native-select";
import { PageHeading } from "./page-heading";
export function SalesClient() {
  const [notice, setNotice] = useState(false);
  return (
    <div className="grid gap-6">
      <div className="print:hidden">
        <PageHeading
          actions={
            <Button variant="outline" onClick={() => window.print()}>
              <Printer />
              Imprimer
            </Button>
          }
        >
          Historique des ventes
        </PageHeading>
      </div>
      <Card className="py-0 print:hidden">
        <CardContent className="p-4">
          <form
            className="flex flex-wrap items-center gap-3"
            onSubmit={(event) => {
              event.preventDefault();
              setNotice(true);
            }}
          >
            <div className="w-full sm:w-40">
              <NativeSelect name="period" aria-label="Période">
                <option value="">Toutes les périodes</option>
                <option value="today">Aujourd’hui</option>
              </NativeSelect>
            </div>
            <Input
              className="h-10 w-full sm:w-44"
              type="date"
              name="start_date"
              aria-label="Date de début"
            />
            <Input
              className="h-10 w-full sm:w-44"
              type="date"
              name="end_date"
              aria-label="Date de fin"
            />
            <Button type="submit" className="h-10">
              <Filter />
              Filtrer
            </Button>
          </form>
        </CardContent>
      </Card>
      {notice ? (
        <Alert message="Les filtres seront disponibles avec le raccordement du rapport des ventes." />
      ) : null}
      <Card className="gap-0 overflow-hidden py-0 print:border-0 print:shadow-none">
        <div className="overflow-x-auto">
          <table className="w-full min-w-[680px] text-left text-sm">
            <thead className="border-b bg-muted/40 text-muted-foreground">
              <tr>
                {[
                  "Famille",
                  "Article",
                  "Quantité vendue",
                  "Reste en stock",
                  "Chiffre d’affaires",
                ].map((label) => (
                  <th className="px-5 py-4 font-medium" key={label} scope="col">
                    {label}
                  </th>
                ))}
              </tr>
            </thead>
            <tbody>
              <tr>
                <td
                  colSpan={5}
                  className="px-5 py-12 text-center text-muted-foreground"
                >
                  Le rapport des ventes par article n’est pas encore disponible
                  dans l’API.
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <CardContent className="flex flex-wrap items-center justify-between gap-2 border-t p-5">
          <span className="text-muted-foreground">
            Total chiffre d’affaires
          </span>
          <strong className="text-lg tabular-nums">— FCFA</strong>
        </CardContent>
      </Card>
    </div>
  );
}
