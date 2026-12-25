export type SalesReport = {
  filters: {
    start_date: string;
    end_date: string;
    server_id: number | null;
    cashier_id?: number | null;
    order_type: string | null;
    scoped_to_user?: boolean;
  };
  timezone: string;
  outstanding: { as_of: string; orders_count: number; amount: string };
  types: {
    type: string;
    orders_count: number;
    quantity: number;
    gross_revenue: string;
    discounts: string;
    net_revenue: string;
    average_ticket: string;
  }[];
  summary: {
    average_ticket: string;
    orders_count: number;
    quantity: number;
    gross_revenue: string;
    discounts: string;
    net_revenue: string;
    collected: string;
    refunded: string;
    net_collected: string;
    cancelled_orders: number;
    cancelled_quantity: number;
    cancelled_amount: string;
  };
  articles: {
    article_id: number;
    article_name: string;
    family_name: string;
    quantity: number;
    orders_count: number;
    stock: number | null;
    gross_revenue: string;
  }[];
  families: {
    family_id: number | null;
    family_name: string;
    quantity: number;
    orders_count: number;
    gross_revenue: string;
  }[];
  servers: {
    server_id: number;
    server_name: string;
    orders_count: number;
    quantity: number;
    gross_revenue: string;
    discounts: string;
    net_revenue: string;
  }[];
  payments: {
    mode: string;
    count: number;
    collected: string;
    refunded: string;
    net_collected: string;
  }[];
  cancellations: {
    data: {
      id: number;
      order_id: number;
      server_name: string;
      article_name: string;
      quantity: number;
      amount: string;
      updated_at: string;
      scope: string;
      comment: string | null;
    }[];
    current_page: number;
    per_page: number;
    total: number;
    last_page: number;
  };
  server_options: { id: number; name: string }[];
  cashier_options?: { id: number; name: string }[];
};
export const salesQueryKeys = [
  "period",
  "start_date",
  "end_date",
  "server_id",
  "cashier_id",
  "order_type",
  "cancellation_page",
  "per_page",
] as const;

/** Quote report cells and neutralize spreadsheet formulas without changing numeric amounts. */
export function buildSalesCsv(
  columns: readonly { key: string; label: string }[],
  rows: Record<string, unknown>[],
): string {
  const cell = (value: unknown): string => {
    const raw = String(value ?? "");
    const safe =
      /^[=+@-]/.test(raw) && !/^-?\d+(?:\.\d+)?$/.test(raw) ? `'${raw}` : raw;
    return `"${safe.replaceAll('"', '""')}"`;
  };
  return [
    columns.map((column) => cell(column.label)).join(";"),
    ...rows.map((row) =>
      columns.map((column) => cell(row[column.key])).join(";"),
    ),
  ].join("\r\n");
}
