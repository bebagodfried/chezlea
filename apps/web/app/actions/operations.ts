"use server";
import { revalidatePath } from "next/cache";
import { apiFetch } from "@/lib/api";
import { getAccessToken } from "@/lib/session";
export type Operation =
  | "cancellation"
  | "refund"
  | "outflow"
  | "cash-policy"
  | "stock"
  | "open"
  | "close"
  | "payment"
  | "article-update"
  | "article"
  | "table"
  | "table-update"
  | "family"
  | "family-update";
export async function mutateOperation(kind: Operation, form: FormData) {
  const token = await getAccessToken();
  if (!token)
    return { ok: false, message: "Votre session a expiré. Reconnectez-vous." };
  const text = (key: string) => String(form.get(key) ?? "");
  const id = Number(text("id"));
  let path: string;
  let body: unknown;
  switch (kind) {
    case "article":
    case "article-update": {
      if (kind === "article-update" && (!Number.isSafeInteger(id) || id < 1))
        return { ok: false, message: "Article invalide." };
      const image = form.get("image");
      if (image instanceof File && image.size > 2 * 1024 * 1024)
        return { ok: false, message: "La photo ne doit pas dépasser 2 Mo." };
      const data = new FormData();
      for (const field of [
        "name",
        "price",
        "familly_id",
        "description",
        "tag",
        "active",
        "unit",
        "stock_threshold",
      ])
        data.set(field, text(field));
      if (form.has("destockable"))
        data.set("destockable", text("destockable") === "1" ? "1" : "0");
      if (text("destockable") === "1")
        data.set("stock_initial", text("stock_initial"));
      if (image instanceof File && image.size > 0) data.set("image", image);
      if (kind === "article-update") {
        data.set("_method", "PUT");
        data.set("remove_image", text("remove_image") === "1" ? "1" : "0");
      }
      path = kind === "article-update" ? `/articles/${id}` : "/articles";
      body = data;
      break;
    }
    case "table":
    case "table-update":
    case "family":
    case "family-update": {
      const update = kind.endsWith("-update");
      const family = kind.startsWith("family");
      if (update && (!Number.isSafeInteger(id) || id < 1))
        return { ok: false, message: "Élément invalide." };
      path = `/${family ? "families" : "tables"}${update ? `/${id}` : ""}`;
      body = {
        [family ? "name" : "label"]: text("name") || text("label"),
        description: text("description"),
        active: !form.has("active") || text("active") === "1",
      };
      break;
    }
    case "stock":
      if (!Number.isSafeInteger(id) || id < 1)
        return { ok: false, message: "Article invalide." };
      path = `/inventory/${id}/movements`;
      body = {
        nature: text("nature"),
        quantite: text("quantite"),
        stock_attendu:
          text("stock_attendu") === "" ? null : Number(text("stock_attendu")),
        motif: text("motif"),
        cle_idempotence: text("cle_idempotence"),
      };
      break;
    case "open":
      path = "/caisse/ouvrir";
      body = {
        fond_initial: text("fond_initial"),
        date_operationnelle: text("date_operationnelle"),
      };
      break;
    case "close":
      if (!Number.isSafeInteger(id) || id < 1)
        return { ok: false, message: "Session invalide." };
      path = `/caisse/${id}/cloturer`;
      body = {
        montant_compte: text("montant_compte"),
        motif_ecart: text("motif_ecart"),
      };
      break;
    case "cancellation":
      path = `/orders/${id}/cancellations`;
      body = {
        order_item_ids: form.getAll("order_item_ids").map(Number),
        motif: text("motif"),
        restituer_stock: text("restituer_stock") === "1",
        cle_idempotence: text("cle_idempotence"),
      };
      break;
    case "refund":
      path = `/paiements/${Number(text("paiement_id"))}/remboursements`;
      body = {
        session_caisse_id: id,
        montant: text("montant"),
        motif: text("motif"),
        cle_idempotence: text("cle_idempotence"),
      };
      break;
    case "outflow":
      path = "/decaissements";
      body = {
        session_caisse_id: id,
        montant: text("montant"),
        motif: text("motif"),
        categorie: text("categorie"),
        reference: text("reference") || null,
        cle_idempotence: text("cle_idempotence"),
      };
      break;
    case "cash-policy":
      path = "/caisse/policy";
      body = {
        modes: Object.fromEntries(
          ["especes", "mobile_money", "carte", "autre"].map((mode) => [
            mode,
            text(`mode_${mode}`) === "1",
          ]),
        ),
        partial_payments: text("partial_payments") === "1",
        discounts: text("discounts") === "1",
      };
      break;
    case "payment":
      path = "/encaissements";
      body = {
        session_caisse_id: id,
        order_ids: form.getAll("order_ids").map(Number),
        montant: text("montant"),
        remise: text("remise") || "0",
        ...(text("mode") === "especes"
          ? { montant_recu: text("montant_recu") }
          : {}),
        mode: text("mode"),
        cle_idempotence: text("cle_idempotence"),
      };
      break;
    default:
      return { ok: false, message: "Opération inconnue." };
  }
  const result = await apiFetch<{ id: number; monnaie_rendue?: string | null }>(
    path,
    {
      token,
      method:
        kind === "table-update" || kind === "family-update" ? "PUT" : "POST",
      body,
    },
  );
  if (!result.ok)
    return {
      ok: false,
      message: result.errors
        ? Object.values(result.errors).flat().join(" ")
        : result.status === 403
          ? "Vous n’avez pas accès à cette opération."
          : (result.message ?? "L’opération a échoué."),
    };
  if (kind === "article-update") {
    revalidatePath(`/articles/${id}`);
    revalidatePath(`/articles/${id}/details`);
  }
  if (
    [
      "article",
      "article-update",
      "table",
      "table-update",
      "family",
      "family-update",
    ].includes(kind)
  ) {
    revalidatePath("/orders/create");
    revalidatePath("/orders/[id]/complement", "page");
  }
  if (kind === "open" || kind === "close") revalidatePath("/", "layout");
  for (const route of [
    "/dashboard",
    "/corrections",
    "/kitchen",
    "/inventory",
    "/caisse",
    "/orders",
    "/articles",
    "/tables",
    "/sales",
  ])
    revalidatePath(route);
  return {
    ok: true,
    message: "Opération enregistrée.",
    id: result.data?.id,
    change: result.data?.monnaie_rendue ?? undefined,
  };
}
