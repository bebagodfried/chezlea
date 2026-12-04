import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";

import {
  addToCartAction,
  getCart,
  getSelectedTableId,
  removeFromCartAction,
  storeOrderAction,
  updateCartAction,
} from "@/app/actions/orders";
import { EmptyView } from "@/components/orders/empty-view";
import { listArticles, listFamilies, listTables } from "@/lib/ordering";

export const metadata: Metadata = {
  title: "Passe commande",
};

type Search = {
  filtter?: string;
  page?: string;
  order?: string;
  error?: string;
  message?: string;
  success?: string;
};

export default function CreateOrderPage({
  searchParams,
}: {
  searchParams: Promise<Search>;
}) {
  return (
    <Suspense fallback={<CreateOrderSkeleton />}>
      <CreateOrderContent searchParams={searchParams} />
    </Suspense>
  );
}

async function CreateOrderContent({
  searchParams,
}: {
  searchParams: Promise<Search>;
}) {
  const params = await searchParams;
  const filtter = params.filtter ?? "";
  const currentPage = Math.max(1, Number(params.page ?? "1") || 1);
  const pageSize = 9;

  const [cart, selectedTableId, families, articles, tables] = await Promise.all(
    [
      getCart(),
      getSelectedTableId(),
      listFamilies(),
      listArticles(),
      listTables(),
    ],
  );

  const filtered = filtter
    ? articles.filter((article) => {
        const family = families.find((f) => f.id === article.familly_id);
        return family?.name === filtter;
      })
    : articles;
  const totalPages = Math.max(1, Math.ceil(filtered.length / pageSize));
  const safePage = Math.min(currentPage, totalPages);
  const start = (safePage - 1) * pageSize;
  const visible = filtered.slice(start, start + pageSize);
  const total = cart.reduce((sum, item) => sum + item.price * item.qty, 0);
  const selectedTable = tables.find((table) => table.id === selectedTableId);

  return (
    <div className="mx-auto flex max-w-[1600px] flex-col gap-6 xl:flex-row">
      <div className="min-w-0 flex-1">
        <div className="mb-4 flex items-center gap-3">
          <Link
            href="/orders"
            className="grid size-9 place-items-center rounded-full bg-white text-gray-700 shadow-[1px_1px_2px_rgba(0,0,0,0.25)]"
            aria-label="Retour"
          >
            <svg
              viewBox="0 0 24 24"
              className="size-5 fill-none stroke-current stroke-2"
              aria-hidden="true"
            >
              <path d="m15 18-6-6 6-6" />
            </svg>
          </Link>
          <h2 className="text-4xl font-bold text-[#1f2937]">Passe commande</h2>
        </div>

        <div className="mb-6 flex items-center gap-2 overflow-x-auto pb-1">
          <Link
            href="/orders/create"
            className={`whitespace-nowrap rounded-full px-4 py-2 text-sm ${
              !filtter
                ? "bg-[#03a9f4] text-black"
                : "border border-gray-200 bg-white text-black"
            }`}
          >
            Tous
          </Link>
          {families.map((family) => {
            const active = filtter === family.name;
            return (
              <Link
                key={family.id}
                href={`/orders/create?filtter=${encodeURIComponent(family.name)}&page=1`}
                className={`whitespace-nowrap rounded-full px-4 py-2 text-sm ${
                  active
                    ? "bg-[#03a9f4] text-black"
                    : "border border-gray-200 bg-white text-black"
                }`}
              >
                {family.name}
              </Link>
            );
          })}
        </div>

        <div className="mb-6 h-px w-full bg-black/10" />

        <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
          {visible.length > 0 ? (
            visible.map((article) => (
              <form
                key={article.id}
                action={addToCartAction}
                className="overflow-hidden rounded-[2rem] bg-white shadow-[1px_1px_2px_rgba(0,0,0,0.25)]"
              >
                <input type="hidden" name="article_id" value={article.id} />
                <input type="hidden" name="article_name" value={article.name} />
                <input
                  type="hidden"
                  name="article_price"
                  value={article.price}
                />
                {filtter ? (
                  <input type="hidden" name="filtter" value={filtter} />
                ) : null}
                <input type="hidden" name="page" value={String(safePage)} />
                <button type="submit" className="block w-full text-left">
                  <div className="relative h-56 bg-gray-200">
                    {/* biome-ignore lint/performance/noImgElement: local placeholder parity */}
                    <img
                      src={article.image ?? "/images/placeholder.jpg"}
                      alt={article.name}
                      className="h-full w-full object-cover"
                    />
                    {article.tag ? (
                      <span className="absolute top-2 right-2 rounded-full bg-[#80761e] px-2 py-1 text-xs font-bold text-white">
                        {article.tag}
                      </span>
                    ) : null}
                  </div>
                </button>
                <div className="p-4">
                  <div className="flex items-start justify-between gap-3">
                    <h3 className="line-clamp-1 text-base font-bold text-gray-800">
                      {article.name}
                    </h3>
                    <span className="shrink-0 font-bold text-[#665e18]">
                      {article.price}
                      <strong>xof</strong>
                    </span>
                  </div>
                  <p className="mt-1 min-h-6 text-base text-gray-600">
                    {article.description ?? ""}
                  </p>
                  <div className="mt-3 flex items-center justify-end">
                    <button
                      type="submit"
                      className="rounded-full bg-[#03a9f4] px-3 py-1 text-sm text-black transition-colors"
                    >
                      <span className="mr-1 inline-block">+</span>
                      Ajouter
                    </button>
                  </div>
                </div>
              </form>
            ))
          ) : (
            <div className="col-span-full">
              <EmptyView content="article" route={null} />
            </div>
          )}
        </div>

        {totalPages > 1 ? (
          <div className="mt-8 flex items-center justify-center gap-2">
            <PagerLink
              page={safePage - 1}
              disabled={safePage <= 1}
              label="‹"
              filtter={filtter}
            />
            {Array.from({ length: totalPages }, (_, i) => i + 1)
              .slice(Math.max(0, safePage - 3), Math.max(0, safePage - 3) + 6)
              .map((n) => (
                <PagerLink
                  key={n}
                  page={n}
                  active={n === safePage}
                  label={String(n)}
                  filtter={filtter}
                />
              ))}
            <PagerLink
              page={safePage + 1}
              disabled={safePage >= totalPages}
              label="›"
              filtter={filtter}
            />
          </div>
        ) : null}
      </div>

      <aside className="w-full xl:w-[420px] xl:shrink-0">
        <div className="sticky top-4 rounded-[2rem] bg-white p-6 shadow-[1px_1px_2px_rgba(0,0,0,0.25)]">
          <div className="mb-3">
            <div className="flex items-center justify-between">
              <h2 className="text-base font-bold text-gray-800">Commande</h2>
              <span className="text-sm text-gray-500">
                <span>{cart.length}</span> article(s)
              </span>
            </div>

            <div className="mt-4 max-h-96 space-y-3 overflow-y-auto">
              {cart.length > 0 ? (
                cart.map((item) => (
                  <div
                    key={item.id}
                    className="flex items-center justify-between rounded-lg p-3 transition-colors"
                  >
                    <div>
                      <h4 className="text-base text-gray-900">{item.name}</h4>
                      <p className="font-bold text-[#665e18]">
                        {item.price}
                        <strong>Fr CFA</strong>
                      </p>
                    </div>
                    <div className="flex items-center gap-2">
                      <form action={updateCartAction}>
                        <input
                          type="hidden"
                          name="article_id"
                          value={item.id}
                        />
                        <input type="hidden" name="action" value="decrease" />
                        {filtter ? (
                          <input type="hidden" name="filtter" value={filtter} />
                        ) : null}
                        <input
                          type="hidden"
                          name="page"
                          value={String(safePage)}
                        />
                        <button
                          type="submit"
                          className="grid size-8 place-items-center rounded-full border border-gray-300 bg-transparent p-0 text-gray-500 shadow-[1px_1px_2px_rgba(0,0,0,0.25)] hover:text-[#665e18]"
                          aria-label="Diminuer"
                        >
                          <span className="text-xs">−</span>
                        </button>
                      </form>

                      <span className="grid size-8 place-items-center">
                        {item.qty}
                      </span>

                      <form action={updateCartAction}>
                        <input
                          type="hidden"
                          name="article_id"
                          value={item.id}
                        />
                        <input type="hidden" name="action" value="increase" />
                        {filtter ? (
                          <input type="hidden" name="filtter" value={filtter} />
                        ) : null}
                        <input
                          type="hidden"
                          name="page"
                          value={String(safePage)}
                        />
                        <button
                          type="submit"
                          className="grid size-8 place-items-center rounded-full border border-gray-300 bg-transparent p-0 text-gray-500 shadow-[1px_1px_2px_rgba(0,0,0,0.25)] hover:text-[#665e18]"
                          aria-label="Augmenter"
                        >
                          <span className="text-sm">+</span>
                        </button>
                      </form>

                      <form action={removeFromCartAction}>
                        <input
                          type="hidden"
                          name="article_id"
                          value={item.id}
                        />
                        {filtter ? (
                          <input type="hidden" name="filtter" value={filtter} />
                        ) : null}
                        <input
                          type="hidden"
                          name="page"
                          value={String(safePage)}
                        />
                        <button
                          type="submit"
                          className="ml-2 grid size-8 place-items-center bg-transparent p-0 text-[#dc3545] hover:scale-110"
                          aria-label="Supprimer"
                        >
                          <svg
                            viewBox="0 0 24 24"
                            className="size-4 fill-current"
                            aria-hidden="true"
                          >
                            <path d="M9 3h6l1 2h4v2H4V5h4l1-2Zm1 6h2v8h-2V9Zm4 0h2v8h-2V9ZM7 9h2v8H7V9Z" />
                          </svg>
                        </button>
                      </form>
                    </div>
                  </div>
                ))
              ) : (
                <EmptyView content="commande" route={null} />
              )}
            </div>
          </div>

          <div className="my-4 h-px bg-black/10" />

          <div className="py-2">
            <div className="mt-4 flex items-center justify-between text-lg font-bold">
              <span>Total</span>
              <span>
                {total}
                <strong>xof</strong>
              </span>
            </div>
          </div>

          <form action={storeOrderAction} className="mt-4 grid gap-3">
            {params.error === "table" ? (
              <p className="text-sm text-[#dc3545]">
                Sélectionnez une table pour une commande sur place.
              </p>
            ) : null}
            {params.error === "cart" ? (
              <p className="text-sm text-[#dc3545]">
                Ajoutez des articles avant de valider.
              </p>
            ) : null}
            {params.error === "api" && params.message ? (
              <p className="text-sm text-[#dc3545]">{params.message}</p>
            ) : null}

            <label htmlFor="type" className="text-sm font-medium text-gray-700">
              Type de commande
            </label>
            <select
              id="type"
              name="type"
              defaultValue="sur_place"
              className="h-10 rounded-lg border border-gray-300 bg-white px-3 text-sm"
            >
              <option value="sur_place">Sur place</option>
              <option value="a_emporter">À emporter</option>
            </select>

            <label
              htmlFor="table_id"
              className="text-sm font-medium text-gray-700"
            >
              Table (sur place)
            </label>
            <select
              id="table_id"
              name="table_id"
              defaultValue={selectedTableId ? String(selectedTableId) : ""}
              className="h-10 rounded-lg border border-gray-300 bg-white px-3 text-sm"
            >
              <option value="">Sélectionner une table</option>
              {tables
                .slice()
                .sort((a, b) => a.label.localeCompare(b.label))
                .map((table) => (
                  <option key={table.id} value={table.id}>
                    {table.label}
                  </option>
                ))}
            </select>

            <label
              htmlFor="commentaire"
              className="text-sm font-medium text-gray-700"
            >
              Commentaire pour la cuisine
            </label>
            <textarea
              id="commentaire"
              name="commentaire"
              maxLength={1000}
              className="min-h-24 rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm"
            />

            <button
              type="submit"
              disabled={cart.length <= 0}
              className="w-full rounded-lg bg-black px-4 py-3 font-bold text-white transition-colors disabled:cursor-not-allowed disabled:opacity-50"
            >
              Valider la commande
            </button>
          </form>

          {selectedTable ? (
            <p className="mt-3 text-xs text-gray-500">
              Table sélectionnée : {selectedTable.label}
            </p>
          ) : null}
        </div>
      </aside>
    </div>
  );
}

function CreateOrderSkeleton() {
  return <div className="h-[60vh] animate-pulse rounded-3xl bg-white/70" />;
}

function PagerLink({
  page,
  label,
  filtter,
  active,
  disabled,
}: {
  page: number;
  label: string;
  filtter: string;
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
  const params = new URLSearchParams();
  if (filtter) params.set("filtter", filtter);
  params.set("page", String(page));
  return (
    <a
      href={`/orders/create?${params.toString()}`}
      className={`grid size-9 place-items-center rounded-full text-sm ${
        active ? "font-semibold text-black" : "text-gray-500 hover:bg-white"
      }`}
    >
      {label}
    </a>
  );
}
