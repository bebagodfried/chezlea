import { redirect } from "next/navigation";

import { apiFetch } from "./api";
import { getAccessToken } from "./session";

export type Family = {
  id: number;
  name: string;
  description: string | null;
};

export type Article = {
  id: number;
  name: string;
  price: number;
  familly_id: number;
  family?: string | null;
  description: string | null;
  image: string | null;
  tag: string | null;
  stock: number | null;
};

export type Table = {
  id: number;
  label: string;
  description: string | null;
};

export type OrderItem = {
  id: number;
  article_id: number;
  name?: string | null;
  quantity: number;
  price: number;
  status: string;
};

export type Order = {
  id: number;
  table_id: number | null;
  table?: string | null;
  server_id: number;
  type: "sur_place" | "a_emporter";
  status: "pending" | "preparing" | "served" | "paid";
  total: number;
  commentaire: string | null;
  date_validation: string | null;
  created_at: string | null;
  items: OrderItem[];
};

async function requireToken() {
  const token = await getAccessToken();
  if (!token) redirect("/login");
  return token;
}

async function getList<T>(path: string): Promise<T[]> {
  const token = await requireToken();
  const result = await apiFetch<T[]>(path, { token });
  if (result.status === 401) redirect("/session-expired");
  if (!result.ok || !result.data) {
    throw new Error(result.message ?? "Impossible de charger les données.");
  }
  return result.data;
}

export async function listTables() {
  return getList<Table>("/tables");
}

export async function listFamilies() {
  return getList<Family>("/families");
}

export async function listArticles(familyName?: string) {
  const params = new URLSearchParams();
  if (familyName) params.set("family", familyName);
  const query = params.toString();
  return getList<Article>(`/articles${query ? `?${query}` : ""}`);
}

export async function listOrders(params?: { table?: number; order?: number }) {
  const search = new URLSearchParams();
  if (params?.table) search.set("table", String(params.table));
  if (params?.order) search.set("order", String(params.order));
  const query = search.toString();
  return getList<Order>(`/orders${query ? `?${query}` : ""}`);
}
