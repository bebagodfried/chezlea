"use client";

import { ArrowDown, Minus, Plus, ShoppingCart, Trash2 } from "lucide-react";
import Image from "next/image";
import Link from "next/link";
import { useEffect, useMemo, useRef, useState, useTransition } from "react";
import { createPortal } from "react-dom";
import type { SubmitOrderResult } from "@/app/actions/orders";
import { EmptyView } from "@/components/orders/empty-view";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import {
  Card,
  CardContent,
  CardFooter,
  CardHeader,
} from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { NativeSelect } from "@/components/ui/native-select";
import { Filters } from "@/components/workspace/filters";
import { PageHeading } from "@/components/workspace/page-heading";
import { Pagination } from "@/components/workspace/pagination";
import {
  clearCart,
  clearSelectedTableId,
  enqueueOrder,
  type QueuedOrder,
  readCart,
  readCatalogCache,
  readSelectedTableId,
  writeCart,
  writeCatalogCache,
  writeSelectedTableId,
} from "@/lib/client-order-store";
import { submitOrderRequest } from "@/lib/order-transport";
import type { Article, Family, Order, Table } from "@/lib/ordering";
import { prepareOrderPrint } from "@/lib/receipt-printing";
import { createRequestKey } from "@/lib/request-key";
import { createOfflineStore } from "../../../../public/offline/store.mjs";

type Props = {
  complement?: Order;
  userId: number;
  families: Family[];
  articles: Article[];
  tables: Table[];
};

export function CreateOrderClient(props: Props) {
  const [catalog, setCatalog] = useState(props);

  useEffect(() => {
    const hasProps =
      props.articles.length > 0 ||
      props.tables.length > 0 ||
      props.families.length > 0;
    if (hasProps) {
      writeCatalogCache(props);
      setCatalog(props);
      return;
    }
    const cached = readCatalogCache();
    if (cached) setCatalog({ ...cached, userId: props.userId });
  }, [props]);

  const articles = catalog.articles;
  const families = catalog.families.filter((f) => f.active !== false);
  const tables = catalog.tables.filter(
    (t) =>
      (t.active !== false && t.available !== false) ||
      t.id === props.complement?.table_id,
  );
  const cartKey = props.complement
    ? `chezlea_complement_cart_${props.userId}_${props.complement.id}`
    : `chezlea_cart_${props.userId}`;
  const ticketRef = useRef<HTMLDivElement>(null);
  const [ticketActionTarget, setTicketActionTarget] =
    useState<HTMLElement | null>(null);
  useEffect(() => {
    setTicketActionTarget(document.getElementById("order-ticket-action"));
  }, []);
  const [cart, setCart] = useState<ReturnType<typeof readCart>>([]);
  const [selectedTableId, setSelectedTableId] = useState<number | "">("");
  useEffect(() => {
    try {
      let saved = readCart(cartKey);
      const legacy = props.complement
        ? null
        : (createOfflineStore(localStorage).draft(props.userId) as {
            items?: {
              article_id: number;
              name: string;
              price: number;
              quantity: number;
              commentaire?: string;
            }[];
            type?: "sur_place" | "a_emporter";
            tableId?: number;
            commentaire?: string;
            localId?: string;
          } | null);
      if (
        !localStorage.getItem(cartKey) &&
        legacy?.items &&
        !createOfflineStore(localStorage)
          .entries()
          .some((order) => order.localId === legacy.localId)
      ) {
        saved = legacy.items.map((item) => ({
          id: item.article_id,
          name: item.name,
          price: item.price,
          qty: item.quantity,
          commentaire: item.commentaire,
        }));
      }
      const details =
        JSON.parse(localStorage.getItem(`${cartKey}_details`) ?? "null") ??
        legacy;
      if (details?.type) setType(details.type);
      if (details?.commentaire) setCommentaire(details.commentaire);
      try {
        const marker = JSON.parse(
          localStorage.getItem(
            `${cartKey ?? "chezlea_cart"}_submitted_${props.userId}`,
          ) ?? "null",
        );
        const recorded =
          marker &&
          createOfflineStore(localStorage)
            .entries()
            .some(
              (order) =>
                order.localId === marker.id && order.ownerId === props.userId,
            );
        setCart(recorded && marker.cart === JSON.stringify(saved) ? [] : saved);
      } catch {
        setCart(saved);
      }
      setSelectedTableId(
        props.complement?.table_id ??
          details?.tableId ??
          readSelectedTableId() ??
          "",
      );
      setRestored(true);
    } catch {
      setError(
        "Le brouillon local ne peut pas être lu. Il est conservé ; contactez le responsable avant de poursuivre.",
      );
    }
  }, [cartKey, props.complement, props.userId]);
  const [filter, setFilter] = useState("");
  const [query, setQuery] = useState("");
  const [page, setPage] = useState(1);
  const [type, setType] = useState<"sur_place" | "a_emporter">(
    props.complement?.type ?? "sur_place",
  );
  const [commentaire, setCommentaire] = useState("");
  const [restored, setRestored] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(null);
  const [isPending, startTransition] = useTransition();

  useEffect(() => {
    if (!restored || props.complement || selectedTableId === "") return;
    if (!tables.some((table) => table.id === selectedTableId)) {
      setSelectedTableId("");
      clearSelectedTableId();
    }
  }, [props.complement, restored, selectedTableId, tables]);

  useEffect(() => {
    if (!restored) return;
    try {
      writeCart(cart, cartKey);
      localStorage.setItem(
        `${cartKey}_details`,
        JSON.stringify({ type, tableId: selectedTableId, commentaire }),
      );
    } catch {
      setError(
        "Le brouillon n’a pas pu être conservé sur cet appareil. Vérifiez le stockage avant de continuer.",
      );
    }
  }, [restored, cart, cartKey, type, selectedTableId, commentaire]);

  const pageSize = 9;

  const filtered = useMemo(() => {
    const available = articles.filter(
      (article) =>
        article.active !== false &&
        catalog.families.some(
          (f) => f.id === article.familly_id && f.active !== false,
        ),
    );
    const byFamily = filter
      ? available.filter((article) => {
          const family = families.find((f) => f.id === article.familly_id);
          return family?.name === filter;
        })
      : available;
    const q = query.trim().toLowerCase();
    if (!q) return byFamily;
    return byFamily.filter((a) => a.name.toLowerCase().includes(q));
  }, [articles, catalog.families, families, filter, query]);

  const showOfflineCatalog = articles.length === 0 && tables.length === 0;

  const totalPages = Math.max(1, Math.ceil(filtered.length / pageSize));
  const safePage = Math.min(page, totalPages);
  const visible = filtered.slice(
    (safePage - 1) * pageSize,
    safePage * pageSize,
  );
  const total = cart.reduce((sum, item) => sum + item.price * item.qty, 0);

  function persistCart(next: typeof cart) {
    try {
      writeCart(next, cartKey);
      setCart(next);
      localStorage.removeItem(`${cartKey}_submitted_${props.userId}`);
    } catch {
      setError(
        "Le panier n’a pas pu être sauvegardé sur cet appareil. Vérifiez le stockage avant de poursuivre.",
      );
    }
  }

  function add(article: Article) {
    const existing = cart.find((i) => i.id === article.id);
    const next = existing
      ? cart.map((i) => (i.id === article.id ? { ...i, qty: i.qty + 1 } : i))
      : [
          ...cart,
          { id: article.id, name: article.name, price: article.price, qty: 1 },
        ];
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
    if (
      type === "sur_place" &&
      !tables.some((table) => table.id === selectedTableId)
    ) {
      setError(
        "Cette table n’est plus disponible. Sélectionnez une autre table.",
      );
      return;
    }

    let cleIdempotence: string;
    try {
      cleIdempotence = createRequestKey();
    } catch {
      setError("Ce navigateur ne permet pas de sécuriser la commande.");
      return;
    }
    const payload = {
      owner_id: props.userId,
      order_id: props.complement?.id,
      cle_idempotence: cleIdempotence,
      type,
      table_id: type === "a_emporter" ? null : (selectedTableId as number),
      commentaire: commentaire.trim() || null,
      items: cart.map((item) => ({
        article_id: item.id,
        quantity: item.qty,
        commentaire: item.commentaire?.trim() || null,
        name: item.name,
        price: item.price,
      })),
    };

    const table = tables.find((t) => t.id === payload.table_id);
    const queued: QueuedOrder & { ownerId: number } = {
      ownerId: props.userId,
      localId: cleIdempotence,
      orderId: props.complement?.id,
      createdAt: new Date().toISOString(),
      tableId: payload.table_id,
      tableLabel: table?.label ?? null,
      type,
      commentaire: payload.commentaire,
      status: "queued",
      total,
      items: payload.items.map((item, idx) => ({ id: idx + 1, ...item })),
    };
    const markerKey = `${cartKey ?? "chezlea_cart"}_submitted_${props.userId}`;
    setCart([]);
    setCommentaire("");
    try {
      clearCart(cartKey);
    } catch {
      /* Le marqueur évite de renvoyer ce panier après un redémarrage. */
    }
    const print = prepareOrderPrint();
    startTransition(async () => {
      const store = createOfflineStore(localStorage);
      let result: SubmitOrderResult;
      try {
        result = await submitOrderRequest(payload);
      } catch {
        result = {
          ok: true as const,
          queued: true as const,
          message:
            "Envoi interrompu. La demande est conservée avec sa référence d’origine.",
        };
      }
      if (!result.ok && result.reason === "table_unavailable") {
        print.complete();
        localStorage.removeItem(markerKey);
        clearSelectedTableId();
        setSelectedTableId("");
        setCommentaire(payload.commentaire ?? "");
        writeCart(cart, cartKey);
        setCart(cart);
        setError(`${result.message} Choisissez une autre table.`);
        return;
      }
      if (result.ok && !result.queued) {
        localStorage.removeItem(markerKey);
        print.complete(result.printHref);
        window.location.assign(
          props.complement
            ? `/orders?order=${props.complement.id}&success=1`
            : "/orders?success=1",
        );
        return;
      }
      try {
        localStorage.setItem(
          markerKey,
          JSON.stringify({ id: cleIdempotence, cart: JSON.stringify(cart) }),
        );
        enqueueOrder(queued);
      } catch {
        print.complete();
        writeCart(cart, cartKey);
        setCart(cart);
        setError(
          "Impossible de conserver la commande sur cet appareil. Le panier est conservé ; vérifiez le stockage avant de réessayer.",
        );
        return;
      }
      if (!result.ok) {
        print.complete();
        store.update(cleIdempotence, props.userId, {
          errorKind: "rejected",
          lastError: result.message,
        });
        setError(
          `${result.message} La demande est conservée dans la file locale ; ne la ressaisissez pas.`,
        );
        return;
      }
      print.complete();
      store.update(cleIdempotence, props.userId, {
        errorKind: "network",
        lastError: result.message,
      });
      setNotice(result.message);
      window.location.assign("/orders?queued=1");
    });
  }

  return (
    <div className="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_360px]">
      <section className="grid min-w-0 gap-6">
        <PageHeading
          backHref={
            props.complement
              ? `/orders?order=${props.complement.id}`
              : "/orders"
          }
          backLabel="Retour aux commandes"
          filters={
            <Filters
              className="sm:justify-end"
              options={families.map((family) => family.name)}
              value={filter}
              label="Filtrer par famille"
              onChange={(value) => {
                setFilter(value);
                setPage(1);
              }}
            />
          }
        >
          {props.complement
            ? `Compléter la commande #${props.complement.id}`
            : "Passer commande"}
        </PageHeading>
        <Input
          type="search"
          aria-label="Filtrer les articles"
          placeholder="Rechercher un article…"
          value={query}
          onChange={(event) => {
            setQuery(event.target.value);
            setPage(1);
          }}
          className="h-10 max-w-md bg-white"
        />
        {showOfflineCatalog ? (
          <Alert message="Catalogue indisponible. Reconnectez-vous au réseau pour charger les articles." />
        ) : null}
        <div className="grid gap-4 sm:grid-cols-2 2xl:grid-cols-3">
          {visible.map((article) => (
            <Card key={article.id} className="gap-4 overflow-hidden py-0">
              <CardContent className="grid gap-4 p-4">
                <div className="flex items-center gap-3">
                  <Image
                    src={article.image || "/images/placeholder.jpg"}
                    unoptimized
                    alt=""
                    width={64}
                    height={64}
                    className="size-16 shrink-0 rounded-xl object-cover"
                  />
                  <div className="grid min-w-0 gap-1">
                    <h2
                      className="truncate text-sm font-semibold"
                      title={article.name}
                    >
                      {article.name}
                    </h2>
                    <p className="text-sm font-medium text-primary">
                      {article.price} Fr CFA
                    </p>
                  </div>
                </div>
                {article.description ? (
                  <p className="line-clamp-2 text-xs text-muted-foreground">
                    {article.description}
                  </p>
                ) : null}
                <Button
                  type="button"
                  variant="outline"
                  className="w-full"
                  onClick={() => add(article)}
                  disabled={article.stock !== null && article.stock <= 0}
                  aria-label={`Ajouter ${article.name}`}
                >
                  <Plus />
                  {article.stock !== null && article.stock <= 0
                    ? "Stock épuisé"
                    : "Ajouter"}
                </Button>
              </CardContent>
            </Card>
          ))}
          {!visible.length ? (
            <EmptyView content="article" message="Aucun article trouvé" />
          ) : null}
        </div>
        <Pagination page={safePage} pages={totalPages} onChange={setPage} />
      </section>
      {cart.length > 0 &&
        ticketActionTarget &&
        createPortal(
          <Button
            type="button"
            className="h-9 shrink-0 rounded-full px-3 sm:h-10 xl:hidden"
            aria-controls="order-ticket"
            aria-label={`Voir le ticket (${cart.reduce((sum, item) => sum + item.qty, 0)} articles)`}
            onClick={() => {
              ticketRef.current?.scrollIntoView({
                behavior: window.matchMedia("(prefers-reduced-motion: reduce)")
                  .matches
                  ? "auto"
                  : "smooth",
                block: "start",
              });
              ticketRef.current?.focus({ preventScroll: true });
            }}
          >
            <ArrowDown className="size-4" />
            Ticket ({cart.reduce((sum, item) => sum + item.qty, 0)})
          </Button>,
          ticketActionTarget,
        )}
      <Card
        id="order-ticket"
        ref={ticketRef}
        tabIndex={-1}
        role="region"
        aria-labelledby="order-ticket-title"
        className="scroll-mt-28 gap-0 focus-visible:outline-2 focus-visible:outline-primary xl:sticky xl:top-28"
      >
        <CardHeader className="flex-row items-center justify-between gap-3 border-b pb-5">
          <h2
            id="order-ticket-title"
            className="inline-flex items-center gap-2 font-semibold"
          >
            <ShoppingCart className="size-4" />
            {props.complement ? "Nouveau complément" : "Commande"}
          </h2>
          <span className="rounded-full bg-muted px-2 py-1 text-xs text-muted-foreground">
            {cart.reduce((sum, item) => sum + item.qty, 0)} article(s)
          </span>
        </CardHeader>
        <CardContent className="grid gap-5 py-5">
          <div className="max-h-80 overflow-y-auto" aria-live="polite">
            {cart.length ? (
              <div className="divide-y">
                {cart.map((item) => (
                  <div key={item.id} className="grid gap-3 py-3 first:pt-0">
                    <div className="flex items-start justify-between gap-3">
                      <h3 className="text-sm font-medium">{item.name}</h3>
                      <span className="shrink-0 text-sm tabular-nums">
                        {item.price * item.qty} Fr CFA
                      </span>
                    </div>
                    <Input
                      aria-label={`Commentaire pour ${item.name}`}
                      placeholder="Commentaire cuisine (optionnel)"
                      maxLength={1000}
                      value={item.commentaire ?? ""}
                      onChange={(event) =>
                        persistCart(
                          cart.map((line) =>
                            line.id === item.id
                              ? { ...line, commentaire: event.target.value }
                              : line,
                          ),
                        )
                      }
                    />
                    <div className="flex items-center justify-between gap-3">
                      <span className="text-xs text-muted-foreground">
                        {item.price} Fr CFA / unité
                      </span>
                      <div className="flex items-center gap-2">
                        <Button
                          type="button"
                          variant="outline"
                          size="icon-sm"
                          onClick={() => changeQty(item.id, -1)}
                          aria-label={`Diminuer ${item.name}`}
                        >
                          <Minus />
                        </Button>
                        <span className="min-w-4 text-center text-sm tabular-nums">
                          {item.qty}
                        </span>
                        <Button
                          type="button"
                          variant="outline"
                          size="icon-sm"
                          onClick={() => changeQty(item.id, 1)}
                          aria-label={`Augmenter ${item.name}`}
                        >
                          <Plus />
                        </Button>
                        <Button
                          type="button"
                          variant="ghost"
                          size="icon-sm"
                          className="text-destructive"
                          onClick={() => remove(item.id)}
                          aria-label={`Retirer ${item.name}`}
                        >
                          <Trash2 />
                        </Button>
                      </div>
                    </div>
                  </div>
                ))}
              </div>
            ) : (
              <p className="py-6 text-center text-sm leading-relaxed text-muted-foreground">
                Aucun article dans le panier.
                <br />
                Ajoutez des articles pour continuer.
              </p>
            )}
          </div>
          <div className="grid gap-4 border-t pt-5">
            {props.complement ? (
              <p className="text-sm text-muted-foreground">
                {props.complement.type === "a_emporter"
                  ? "À emporter"
                  : (props.complement.table ?? "Sur place")}{" "}
                · Un nouveau bon sera envoyé en caisse. Les lignes précédentes
                restent inchangées.
              </p>
            ) : (
              <div className="grid gap-2">
                <Label htmlFor="order-type">Type</Label>
                <NativeSelect
                  id="order-type"
                  value={type}
                  onChange={(event) =>
                    setType(event.target.value as "sur_place" | "a_emporter")
                  }
                >
                  <option value="sur_place">Sur place</option>
                  <option value="a_emporter">À emporter</option>
                </NativeSelect>
              </div>
            )}
            {type === "sur_place" && !props.complement ? (
              <div className="grid gap-2">
                <div className="flex items-center justify-between gap-2">
                  <Label htmlFor="order-table">Table</Label>
                  <Button
                    size="sm"
                    variant="ghost"
                    render={<Link href="/tables/create" />}
                    nativeButton={false}
                  >
                    <Plus className="size-4" /> Nouvelle table
                  </Button>
                </div>
                <NativeSelect
                  id="order-table"
                  value={selectedTableId}
                  onChange={(event) => onSelectTable(event.target.value)}
                >
                  <option value="">Sélectionner une table</option>
                  {tables.map((table) => (
                    <option key={table.id} value={table.id}>
                      {table.label}
                    </option>
                  ))}
                </NativeSelect>
              </div>
            ) : null}
            <div className="grid gap-2">
              <Label htmlFor="order-comment">Commentaire</Label>
              <Input
                id="order-comment"
                value={commentaire}
                onChange={(event) => setCommentaire(event.target.value)}
                placeholder="Optionnel"
              />
            </div>
          </div>
          <div className="flex justify-between gap-3 border-t pt-4 text-base font-semibold">
            <span>Total</span>
            <span className="tabular-nums">{total} XOF</span>
          </div>
          {error ? <Alert variant="error" message={error} /> : null}
          {notice ? <Alert message={notice} /> : null}
        </CardContent>
        <CardFooter className="border-t pt-5">
          <Button
            type="button"
            className="h-10 w-full"
            onClick={submit}
            disabled={!cart.length || isPending}
          >
            <ShoppingCart />
            {isPending
              ? "Envoi…"
              : props.complement
                ? "Valider le complément"
                : "Passer la commande"}
          </Button>
        </CardFooter>
      </Card>
    </div>
  );
}
