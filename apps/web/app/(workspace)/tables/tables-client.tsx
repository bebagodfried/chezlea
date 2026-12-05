"use client";

import { ArrowRight, Trash2, Utensils } from "lucide-react";
import { useRouter } from "next/navigation";
import { useEffect, useState } from "react";
import { EmptyView } from "@/components/orders/empty-view";
import { Button } from "@/components/ui/button";
import { Card, CardContent } from "@/components/ui/card";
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
}: {
  initialTables: Table[];
  canManage?: boolean;
}) {
  const router = useRouter();
  const [tables, setTables] = useState(initialTables);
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
  const sorted = [...tables].sort((a, b) =>
    a.label.localeCompare(b.label, "fr", { numeric: true }),
  );
  const totalPages = Math.max(1, Math.ceil(sorted.length / pageSize));
  const safePage = Math.min(page, totalPages);
  const visible = sorted.slice((safePage - 1) * pageSize, safePage * pageSize);

  function selectTable(id: number) {
    writeSelectedTableId(id);
    router.push("/orders/create");
  }

  return (
    <div className="grid gap-6">
      <PageHeading>Gestion des tables</PageHeading>
      <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
        {visible.map((table) => (
          <Card key={table.id} className="gap-0 py-0">
            <CardContent className="flex min-h-28 items-center justify-between gap-4 p-5">
              <Button
                variant="ghost"
                className="h-auto min-w-0 flex-1 justify-start gap-3 p-0 text-left hover:bg-transparent hover:text-primary"
                onClick={() => selectTable(table.id)}
                title={`Passer commande : ${table.label}`}
              >
                <span className="grid size-10 shrink-0 place-items-center rounded-xl bg-sky-50 text-sky-600">
                  <Utensils className="size-5" />
                </span>
                <span className="truncate font-semibold">{table.label}</span>
                <ArrowRight className="ml-auto size-4 shrink-0 text-muted-foreground" />
              </Button>
              {canManage ? (
                <Button
                  variant="ghost"
                  size="icon-sm"
                  className="text-destructive"
                  disabled
                  aria-label={`Supprimer ${table.label} (indisponible)`}
                  title="La suppression des tables n’est pas encore disponible dans l’API."
                >
                  <Trash2 />
                </Button>
              ) : null}
            </CardContent>
          </Card>
        ))}
        {!tables.length ? (
          <EmptyView
            content="table"
            message="Aucune table disponible. Vérifiez la connexion à l’API."
          />
        ) : null}
      </div>
      <Pagination page={safePage} pages={totalPages} onChange={setPage} />
    </div>
  );
}
