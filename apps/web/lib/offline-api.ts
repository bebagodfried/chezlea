import type {
  SubmitOrderInput,
  SubmitOrderResult,
} from "../app/actions/orders";
import type { CatalogData, Order } from "./ordering";
import type { SessionResult } from "./session";

type Dependencies = {
  session(): Promise<SessionResult>;
  catalog(token: string): Promise<CatalogData | null>;
  submit(input: SubmitOrderInput): Promise<SubmitOrderResult>;
  orders?(token: string): Promise<Order[] | null>;
};
const json = (body: unknown, status = 200) =>
  Response.json(body, {
    status,
    headers: {
      "Cache-Control": "private, no-store",
      "X-Content-Type-Options": "nosniff",
    },
  });

export function createOfflineApi(deps: Dependencies) {
  async function authorize() {
    const session = await deps.session();
    if (session.kind === "error")
      return json(
        { message: "Serveur indisponible. Données locales conservées." },
        503,
      );
    if (session.kind !== "authenticated")
      return json(
        {
          message: "Reconnectez-vous avec le compte du serveur.",
          reason: "auth",
        },
        401,
      );
    if (
      !session.user.active ||
      session.user.roles.length !== 1 ||
      session.user.roles[0] !== "serveur"
    )
      return json(
        {
          message: "La prise de commandes est réservée au rôle serveur actif.",
          reason: "forbidden",
        },
        403,
      );
    return session;
  }
  return {
    async list() {
      const session = await authorize();
      if (session instanceof Response) return session;
      const orders = await deps.orders?.(session.token);
      if (!orders) return json({ message: "Serveur indisponible." }, 503);
      return json({
        orders: orders.filter((order) => order.server_id === session.user.id),
      });
    },
    async bootstrap() {
      const session = await authorize();
      if (session instanceof Response) return session;
      const catalog = await deps.catalog(session.token);
      if (!catalog?.articles.length)
        return json(
          {
            message:
              "Catalogue indisponible. Le précédent catalogue local est conservé.",
          },
          503,
        );
      return json({
        user: {
          id: session.user.id,
          name:
            `${session.user.firstname} ${session.user.lastname}`.trim() ||
            session.user.username,
        },
        preparedAt: new Date().toISOString(),
        catalog,
      });
    },
    async submit(request: Request) {
      const url = new URL(request.url);
      const host =
        request.headers.get("x-forwarded-host") ??
        request.headers.get("host") ??
        url.host;
      const protocol =
        request.headers.get("x-forwarded-proto") ?? url.protocol.slice(0, -1);
      if (
        request.headers.get("origin") !== `${protocol}://${host}` ||
        request.headers.get("x-chezlea-offline") !== "1" ||
        request.headers.get("content-type")?.split(";")[0] !==
          "application/json"
      )
        return json(
          {
            ok: false,
            message: "Origine de la demande refusée.",
            reason: "forbidden",
          },
          403,
        );
      const session = await authorize();
      if (session instanceof Response) return session;
      let input: SubmitOrderInput;
      try {
        const text = await request.text();
        if (text.length > 128_000)
          return json(
            { ok: false, message: "Commande trop volumineuse." },
            413,
          );
        input = JSON.parse(text);
      } catch {
        return json(
          { ok: false, message: "Commande illisible.", reason: "validation" },
          400,
        );
      }
      if (!input || input.owner_id !== session.user.id)
        return json(
          {
            ok: false,
            message:
              "Cette demande appartient à un autre serveur. Reconnectez-vous avec son compte.",
            reason: "forbidden",
          },
          403,
        );
      if (
        !/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i.test(
          input.cle_idempotence ?? "",
        ) ||
        !["sur_place", "a_emporter"].includes(input.type) ||
        !Array.isArray(input.items) ||
        !input.items.length ||
        input.items.length > 500 ||
        input.items.some(
          (item) =>
            !item ||
            !Number.isSafeInteger(item.article_id) ||
            item.article_id < 1 ||
            !Number.isSafeInteger(item.quantity) ||
            item.quantity < 1,
        )
      )
        return json(
          {
            ok: false,
            message: "Articles, quantités ou référence invalides.",
            reason: "validation",
          },
          422,
        );
      const result = await deps.submit(input);
      return json(
        result,
        result.ok
          ? result.queued
            ? 503
            : 200
          : result.reason === "auth"
            ? 401
            : result.reason === "forbidden"
              ? 403
              : 422,
      );
    },
  };
}
