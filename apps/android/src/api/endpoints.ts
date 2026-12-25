import { ApiClient, ApiError } from './client';
import type {
   Article,
   AuthTokens,
   AuthUser,
   CatalogData,
   CreateOrderPayload,
   Family,
   LoginResult,
   Order,
   Preparation,
   PrintDocument,
   PrintDocumentRequest,
   RestaurantTable,
} from '../types';

type Wrapped<T> = { data: T };

function unwrap<T>(payload: T | Wrapped<T>): T {
   if (payload && typeof payload === 'object' && 'data' in payload) {
      return (payload as Wrapped<T>).data;
   }
   return payload as T;
}

export async function login(
   client: ApiClient,
   identifier: string,
   password: string,
): Promise<LoginResult> {
   const trimmed = identifier.trim();
   if (!trimmed) throw new ApiError('Indiquez votre identifiant.');
   const body = trimmed.includes('@')
      ? { email: trimmed, password }
      : { username: trimmed, password };
   const payload = await client.request<
      AuthTokens | { otpToken: string; message?: string }
   >('/api/v1/auth/token', { method: 'POST', body, auth: 'none' });
   if (payload && typeof payload === 'object' && 'otpToken' in payload) {
      return {
         kind: 'otp',
         otpToken: String((payload as { otpToken: string }).otpToken),
         message: (payload as { message?: string }).message,
      };
   }
   return { kind: 'tokens', tokens: payload as AuthTokens };
}

export async function verifyOtp(
   client: ApiClient,
   otpToken: string,
   otpCode: string,
): Promise<AuthTokens> {
   return client.request<AuthTokens>('/api/v1/auth/verify-otp', {
      method: 'POST',
      body: { otpToken, otpCode },
      auth: 'none',
   });
}

export async function fetchCurrentUser(client: ApiClient): Promise<AuthUser> {
   return unwrap(
      await client.request<AuthUser | Wrapped<AuthUser>>('/api/v1/auth/user'),
   );
}

export async function logout(client: ApiClient): Promise<void> {
   await client.request<null>('/api/v1/auth/logout', { method: 'DELETE' });
}

export async function fetchCatalog(client: ApiClient): Promise<CatalogData> {
   const [articlesPayload, familiesPayload, tablesPayload] = await Promise.all([
      client.request<Article[] | Wrapped<Article[]>>(
         '/api/v1/articles?active=1',
      ),
      client.request<Family[] | Wrapped<Family[]>>('/api/v1/families'),
      client.request<RestaurantTable[] | Wrapped<RestaurantTable[]>>(
         '/api/v1/tables',
      ),
   ]);
   const articles = (unwrap(articlesPayload) as Article[]).filter(
      article => article.active,
   );
   const families = (unwrap(familiesPayload) as Family[]).filter(
      family => family.active,
   );
   const tables = unwrap(tablesPayload) as RestaurantTable[];
   return {
      articles,
      families,
      tables: tables.filter(table => table.active),
      syncedAt: new Date().toISOString(),
   };
}

export async function addTable(
   client: ApiClient,
   label: string,
   description: string | null,
): Promise<RestaurantTable> {
   return unwrap(
      await client.request<RestaurantTable | Wrapped<RestaurantTable>>(
         '/api/v1/tables',
         {
            method: 'POST',
            body: { label, description, active: true },
         },
      ),
   );
}

export async function fetchOrders(client: ApiClient): Promise<Order[]> {
   return unwrap(
      await client.request<Order[] | Wrapped<Order[]>>('/api/v1/orders'),
   ) as Order[];
}

export async function fetchOrdersForTable(
   client: ApiClient,
   tableId: number,
): Promise<Order[]> {
   return unwrap(
      await client.request<Order[] | Wrapped<Order[]>>(
         `/api/v1/orders?include_served=1&table=${encodeURIComponent(
            String(tableId),
         )}`,
      ),
   ) as Order[];
}

export async function fetchOrder(
   client: ApiClient,
   orderId: number,
): Promise<Order> {
   return unwrap(
      await client.request<Order | Wrapped<Order>>(`/api/v1/orders/${orderId}`),
   ) as Order;
}

export async function createOrder(
   client: ApiClient,
   payload: CreateOrderPayload,
): Promise<Order> {
   return unwrap(
      await client.request<Order | Wrapped<Order>>('/api/v1/orders', {
         method: 'POST',
         body: payload,
         timeoutMs: 18_000,
      }),
   ) as Order;
}

export async function createComplement(
   client: ApiClient,
   orderId: number,
   payload: CreateOrderPayload,
): Promise<Preparation> {
   return unwrap(
      await client.request<Preparation | Wrapped<Preparation>>(
         `/api/v1/orders/${orderId}/complements`,
         { method: 'POST', body: payload, timeoutMs: 18_000 },
      ),
   ) as Preparation;
}

export async function updatePreparation(
   client: ApiClient,
   preparationId: number,
   expectedStatus: string,
   status: 'served',
): Promise<Preparation> {
   return unwrap(
      await client.request<Preparation | Wrapped<Preparation>>(
         `/api/v1/preparations/${preparationId}`,
         {
            method: 'PATCH',
            body: { status, expected_status: expectedStatus },
         },
      ),
   ) as Preparation;
}

export async function resolvePrintDocuments(
   client: ApiClient,
   request: PrintDocumentRequest,
   dots?: 416 | 576,
   cut?: boolean,
   duplicate = false,
): Promise<PrintDocument[]> {
   const payload = await client.request<{ documents: PrintDocument[] }>(
      '/api/v1/printing/documents/resolve',
      {
         method: 'POST',
         body: { ...request, ...(dots ? { dots, cut, duplicate } : {}) },
         timeoutMs: 15_000,
      },
   );
   return payload.documents ?? [];
}
