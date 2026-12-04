"use client";

import type { CartItem } from "@/app/actions/orders";
import type { CatalogData, Order } from "@/lib/ordering";

export type QueuedOrder = {
  localId: string;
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
    price: number;
  }[];
};

const CART_KEY = "chezlea_cart";
const TABLE_KEY = "chezlea_table";
const QUEUE_KEY = "chezlea_order_queue";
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

export function readCart(): CartItem[] {
  if (typeof window === "undefined") return [];
  return safeParse<CartItem[]>(localStorage.getItem(CART_KEY), []);
}

export function writeCart(cart: CartItem[]) {
  localStorage.setItem(CART_KEY, JSON.stringify(cart));
}

export function clearCart() {
  localStorage.removeItem(CART_KEY);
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

export function readQueue(): QueuedOrder[] {
  if (typeof window === "undefined") return [];
  return safeParse<QueuedOrder[]>(localStorage.getItem(QUEUE_KEY), []);
}

export function writeQueue(queue: QueuedOrder[]) {
  localStorage.setItem(QUEUE_KEY, JSON.stringify(queue));
}

export function enqueueOrder(order: QueuedOrder) {
  const queue = readQueue();
  queue.unshift(order);
  writeQueue(queue);
}

export function removeQueuedOrder(localId: string) {
  writeQueue(readQueue().filter((o) => o.localId !== localId));
}

export function readOrdersCache(): Order[] {
  if (typeof window === "undefined") return [];
  return safeParse<Order[]>(localStorage.getItem(ORDERS_CACHE_KEY), []);
}

export function writeOrdersCache(orders: Order[]) {
  localStorage.setItem(ORDERS_CACHE_KEY, JSON.stringify(orders));
}

export function readCatalogCache(): CatalogData | null {
  if (typeof window === "undefined") return null;
  return safeParse<CatalogData | null>(localStorage.getItem(CATALOG_CACHE_KEY), null);
}

export function writeCatalogCache(data: CatalogData) {
  localStorage.setItem(CATALOG_CACHE_KEY, JSON.stringify(data));
}
