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

export type PreparationStatus = "pending" | "preparing" | "ready" | "served";
export type Preparation = {
  id: number;
  uuid: string;
  order_id: number;
  numero: number;
  status: PreparationStatus;
  commentaire: string | null;
  emise_le: string | null;
  preparee_le: string | null;
  prete_le: string | null;
  servie_le: string | null;
  created_at: string;
  items: OrderItem[];
  order?: {
    id: number;
    uuid: string;
    type: "sur_place" | "a_emporter";
    table: string | null;
    status: string;
    server_id: number;
    server: string | null;
    commentaire: string | null;
  };
};

export type OrderItem = {
  commentaire?: string | null;
  bon_preparation_id?: number | null;
  id: number;
  article_id: number;
  name?: string | null;
  quantity: number;
  price: number;
  status: string;
};

export type Order = {
  preparations?: Preparation[];
  uuid?: string;
  solde?: string;
  remise?: string;
  id: number;
  table_id: number | null;
  table?: string | null;
  server_id: number;
  server?: { id: number; name: string; username: string } | null;
  type: "sur_place" | "a_emporter";
  status: "pending" | "preparing" | "served" | "paid" | "queued";
  total: number;
  commentaire: string | null;
  date_validation: string | null;
  created_at: string | null;
  items: OrderItem[];
};

export type CatalogData = {
  tables: Table[];
  families: Family[];
  articles: Article[];
};

async function getToken() {
  return getAccessToken();
}

async function getList<T>(path: string): Promise<T[] | null> {
  const token = await getToken();
  if (!token) return null;
  const result = await apiFetch<T[]>(path, { token });
  if (!result.ok || !result.data) return null;
  return result.data;
}

export async function getCatalog(): Promise<CatalogData> {
  const [tables, families, articles] = await Promise.all([
    getList<Table>("/tables"),
    getList<Family>("/families"),
    getList<Article>("/articles"),
  ]);

  return {
    tables: tables ?? [],
    families: families ?? [],
    articles: articles ?? [],
  };
}

export async function listOrders(params?: { table?: number; order?: number }) {
  const search = new URLSearchParams();
  if (params?.table) search.set("table", String(params.table));
  if (params?.order) search.set("order", String(params.order));
  const query = search.toString();
  const token = await getToken();
  if (!token) return [] as Order[];
  const result = await apiFetch<Order[]>(`/orders${query ? `?${query}` : ""}`, {
    token,
  });
  if (!result.ok || !result.data) return [] as Order[];
  return result.data;
}
