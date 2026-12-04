import type { Metadata } from "next";
import { Suspense } from "react";

import { setTableAction } from "@/app/actions/orders";
import { EmptyView } from "@/components/orders/empty-view";
import { listTables } from "@/lib/ordering";

export const metadata: Metadata = {
  title: "Passe commande",
};

export default function TablesPage({
  searchParams,
}: {
  searchParams: Promise<{ page?: string }>;
}) {
  return (
    <Suspense fallback={<TablesSkeleton />}>
      <TablesContent searchParams={searchParams} />
    </Suspense>
  );
}

async function TablesContent({
  searchParams,
}: {
  searchParams: Promise<{ page?: string }>;
}) {
  const { page } = await searchParams;
  const tables = await listTables();
  const currentPage = Math.max(1, Number(page ?? "1") || 1);
  const pageSize = 9;
  const sorted = [...tables].sort((a, b) => b.id - a.id);
  const totalPages = Math.max(1, Math.ceil(sorted.length / pageSize));
  const safePage = Math.min(currentPage, totalPages);
  const start = (safePage - 1) * pageSize;
  const visible = sorted.slice(start, start + pageSize);

  return (
    <div className="mx-auto max-w-7xl">
      <div className="mb-4 flex items-center gap-3">
        <h2 className="text-4xl font-bold text-[#1f2937]">Passe commande</h2>
      </div>
      <div className="mb-6 h-px w-full bg-black/10" />

      <div className="grid gap-4 md:grid-cols-3">
        {visible.length > 0 ? (
          visible.map((table) => (
            <div
              key={table.id}
              className="rounded-[2rem] bg-white p-4 shadow-[1px_1px_2px_rgba(0,0,0,0.25)]"
            >
              <div className="flex items-start justify-between">
                <h3 className="text-base font-bold text-gray-800">
                  {table.label}
                </h3>
              </div>

              <p className="mt-1 min-h-6 text-base text-gray-600">
                {table.description || ""}
              </p>

              <div className="mt-3 flex items-center justify-end">
                <form action={setTableAction}>
                  <input type="hidden" name="table_number" value={table.id} />
                  <button
                    type="submit"
                    className="grid size-8 place-items-center rounded-full p-0 text-[#4caf50] transition-colors hover:bg-[#28a745] hover:text-white"
                    aria-label={`Sélectionner ${table.label}`}
                    title="Sélectionner la table"
                  >
                    <svg
                      viewBox="0 0 24 24"
                      className="size-5 fill-none stroke-current stroke-2"
                      aria-hidden="true"
                    >
                      <circle cx="12" cy="12" r="8" />
                      <path d="m8 12 3 3 5-6" />
                    </svg>
                  </button>
                </form>
              </div>
            </div>
          ))
        ) : (
          <EmptyView content="table" route={null} />
        )}
      </div>

      {totalPages > 1 ? (
        <div className="mt-8 flex items-center justify-center gap-2">
          <PageLink page={safePage - 1} disabled={safePage <= 1} label="‹" />
          {Array.from({ length: totalPages }, (_, i) => i + 1).map((n) => (
            <PageLink
              key={n}
              page={n}
              active={n === safePage}
              label={String(n)}
            />
          ))}
          <PageLink
            page={safePage + 1}
            disabled={safePage >= totalPages}
            label="›"
          />
        </div>
      ) : null}
    </div>
  );
}

function TablesSkeleton() {
  return <div className="h-[50vh] animate-pulse rounded-3xl bg-white/70" />;
}

function PageLink({
  page,
  label,
  active,
  disabled,
}: {
  page: number;
  label: string;
  active?: boolean;
  disabled?: boolean;
}) {
  if (disabled) {
    return (
      <span className="grid size-9 place-items-center rounded-full text-gray-400">
        {label}
      </span>
    );
  }
  return (
    <a
      href={`/tables?page=${page}`}
      className={`grid size-9 place-items-center rounded-full text-sm ${
        active ? "font-semibold text-black" : "text-gray-500 hover:bg-white"
      }`}
    >
      {label}
    </a>
  );
}
