"use client";

import type {
  CartItem,
  SubmitOrderInput,
  SubmitOrderResult,
} from "@/app/actions/orders";
import type { CatalogData, Order } from "@/lib/ordering";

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

function readAllQueue(): QueuedOrder[] {
  if (typeof window === "undefined") return [];
  const queue = safeParse<QueuedOrder[]>(localStorage.getItem(QUEUE_KEY), []);
  return Array.isArray(queue) ? queue : [];
}
export function readQueue(ownerId: number): QueuedOrder[] {
  return readAllQueue().filter((order) => order.ownerId === ownerId);
}
export function readUnassignedQueue(): QueuedOrder[] {
  return readAllQueue().filter((order) => order.ownerId === undefined);
}
function writeQueue(queue: QueuedOrder[]) {
  localStorage.setItem(QUEUE_KEY, JSON.stringify(queue));
}
export function enqueueOrder(order: QueuedOrder & { ownerId: number }) {
  const queue = readAllQueue();
  if (!queue.some((item) => item.localId === order.localId))
    writeQueue([order, ...queue]);
}
export function claimQueuedOrder(localId: string, ownerId: number) {
  writeQueue(
    readAllQueue().map((order) =>
      order.localId === localId && order.ownerId === undefined
        ? { ...order, ownerId }
        : order,
    ),
  );
}
export function removeQueuedOrder(localId: string, ownerId: number) {
  writeQueue(
    readAllQueue().filter(
      (order) => !(order.localId === localId && order.ownerId === ownerId),
    ),
  );
}
function updateQueuedOrder(
  localId: string,
  ownerId: number,
  patch: Partial<QueuedOrder>,
) {
  writeQueue(
    readAllQueue().map((order) =>
      order.localId === localId && order.ownerId === ownerId
        ? { ...order, ...patch }
        : order,
    ),
  );
}
export async function flushQueuedOrders(
  ownerId: number,
  submit: (input: SubmitOrderInput) => Promise<SubmitOrderResult>,
  retryErrors = false,
): Promise<{ offline: boolean }> {
  for (const order of readQueue(ownerId)) {
    if (order.errorKind === "rejected" && !retryErrors) continue;
    updateQueuedOrder(order.localId, ownerId, {
      attempts: (order.attempts ?? 0) + 1,
      lastAttemptAt: new Date().toISOString(),
    });
    try {
      const result = await submit({
        owner_id: ownerId,
        order_id: order.orderId,
        cle_idempotence: order.localId,
        type: order.type,
        table_id: order.tableId,
        commentaire: order.commentaire,
        items: order.items.map((item) => ({
          article_id: item.article_id,
          quantity: item.quantity,
          commentaire: item.commentaire ?? null,
          name: item.name,
          price: item.price,
        })),
      });
      if (result.ok && !result.queued) {
        removeQueuedOrder(order.localId, ownerId);
        continue;
      }
      if (result.ok && result.queued) {
        updateQueuedOrder(order.localId, ownerId, {
          lastError: result.message,
          errorKind: "network",
        });
        return { offline: true };
      }
      if (!result.ok) {
        updateQueuedOrder(order.localId, ownerId, {
          lastError: result.message,
          errorKind: "rejected",
        });
        if (result.reason === "auth" || result.reason === "forbidden") break;
      }
    } catch {
      updateQueuedOrder(order.localId, ownerId, {
        lastError:
          "Envoi interrompu. La commande est conservée pour une nouvelle tentative.",
        errorKind: "network",
      });
      return { offline: true };
    }
  }
  return { offline: false };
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
