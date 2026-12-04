"use client";

import { useEffect, useState } from "react";
import { useRouter } from "next/navigation";

import { EmptyView } from "@/components/orders/empty-view";
import { readCatalogCache, writeCatalogCache, writeSelectedTableId } from "@/lib/client-order-store";
import type { Table } from "@/lib/ordering";

export function TablesClient({ initialTables }: { initialTables: Table[] }) {
  const router = useRouter();
  const [tables, setTables] = useState(initialTables);
  const [page, setPage] = useState(1);

  useEffect(() => {
    if (initialTables.length > 0) {
      const cached = readCatalogCache();
      writeCatalogCache({ tables: initialTables, families: cached?.families ?? [], articles: cached?.articles ?? [] });
      setTables(initialTables);
      return;
    }
    const cached = readCatalogCache();
    if (cached?.tables?.length) setTables(cached.tables);
  }, [initialTables]);

  const pageSize = 9;
  const sorted = [...tables].sort((a, b) => b.id - a.id);
  const totalPages = Math.max(1, Math.ceil(sorted.length / pageSize));
  const safePage = Math.min(page, totalPages);
  const visible = sorted.slice((safePage - 1) * pageSize, safePage * pageSize);

  function selectTable(id: number) {
    writeSelectedTableId(id);
    router.push("/orders/create");
  }

  return (
    <div className="mx-auto max-w-7xl">
      <div className="mb-4 flex items-center gap-3">
        <h2 className="text-4xl font-bold text-[#1f2937]">Passe commande</h2>
      </div>
      <div className="mb-6 h-px w-full bg-black/10" />

      {tables.length === 0 ? (
        <div className="mb-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
          Tables indisponibles (API hors ligne). Reconnectez-vous pour charger la liste.
        </div>
      ) : null}

      <div className="grid gap-4 md:grid-cols-3">
        {visible.length > 0 ? (
          visible.map((table) => (
            <div key={table.id} className="rounded-[2rem] bg-white p-4 shadow-[1px_1px_2px_rgba(0,0,0,0.25)]">
              <div className="flex items-start justify-between">
                <h3 className="text-base font-bold text-gray-800">{table.label}</h3>
              </div>
              <p className="mt-1 min-h-6 text-base text-gray-600">{table.description || ""}</p>
              <div className="mt-3 flex items-center justify-end">
                <button
                  type="button"
                  onClick={() => selectTable(table.id)}
                  className="grid size-8 place-items-center rounded-full p-0 text-[#4caf50] transition-colors hover:bg-[#28a745] hover:text-white"
                  aria-label={`Sélectionner ${table.label}`}
                  title="Sélectionner la table"
                >
                  <svg viewBox="0 0 24 24" className="size-5 fill-none stroke-current stroke-2" aria-hidden="true">
                    <circle cx="12" cy="12" r="8" />
                    <path d="m8 12 3 3 5-6" />
                  </svg>
                </button>
              </div>
            </div>
          ))
        ) : (
          <EmptyView content="table" route={null} />
        )}
      </div>

      {totalPages > 1 ? (
        <div className="mt-8 flex items-center justify-center gap-2">
          <PagerButton page={safePage - 1} disabled={safePage <= 1} label="‹" onClick={setPage} />
          {Array.from({ length: totalPages }, (_, i) => i + 1).map((n) => (
            <PagerButton key={n} page={n} active={n === safePage} label={String(n)} onClick={setPage} />
          ))}
          <PagerButton page={safePage + 1} disabled={safePage >= totalPages} label="›" onClick={setPage} />
        </div>
      ) : null}
    </div>
  );
}

function PagerButton({ page, label, active, disabled, onClick }: { page: number; label: string; active?: boolean; disabled?: boolean; onClick: (n: number) => void }) {
  if (disabled) return <span className="grid size-9 place-items-center rounded-full text-gray-400">{label}</span>;
  return (
    <button type="button" onClick={() => onClick(page)} className={`grid size-9 place-items-center rounded-full text-sm ${active ? "font-semibold text-black" : "text-gray-500 hover:bg-white"}`}>
      {label}
    </button>
  );
}
