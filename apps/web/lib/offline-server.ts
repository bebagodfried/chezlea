import { submitOrderAction } from "@/app/actions/orders";
import { apiFetch } from "@/lib/api";
import { createOfflineApi } from "@/lib/offline-api";
import type { Article, Family, Order, Table } from "@/lib/ordering";
import { getSessionUser } from "@/lib/session";

export const offlineApi = createOfflineApi({
  session: getSessionUser,
  submit: submitOrderAction,
  async orders(token) {
    const result = await apiFetch<Order[]>("/orders", { token });
    return result.ok && Array.isArray(result.data) ? result.data : null;
  },
  async catalog(token) {
    const [articles, families, tables] = await Promise.all([
      apiFetch<Article[]>("/articles?active=1", { token }),
      apiFetch<Family[]>("/families", { token }),
      apiFetch<Table[]>("/tables", { token }),
    ]);
    if (
      !articles.ok ||
      !families.ok ||
      !tables.ok ||
      !Array.isArray(articles.data) ||
      !Array.isArray(families.data) ||
      !Array.isArray(tables.data)
    )
      return null;
    const activeFamilies = families.data.filter((f) => f.active);
    return {
      articles: articles.data.filter(
        (a) => a.active && activeFamilies.some((f) => f.id === a.familly_id),
      ),
      families: activeFamilies,
      tables: tables.data.filter((t) => t.active && t.available !== false),
    };
  },
});
