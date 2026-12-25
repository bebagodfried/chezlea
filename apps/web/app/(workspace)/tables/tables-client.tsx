"use client";

import { ArrowRight, Utensils } from "lucide-react";
import { useRouter } from "next/navigation";
import { useEffect, useState } from "react";
import { EmptyView } from "@/components/orders/empty-view";
import { Button } from "@/components/ui/button";
import { Card, CardContent } from "@/components/ui/card";
import { NativeSelect } from "@/components/ui/native-select";
import { CatalogDefinitionEditor } from "@/components/workspace/catalog-definition-editor";
import { PageHeading } from "@/components/workspace/page-heading";
import { Pagination } from "@/components/workspace/pagination";

import {
  readCatalogCache,
  writeCatalogCache,
  writeSelectedTableId,
} from "@/lib/client-order-store";
import type { Table } from "@/lib/ordering";

export function TablesClient({
  initialTables,
  canManage = false,
  canCreateOrder = false,
}: {
  initialTables: Table[];
  canManage?: boolean;
  canCreateOrder?: boolean;
}) {
  const router = useRouter();
  const [tables, setTables] = useState(initialTables);
  const [status, setStatus] = useState("active");
  const [page, setPage] = useState(1);

  useEffect(() => {
    if (initialTables.length > 0) {
      const cached = readCatalogCache();
      writeCatalogCache({
        tables: initialTables,
        families: cached?.families ?? [],
        articles: cached?.articles ?? [],
      });
      setTables(initialTables);
      return;
    }
    const cached = readCatalogCache();
    if (cached?.tables?.length) setTables(cached.tables);
  }, [initialTables]);

  const pageSize = 9;
  const sorted = tables
    .filter((t) =>
      canManage
        ? status === "all" || (t.active !== false) === (status === "active")
        : t.active !== false,
    )
    .sort((a, b) => a.label.localeCompare(b.label, "fr", { numeric: true }));
  const totalPages = Math.max(1, Math.ceil(sorted.length / pageSize));
  const safePage = Math.min(page, totalPages);
  const visible = sorted.slice((safePage - 1) * pageSize, safePage * pageSize);

  function selectTable(id: number) {
    if (!canCreateOrder) return;
    writeSelectedTableId(id);
    router.push("/orders/create");
  }

  return (
    <div className="grid gap-6">
      <PageHeading
        filters={
          canManage && (
            <div className="flex justify-end">
              <NativeSelect
                aria-label="Filtrer les tables par statut"
                value={status}
                onChange={(event) => {
                  setStatus(event.target.value);
                  setPage(1);
                }}
              >
                <option value="active">Tables actives</option>
                <option value="inactive">Tables désactivées</option>
                <option value="all">Toutes les tables</option>
              </NativeSelect>
            </div>
          )
        }
      >
        Gestion des tables
      </PageHeading>
      <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
        {visible.map((table) => (
          <Card key={table.id} className="gap-0 py-0">
            <CardContent className="flex min-h-28 items-center justify-between gap-4 p-5">
              <Button
                variant="ghost"
                className="h-auto min-w-0 flex-1 justify-start gap-3 p-0 text-left hover:bg-transparent hover:text-primary"
                disabled={
                  table.active === false ||
                  table.available === false ||
                  !canCreateOrder
                }
                onClick={() => selectTable(table.id)}
                title={`Passer commande : ${table.label}`}
              >
                <span className="grid size-10 shrink-0 place-items-center rounded-xl bg-primary/10 text-primary">
                  <Utensils className="size-5" />
                </span>
                <span className="grid min-w-0 gap-1">
                  <span className="truncate font-semibold">{table.label}</span>
                  {table.active === false && (
                    <span className="text-xs text-muted-foreground">
                      Désactivée
                    </span>
                  )}
                  {table.active !== false && table.available === false && (
                    <span className="text-xs text-muted-foreground">
                      Occupée
                    </span>
                  )}
                  {table.description && (
                    <span className="truncate text-xs font-normal text-muted-foreground">
                      {table.description}
                    </span>
                  )}
                </span>
                <ArrowRight className="ml-auto size-4 shrink-0 text-muted-foreground" />
              </Button>
              {canManage && (
                <CatalogDefinitionEditor kind="table" value={table} />
              )}
            </CardContent>
          </Card>
        ))}
        {!visible.length ? (
          <EmptyView
            content="table"
            message="Aucune table ne correspond à la sélection."
          />
        ) : null}
      </div>
      <Pagination page={safePage} pages={totalPages} onChange={setPage} />
    </div>
  );
}
