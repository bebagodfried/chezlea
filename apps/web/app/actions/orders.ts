"use server";

import { revalidatePath } from "next/cache";
import { cookies } from "next/headers";
import { redirect } from "next/navigation";

import { articles } from "@/lib/catalog";
import { type CartItem, createOrder } from "@/lib/orders-store";

const CART_COOKIE = "chezlea_cart";
const TABLE_COOKIE = "chezlea_table";

async function readCart(): Promise<CartItem[]> {
  const value = (await cookies()).get(CART_COOKIE)?.value;
  if (!value) return [];
  try {
    const parsed = JSON.parse(value) as CartItem[];
    return Array.isArray(parsed) ? parsed : [];
  } catch {
    return [];
  }
}

async function writeCart(cart: CartItem[]) {
  (await cookies()).set({
    name: CART_COOKIE,
    value: JSON.stringify(cart),
    httpOnly: true,
    sameSite: "lax",
    path: "/",
    maxAge: 60 * 60 * 12,
  });
}

async function clearCart() {
  (await cookies()).delete(CART_COOKIE);
}

function createPath(formData: FormData) {
  const filtter = String(formData.get("filtter") ?? "").trim();
  const page = String(formData.get("page") ?? "").trim();
  const order = String(formData.get("order") ?? "").trim();
  const params = new URLSearchParams();
  if (filtter) params.set("filtter", filtter);
  if (page) params.set("page", page);
  if (order) params.set("order", order);
  const query = params.toString();
  return query ? `/orders/create?${query}` : "/orders/create";
}

export async function setTableAction(formData: FormData) {
  const tableNumber = Number(formData.get("table_number"));
  if (!Number.isFinite(tableNumber) || tableNumber <= 0) {
    redirect("/tables");
  }
  (await cookies()).set({
    name: TABLE_COOKIE,
    value: String(tableNumber),
    httpOnly: true,
    sameSite: "lax",
    path: "/",
    maxAge: 60 * 60 * 12,
  });
  redirect("/orders/create");
}

export async function addToCartAction(formData: FormData) {
  const articleId = Number(formData.get("article_id"));
  const article = articles.find((a) => a.id === articleId);
  if (!article) redirect(createPath(formData));

  const cart = await readCart();
  const existing = cart.find((item) => item.id === article.id);
  if (existing) {
    existing.qty += 1;
  } else {
    cart.push({
      id: article.id,
      name: article.name,
      price: article.price,
      qty: 1,
    });
  }
  await writeCart(cart);
  revalidatePath("/orders/create");
  redirect(createPath(formData));
}

export async function updateCartAction(formData: FormData) {
  const articleId = Number(formData.get("article_id"));
  const action = String(formData.get("action") ?? "");
  const cart = await readCart();
  const item = cart.find((entry) => entry.id === articleId);
  if (item) {
    if (action === "increase") item.qty += 1;
    if (action === "decrease" && item.qty > 1) item.qty -= 1;
  }
  await writeCart(cart);
  revalidatePath("/orders/create");
  redirect(createPath(formData));
}

export async function removeFromCartAction(formData: FormData) {
  const articleId = Number(formData.get("article_id"));
  const cart = (await readCart()).filter((item) => item.id !== articleId);
  await writeCart(cart);
  revalidatePath("/orders/create");
  redirect(createPath(formData));
}

export async function storeOrderAction(formData: FormData) {
  const type = String(formData.get("type") ?? "sur_place") as
    | "sur_place"
    | "a_emporter";
  const tableValue = formData.get("table_id");
  const tableId =
    type === "a_emporter" || !tableValue ? null : Number(tableValue);
  const commentaireRaw = String(formData.get("commentaire") ?? "").trim();
  const commentaire = commentaireRaw || null;
  const cart = await readCart();

  if (cart.length === 0) {
    redirect("/orders/create?error=cart");
  }
  if (type === "sur_place" && !tableId) {
    redirect("/orders/create?error=table");
  }

  await createOrder({ tableId, type, commentaire, items: cart });
  await clearCart();
  revalidatePath("/orders");
  redirect("/orders?success=1");
}

export async function getCart() {
  return readCart();
}

export async function getSelectedTableId() {
  const value = (await cookies()).get(TABLE_COOKIE)?.value;
  if (!value) return null;
  const n = Number(value);
  return Number.isFinite(n) ? n : null;
}
