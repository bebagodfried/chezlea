"use client";

import Link from "next/link";
import { useEffect, useMemo, useState, useTransition } from "react";
import { useRouter } from "next/navigation";

import { submitOrderAction } from "@/app/actions/orders";
import { EmptyView } from "@/components/orders/empty-view";
import {
  clearCart,
  enqueueOrder,
  readCart,
  readCatalogCache,
  readSelectedTableId,
  writeCart,
  writeCatalogCache,
  writeSelectedTableId,
  type QueuedOrder,
} from "@/lib/client-order-store";
import type { Article, Family, Table } from "@/lib/ordering";

type Props = {
  families: Family[];
  articles: Article[];
  tables: Table[];
};

export function CreateOrderClient(props: Props) {
  const [catalog, setCatalog] = useState(props);

  useEffect(() => {
    const hasProps = props.articles.length > 0 || props.tables.length > 0 || props.families.length > 0;
    if (hasProps) {
      writeCatalogCache(props);
      setCatalog(props);
      return;
    }
    const cached = readCatalogCache();
    if (cached) setCatalog(cached);
  }, [props]);

  const { families, articles, tables } = catalog;
  const router = useRouter();
  const [cart, setCart] = useState(() => readCart());
  const [selectedTableId, setSelectedTableId] = useState<number | "">(() => {
    const id = readSelectedTableId();
    return id ?? "";
  });
  const [filter, setFilter] = useState("");
  const [query, setQuery] = useState("");
  const [page, setPage] = useState(1);
  const [type, setType] = useState<"sur_place" | "a_emporter">("sur_place");
  const [commentaire, setCommentaire] = useState("");
  const [error, setError] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(null);
  const [isPending, startTransition] = useTransition();

  const pageSize = 9;

  const filtered = useMemo(() => {
    const byFamily = filter
      ? articles.filter((article) => {
          const family = families.find((f) => f.id === article.familly_id);
          return family?.name === filter;
        })
      : articles;
    const q = query.trim().toLowerCase();
    if (!q) return byFamily;
    return byFamily.filter((a) => a.name.toLowerCase().includes(q));
  }, [articles, families, filter, query]);

  const showOfflineCatalog = articles.length === 0 && tables.length === 0;

  const totalPages = Math.max(1, Math.ceil(filtered.length / pageSize));
  const safePage = Math.min(page, totalPages);
  const visible = filtered.slice((safePage - 1) * pageSize, safePage * pageSize);
  const total = cart.reduce((sum, item) => sum + item.price * item.qty, 0);

  function persistCart(next: typeof cart) {
    setCart(next);
    writeCart(next);
  }

  function add(article: Article) {
    const existing = cart.find((i) => i.id === article.id);
    const next = existing
      ? cart.map((i) => (i.id === article.id ? { ...i, qty: i.qty + 1 } : i))
      : [...cart, { id: article.id, name: article.name, price: article.price, qty: 1 }];
    persistCart(next);
  }

  function changeQty(id: number, delta: number) {
    const next = cart
      .map((i) => (i.id === id ? { ...i, qty: i.qty + delta } : i))
      .filter((i) => i.qty > 0);
    persistCart(next);
  }

  function remove(id: number) {
    persistCart(cart.filter((i) => i.id !== id));
  }

  function onSelectTable(value: string) {
    const n = value ? Number(value) : "";
    setSelectedTableId(n);
    if (typeof n === "number") writeSelectedTableId(n);
  }

  function submit() {
    setError(null);
    setNotice(null);
    if (cart.length === 0) {
      setError("Ajoutez des articles avant de valider.");
      return;
    }
    if (type === "sur_place" && !selectedTableId) {
      setError("Sélectionnez une table pour une commande sur place.");
      return;
    }

    const payload = {
      type,
      table_id: type === "a_emporter" ? null : (selectedTableId as number),
      commentaire: commentaire.trim() || null,
      items: cart.map((item) => ({
        article_id: item.id,
        quantity: item.qty,
        name: item.name,
        price: item.price,
      })),
    };

    startTransition(async () => {
      const result = await submitOrderAction(payload);
      if (!result.ok) {
        setError(result.message);
        return;
      }
      if (result.queued) {
        const table = tables.find((t) => t.id === payload.table_id);
        const queued: QueuedOrder = {
          localId: crypto.randomUUID(),
          createdAt: new Date().toISOString(),
          tableId: payload.table_id,
          tableLabel: table?.label ?? null,
          type,
          commentaire: payload.commentaire,
          status: "queued",
          total,
          items: payload.items.map((item, idx) => ({
            id: idx + 1,
            article_id: item.article_id,
            name: item.name,
            quantity: item.quantity,
            price: item.price,
          })),
        };
        enqueueOrder(queued);
        clearCart();
        setCart([]);
        setNotice(result.message);
        router.push("/orders?queued=1");
        return;
      }
      clearCart();
      setCart([]);
      router.push("/orders?success=1");
      router.refresh();
    });
  }

  return (
    <div className="mx-auto flex max-w-[1600px] flex-col gap-6 xl:flex-row">
      <div className="min-w-0 flex-1">
        <div className="mb-4 flex items-center gap-3">
          <Link
            href="/orders"
            className="grid size-9 place-items-center rounded-full bg-white text-gray-700 shadow-[1px_1px_2px_rgba(0,0,0,0.25)]"
            aria-label="Retour"
          >
            <svg viewBox="0 0 24 24" className="size-5 fill-none stroke-current stroke-2" aria-hidden="true">
              <path d="m15 18-6-6 6-6" />
            </svg>
          </Link>
          <h2 className="text-4xl font-bold text-[#1f2937]">Passe commande</h2>
        </div>
        {showOfflineCatalog ? (
          <div className="mb-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
            Catalogue indisponible (API hors ligne). Reconnectez-vous au réseau pour charger les articles.
          </div>
        ) : null}

        <div className="mb-4 flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
          <div className="flex items-center gap-2 overflow-x-auto pb-1">
            <button
              type="button"
              onClick={() => { setFilter(""); setPage(1); }}
              className={`whitespace-nowrap rounded-full px-4 py-2 text-sm ${
                !filter ? "bg-[#03a9f4] text-black" : "border border-gray-200 bg-white text-black"
              }`}
            >
              Tous
            </button>
            {families.map((family) => {
              const active = filter === family.name;
              return (
                <button
                  key={family.id}
                  type="button"
                  onClick={() => { setFilter(family.name); setPage(1); }}
                  className={`whitespace-nowrap rounded-full px-4 py-2 text-sm ${
                    active ? "bg-[#03a9f4] text-black" : "border border-gray-200 bg-white text-black"
                  }`}
                >
                  {family.name}
                </button>
              );
            })}
          </div>
          <input
            value={query}
            onChange={(e) => { setQuery(e.target.value); setPage(1); }}
            placeholder="Filtrer un article..."
            className="h-10 w-full max-w-xs rounded-full border border-gray-200 bg-white px-4 text-sm outline-none"
          />
        </div>

        <div className="mb-6 h-px w-full bg-black/10" />

        <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
          {visible.length > 0 ? (
            visible.map((article) => (
              <div
                key={article.id}
                className="overflow-hidden rounded-[2rem] bg-white shadow-[1px_1px_2px_rgba(0,0,0,0.25)]"
              >
                <button type="button" onClick={() => add(article)} className="block w-full text-left">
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
                    <h3 className="line-clamp-1 text-base font-bold text-gray-800">{article.name}</h3>
                    <span className="shrink-0 font-bold text-[#665e18]">
                      {article.price}
                      <strong>xof</strong>
                    </span>
                  </div>
                  <p className="mt-1 min-h-6 text-base text-gray-600">{article.description ?? ""}</p>
                  <div className="mt-3 flex items-center justify-end">
                    <button
                      type="button"
                      onClick={() => add(article)}
                      className="rounded-full bg-[#03a9f4] px-3 py-1 text-sm text-black transition-colors"
                    >
                      <span className="mr-1 inline-block">+</span>
                      Ajouter
                    </button>
                  </div>
                </div>
              </div>
            ))
          ) : (
            <div className="col-span-full">
              <EmptyView content="article" route={null} />
            </div>
          )}
        </div>

        {totalPages > 1 ? (
          <div className="mt-8 flex items-center justify-center gap-2">
            <PagerButton page={safePage - 1} disabled={safePage <= 1} label="‹" onClick={setPage} />
            {Array.from({ length: totalPages }, (_, i) => i + 1)
              .slice(Math.max(0, safePage - 3), Math.max(0, safePage - 3) + 6)
              .map((n) => (
                <PagerButton key={n} page={n} active={n === safePage} label={String(n)} onClick={setPage} />
              ))}
            <PagerButton page={safePage + 1} disabled={safePage >= totalPages} label="›" onClick={setPage} />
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
                  <div key={item.id} className="flex items-center justify-between rounded-lg p-3 transition-colors">
                    <div>
                      <h4 className="text-base text-gray-900">{item.name}</h4>
                      <p className="font-bold text-[#665e18]">
                        {item.price}
                        <strong>Fr CFA</strong>
                      </p>
                    </div>
                    <div className="flex items-center gap-2">
                      <button
                        type="button"
                        onClick={() => changeQty(item.id, -1)}
                        className="grid size-8 place-items-center rounded-full border border-gray-300 bg-transparent p-0 text-gray-500 shadow-[1px_1px_2px_rgba(0,0,0,0.25)] hover:text-[#665e18]"
                        aria-label="Diminuer"
                      >
                        <span className="text-xs">−</span>
                      </button>
                      <span className="grid size-8 place-items-center">{item.qty}</span>
                      <button
                        type="button"
                        onClick={() => changeQty(item.id, 1)}
                        className="grid size-8 place-items-center rounded-full border border-gray-300 bg-transparent p-0 text-gray-500 shadow-[1px_1px_2px_rgba(0,0,0,0.25)] hover:text-[#665e18]"
                        aria-label="Augmenter"
                      >
                        <span className="text-sm">+</span>
                      </button>
                      <button
                        type="button"
                        onClick={() => remove(item.id)}
                        className="ml-2 grid size-8 place-items-center bg-transparent p-0 text-[#dc3545] hover:scale-110"
                        aria-label="Supprimer"
                      >
                        <svg viewBox="0 0 24 24" className="size-4 fill-current" aria-hidden="true">
                          <path d="M9 3h6l1 2h4v2H4V5h4l1-2Zm1 6h2v8h-2V9Zm4 0h2v8h-2V9ZM7 9h2v8H7V9Z" />
                        </svg>
                      </button>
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

          <div className="mt-4 grid gap-3">
            {error ? <p className="text-sm text-[#dc3545]">{error}</p> : null}
            {notice ? <p className="text-sm text-emerald-700">{notice}</p> : null}

            <label htmlFor="type" className="text-sm font-medium text-gray-700">Type de commande</label>
            <select
              id="type"
              value={type}
              onChange={(e) => setType(e.target.value as "sur_place" | "a_emporter")}
              className="h-10 rounded-lg border border-gray-300 bg-white px-3 text-sm"
            >
              <option value="sur_place">Sur place</option>
              <option value="a_emporter">À emporter</option>
            </select>

            <label htmlFor="table_id" className="text-sm font-medium text-gray-700">Table (sur place)</label>
            <select
              id="table_id"
              value={selectedTableId}
              onChange={(e) => onSelectTable(e.target.value)}
              className="h-10 rounded-lg border border-gray-300 bg-white px-3 text-sm"
            >
              <option value="">Sélectionner une table</option>
              {tables
                .slice()
                .sort((a, b) => a.label.localeCompare(b.label))
                .map((table) => (
                  <option key={table.id} value={table.id}>{table.label}</option>
                ))}
            </select>

            <label htmlFor="commentaire" className="text-sm font-medium text-gray-700">Commentaire pour la cuisine</label>
            <textarea
              id="commentaire"
              value={commentaire}
              onChange={(e) => setCommentaire(e.target.value)}
              maxLength={1000}
              className="min-h-24 rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm"
            />

            <button
              type="button"
              onClick={submit}
              disabled={cart.length <= 0 || isPending}
              className="w-full rounded-lg bg-black px-4 py-3 font-bold text-white transition-colors disabled:cursor-not-allowed disabled:opacity-50"
            >
              {isPending ? "Envoi..." : "Valider la commande"}
            </button>
          </div>

          {typeof selectedTableId === "number" ? (
            <p className="mt-3 text-xs text-gray-500">
              Table sélectionnée : {tables.find((t) => t.id === selectedTableId)?.label ?? selectedTableId}
            </p>
          ) : null}
        </div>
      </aside>
    </div>
  );
}

function PagerButton({
  page,
  label,
  active,
  disabled,
  onClick,
}: {
  page: number;
  label: string;
  active?: boolean;
  disabled?: boolean;
  onClick: (page: number) => void;
}) {
  if (disabled) {
    return <span className="grid size-9 place-items-center rounded-full text-gray-400">{label}</span>;
  }
  return (
    <button
      type="button"
      onClick={() => onClick(page)}
      className={`grid size-9 place-items-center rounded-full text-sm ${
        active ? "font-semibold text-black" : "text-gray-500 hover:bg-white"
      }`}
    >
      {label}
    </button>
  );
}
