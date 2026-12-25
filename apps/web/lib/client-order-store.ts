"use client";

import type {
  CartItem,
  SubmitOrderInput,
  SubmitOrderResult,
} from "@/app/actions/orders";
import type { CatalogData, Order } from "@/lib/ordering";
import { createOfflineStore, syncPending } from "../public/offline/store.mjs";

export type QueuedOrder = {
  localId: string;
  orderId?: number;
  ownerId?: number;
  lastError?: string;
  errorKind?: "rejected" | "network";
  attempts?: number;
  lastAttemptAt?: string;
  createdAt: string;
  tableId: number | null;
  tableLabel: string | null;
  type: "sur_place" | "a_emporter";
  commentaire: string | null;
  status: "queued";
  total: number;
  items: {
    id: number;
    article_id: number;
    name: string;
    quantity: number;
    commentaire?: string | null;
    price: number;
  }[];
};

const CART_KEY = "chezlea_cart";
const TABLE_KEY = "chezlea_table";
const ORDERS_CACHE_KEY = "chezlea_orders_cache";
const CATALOG_CACHE_KEY = "chezlea_catalog_cache";

function safeParse<T>(value: string | null, fallback: T): T {
  if (!value) return fallback;
  try {
    return JSON.parse(value) as T;
  } catch {
    return fallback;
  }
}

export function readCart(key = CART_KEY): CartItem[] {
  if (typeof window === "undefined") return [];
  return safeParse<CartItem[]>(localStorage.getItem(key), []);
}

export function writeCart(cart: CartItem[], key = CART_KEY) {
  localStorage.setItem(key, JSON.stringify(cart));
}

export function clearCart(key = CART_KEY) {
  localStorage.removeItem(key);
}

export function readSelectedTableId(): number | null {
  if (typeof window === "undefined") return null;
  const v = localStorage.getItem(TABLE_KEY);
  if (!v) return null;
  const n = Number(v);
  return Number.isFinite(n) ? n : null;
}

export function writeSelectedTableId(id: number) {
  localStorage.setItem(TABLE_KEY, String(id));
}
export function clearSelectedTableId() {
  localStorage.removeItem(TABLE_KEY);
}

export function readQueue(ownerId: number): QueuedOrder[] {
  if (typeof window === "undefined") return [];
  return createOfflineStore(localStorage).pending(ownerId);
}
export function readUnassignedQueue(): QueuedOrder[] {
  if (typeof window === "undefined") return [];
  return createOfflineStore(localStorage)
    .entries()
    .filter(
      (order): order is QueuedOrder =>
        order.ownerId === undefined && order.status === "queued",
    );
}
export function enqueueOrder(order: QueuedOrder & { ownerId: number }) {
  createOfflineStore(localStorage).enqueue(order);
}
export function claimQueuedOrder(localId: string, ownerId: number) {
  createOfflineStore(localStorage).claim(localId, ownerId);
}
export function removeQueuedOrder(localId: string, ownerId: number) {
  createOfflineStore(localStorage).remove(localId, ownerId);
}
export async function flushQueuedOrders(
  ownerId: number,
  submit: (input: SubmitOrderInput) => Promise<SubmitOrderResult>,
  retryErrors = false,
): Promise<{ offline: boolean }> {
  return syncPending(
    createOfflineStore(localStorage),
    ownerId,
    submit,
    retryErrors,
  );
}
export function readOrdersCache(ownerId: number): Order[] {
  if (typeof window === "undefined") return [];
  return safeParse<Order[]>(
    localStorage.getItem(`${ORDERS_CACHE_KEY}_${ownerId}`),
    [],
  );
}
export function writeOrdersCache(ownerId: number, orders: Order[]) {
  localStorage.setItem(
    `${ORDERS_CACHE_KEY}_${ownerId}`,
    JSON.stringify(orders),
  );
}

export function readCatalogCache(): CatalogData | null {
  if (typeof window === "undefined") return null;
  return safeParse<CatalogData | null>(
    localStorage.getItem(CATALOG_CACHE_KEY),
    null,
  );
}

export function writeCatalogCache(data: CatalogData) {
  localStorage.setItem(CATALOG_CACHE_KEY, JSON.stringify(data));
}
