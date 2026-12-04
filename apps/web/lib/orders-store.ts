import { mkdir, readFile, writeFile } from "node:fs/promises";
import path from "node:path";

import { articles, tables } from "./catalog";

export type CartItem = {
  id: number;
  name: string;
  price: number;
  qty: number;
};

export type StoredOrderItem = {
  id: number;
  articleId: number;
  name: string;
  price: number;
  quantity: number;
};

export type StoredOrder = {
  id: number;
  uuid: string;
  tableId: number | null;
  type: "sur_place" | "a_emporter";
  commentaire: string | null;
  status: "pending" | "preparing" | "served" | "paid";
  total: number;
  createdAt: string;
  items: StoredOrderItem[];
};

type StoreShape = {
  nextId: number;
  orders: StoredOrder[];
};

const STORE_DIR = "/tmp/opencode";
const STORE_FILE = path.join(STORE_DIR, "chezlea-orders.json");

async function readStore(): Promise<StoreShape> {
  try {
    const raw = await readFile(STORE_FILE, "utf8");
    const data = JSON.parse(raw) as StoreShape;
    if (!data || !Array.isArray(data.orders)) {
      return { nextId: 1, orders: [] };
    }
    return {
      nextId: typeof data.nextId === "number" ? data.nextId : 1,
      orders: data.orders,
    };
  } catch {
    return { nextId: 1, orders: [] };
  }
}

async function writeStore(store: StoreShape) {
  await mkdir(STORE_DIR, { recursive: true });
  await writeFile(STORE_FILE, JSON.stringify(store, null, 2), "utf8");
}

export async function listOrders() {
  const store = await readStore();
  return store.orders.sort((a, b) => b.id - a.id);
}

export async function getOrder(id: number) {
  const store = await readStore();
  return store.orders.find((order) => order.id === id) ?? null;
}

export async function createOrder(input: {
  tableId: number | null;
  type: "sur_place" | "a_emporter";
  commentaire: string | null;
  items: CartItem[];
}) {
  const store = await readStore();
  const items: StoredOrderItem[] = input.items.map((item, index) => {
    const article = articles.find((a) => a.id === item.id);
    const price = article?.price ?? item.price;
    const name = article?.name ?? item.name;
    return {
      id: index + 1,
      articleId: item.id,
      name,
      price,
      quantity: item.qty,
    };
  });
  const total = items.reduce(
    (sum, item) => sum + item.price * item.quantity,
    0,
  );
  const order: StoredOrder = {
    id: store.nextId,
    uuid: crypto.randomUUID(),
    tableId: input.tableId,
    type: input.type,
    commentaire: input.commentaire,
    status: "pending",
    total,
    createdAt: new Date().toISOString(),
    items,
  };
  store.nextId += 1;
  store.orders.push(order);
  await writeStore(store);
  return order;
}

export function getTableLabel(tableId: number | null) {
  if (tableId == null) return "À emporter";
  return (
    tables.find((table) => table.id === tableId)?.label ?? `Table ${tableId}`
  );
}
