import { cache } from "react";
import { apiFetch } from "@/lib/api";

export type ReplicaOverview = {
  mode: "replica";
  source_uuid: string | null;
  last_received_at: string | null;
  initialization: { complete: boolean; received: number; total: number | null };
  summary: {
    articles: number;
    tables: number;
    users: number;
    orders: number;
    paid_orders: number;
    open_orders: number;
    paid_sales: string | null;
  };
  inventory: {
    data: {
      uuid: string;
      name: string;
      family: string;
      price: string;
      stock: number | null;
      active: boolean;
      unit: string;
    }[];
    page: number;
    last_page: number;
    total: number;
  };
  orders: {
    uuid: string;
    number: number | null;
    server: string;
    table: string;
    status: string;
    total: string;
    created_at: string | null;
  }[];
  sessions: {
    uuid: string;
    number: number | null;
    cashier: string;
    date: string | null;
    fund: string;
    expected: string | null;
    counted: string | null;
    variance: string | null;
    reason: string | null;
    closed_at: string | null;
  }[];
};

const readReplicaOverview = cache(async (token: string | null, query = "") =>
  apiFetch<ReplicaOverview | { mode: "local" | "disabled" }>(
    `/replica/overview${query ? `?${query}` : ""}`,
    { token },
  ),
);

export function getReplicaOverview(token: string | null, query = "") {
  return readReplicaOverview(token, query);
}
