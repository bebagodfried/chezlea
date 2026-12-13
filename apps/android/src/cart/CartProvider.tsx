import React, {
  createContext,
  useCallback,
  useContext,
  useEffect,
  useMemo,
  useState,
} from 'react';
import type { Article } from '../types';
import { useActiveAuth } from '../auth/AuthProvider';
import type { CartDraft } from '../storage/kv';
import { cartTotals } from '../domain/cart';

export type CartLine = CartDraft['items'][number];
export type CartScopeDefaults = {
  type?: 'sur_place' | 'a_emporter';
  tableId?: number | null;
};

type CartContextValue = {
  scope: string;
  draft: CartDraft;
  ready: boolean;
  totalCentimes: number;
  itemCount: number;
  isComplement: boolean;
  complementOrderId: number | null;
  openScope: (scope: string, defaults?: CartScopeDefaults) => Promise<void>;
  addArticle: (article: Article, quantity?: number) => void;
  setQuantity: (articleId: number, quantity: number) => void;
  setLineComment: (articleId: number, comment: string) => void;
  removeLine: (articleId: number) => void;
  setComment: (comment: string) => void;
  setType: (type: 'sur_place' | 'a_emporter') => void;
  setTable: (tableId: number | null) => void;
  clear: () => Promise<void>;
};

const CartContext = createContext<CartContextValue | null>(null);

const emptyDraft = (): CartDraft => ({
  items: [],
  comment: '',
  type: 'sur_place',
  tableId: null,
  updatedAt: new Date().toISOString(),
});

export function complementScope(orderId: number): string {
  return `order-${orderId}`;
}

export function parseComplementOrderId(scope: string): number | null {
  if (!scope.startsWith('order-')) return null;
  const parsed = Number(scope.slice('order-'.length));
  return Number.isSafeInteger(parsed) && parsed > 0 ? parsed : null;
}

export function CartProvider({ children }: { children: React.ReactNode }) {
  const { store } = useActiveAuth();
  const [scope, setScope] = useState('new');
  const [draft, setDraft] = useState<CartDraft>(emptyDraft);
  const [ready, setReady] = useState(false);

  useEffect(() => {
    let cancelled = false;
    const load = async () => {
      const lastScope = await store.loadLastCartScope();
      const stored = await store.loadCart(lastScope);
      if (cancelled) return;
      setScope(lastScope);
      setDraft(stored ?? emptyDraft());
      setReady(true);
    };
    load().catch(() => {
      if (!cancelled) {
        setDraft(emptyDraft());
        setReady(true);
      }
    });
    return () => {
      cancelled = true;
    };
  }, [store]);

  const update = useCallback(
    (change: (current: CartDraft) => CartDraft) => {
      setDraft((current) => {
        const next = { ...change(current), updatedAt: new Date().toISOString() };
        void store.saveCart(scope, next);
        return next;
      });
    },
    [scope, store],
  );

  const openScope = useCallback(
    async (nextScope: string, defaults?: CartScopeDefaults) => {
      const loaded = await store.loadCart(nextScope);
      let next = loaded ?? emptyDraft();
      if (defaults) {
        const type = defaults.type ?? next.type;
        next = {
          ...next,
          type,
          tableId:
            type === 'a_emporter'
              ? null
              : defaults.tableId !== undefined
                ? defaults.tableId
                : next.tableId,
        };
      }
      setScope(nextScope);
      setDraft(next);
      await store.saveCart(nextScope, next);
      await store.saveLastCartScope(nextScope);
    },
    [store],
  );

  const addArticle = useCallback(
    (article: Article, quantity = 1) => {
      update((current) => {
        const existing = current.items.find((item) => item.articleId === article.id);
        const items = existing
          ? current.items.map((item) =>
              item.articleId === article.id
                ? { ...item, quantity: item.quantity + quantity }
                : item,
            )
          : [
              ...current.items,
              {
                articleId: article.id,
                name: article.name,
                price: article.price,
                quantity,
                comment: '',
                image: article.image,
                stock: article.stock,
              },
            ];
        return { ...current, items };
      });
    },
    [update],
  );

  const setQuantity = useCallback(
    (articleId: number, quantity: number) => {
      update((current) => ({
        ...current,
        items: current.items
          .map((item) =>
            item.articleId === articleId
              ? { ...item, quantity: Math.max(0, Math.trunc(quantity)) }
              : item,
          )
          .filter((item) => item.quantity > 0),
      }));
    },
    [update],
  );

  const setLineComment = useCallback(
    (articleId: number, comment: string) => {
      update((current) => ({
        ...current,
        items: current.items.map((item) =>
          item.articleId === articleId ? { ...item, comment } : item,
        ),
      }));
    },
    [update],
  );

  const removeLine = useCallback(
    (articleId: number) => {
      update((current) => ({
        ...current,
        items: current.items.filter((item) => item.articleId !== articleId),
      }));
    },
    [update],
  );

  const setComment = useCallback(
    (comment: string) => update((current) => ({ ...current, comment })),
    [update],
  );

  const setType = useCallback(
    (type: 'sur_place' | 'a_emporter') =>
      update((current) => ({
        ...current,
        type,
        tableId: type === 'a_emporter' ? null : current.tableId,
      })),
    [update],
  );

  const setTable = useCallback(
    (tableId: number | null) => update((current) => ({ ...current, tableId })),
    [update],
  );

  const clear = useCallback(async () => {
    const closing = scope;
    try {
      await store.clearCart(closing);
    } catch {
      // Removal failed: overwrite the closed draft so a confirmed complement
      // can never be replayed from stale storage.
      await store.saveCart(closing, emptyDraft()).catch(() => undefined);
    }
    const nextScope = 'new';
    const existing =
      closing === nextScope
        ? null
        : await store.loadCart(nextScope).catch(() => null);
    setScope(nextScope);
    setDraft(existing ?? emptyDraft());
    await store.saveLastCartScope(nextScope).catch(() => undefined);
  }, [scope, store]);

  const totals = useMemo(() => {
    const { itemCount, total } = cartTotals(draft.items);
    return { itemCount, totalCentimes: total };
  }, [draft.items]);

  const value = useMemo<CartContextValue>(
    () => ({
      scope,
      draft,
      ready,
      totalCentimes: totals.totalCentimes,
      itemCount: totals.itemCount,
      isComplement: parseComplementOrderId(scope) !== null,
      complementOrderId: parseComplementOrderId(scope),
      openScope,
      addArticle,
      setQuantity,
      setLineComment,
      removeLine,
      setComment,
      setType,
      setTable,
      clear,
    }),
    [
      scope,
      draft,
      ready,
      totals,
      openScope,
      addArticle,
      setQuantity,
      setLineComment,
      removeLine,
      setComment,
      setType,
      setTable,
      clear,
    ],
  );

  return <CartContext.Provider value={value}>{children}</CartContext.Provider>;
}

export function useCart(): CartContextValue {
  const value = useContext(CartContext);
  if (!value) throw new Error('useCart must be used inside CartProvider');
  return value;
}
