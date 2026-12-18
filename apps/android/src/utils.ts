/** Small, dependency-free helpers shared by the app and its tests. */

export function stableKey(input: string): string {
  // Two independent 32-bit hashes keep namespace collisions negligible without
  // pulling a crypto polyfill into the JS bundle.
  let a = 0x811c9dc5;
  let b = 0x9e3779b9;
  for (let index = 0; index < input.length; index += 1) {
    const code = input.charCodeAt(index);
    a ^= code;
    a = Math.imul(a, 0x01000193) >>> 0;
    b = Math.imul(b ^ code, 0x85ebca6b) >>> 0;
  }
  return `${a.toString(36)}${b.toString(36)}`;
}

export function createRequestKey(): string {
  const bytes = new Uint8Array(16);
  const cryptoObject = (
    globalThis as {
      crypto?: {
        getRandomValues?: (array: Uint8Array) => Uint8Array;
      };
    }
  ).crypto;
  if (cryptoObject?.getRandomValues) {
    cryptoObject.getRandomValues(bytes);
  } else {
    for (let index = 0; index < bytes.length; index += 1) {
      bytes[index] = Math.floor(Math.random() * 256);
    }
  }
  bytes[6] = (bytes[6] & 0x0f) | 0x40;
  bytes[8] = (bytes[8] & 0x3f) | 0x80;
  const hex = Array.from(bytes, (value) =>
    value.toString(16).padStart(2, '0'),
  ).join('');
  return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
}

export function normalizeBaseUrl(value: string): string {
  const trimmed = value.trim();
  if (!trimmed) throw new Error('Indiquez l’adresse du serveur.');
  if (trimmed.length > 2048) throw new Error('Adresse trop longue.');
  let url: URL;
  try {
    url = new URL(trimmed);
  } catch {
    throw new Error('Adresse du serveur invalide. Exemple : https://chelea.exemple.fr');
  }
  const isLocalDev =
    __DEV__ &&
    (url.hostname === 'localhost' ||
      url.hostname === '127.0.0.1' ||
      url.hostname === '10.0.2.2');
  if (url.protocol !== 'https:' && !(isLocalDev && url.protocol === 'http:')) {
    throw new Error('Utilisez une adresse HTTPS (le certificat du restaurant doit être installé sur la tablette).');
  }
  if (url.username || url.password) {
    throw new Error('Retirez l’identifiant et le mot de passe de l’adresse.');
  }
  if (url.pathname !== '/' && url.pathname !== '') {
    throw new Error('Indiquez seulement l’adresse et le port, sans chemin.');
  }
  if (url.search || url.hash) {
    throw new Error('Retirez les paramètres et le fragment de l’adresse.');
  }
  return url.origin;
}

export function formatMoney(fcfa: number): string {
  const sign = fcfa < 0 ? '−' : '';
  const absolute = Math.round(Math.abs(fcfa));
  const grouped = absolute.toLocaleString('fr-FR').replace(/\u202f/g, ' ');
  return `${sign}${grouped} FCFA`;
}

/** API article prices are integer FCFA; local snapshots keep the same unit. */
export function priceToFcfa(price: string | number): number {
  if (typeof price === 'number') return Math.round(price);
  const normalized = price.replace(/\s/g, '').replace(',', '.');
  const parsed = Number(normalized);
  return Number.isFinite(parsed) ? Math.round(parsed) : 0;
}

export function formatDateTime(value: string | null | undefined): string {
  if (!value) return '—';
  const date = new Date(value);
  if (Number.isNaN(date.getTime())) return '—';
  return date.toLocaleString('fr-FR', {
    day: '2-digit',
    month: '2-digit',
    hour: '2-digit',
    minute: '2-digit',
  });
}

export function formatTime(value: string): string {
  return new Date(value).toLocaleTimeString('fr-FR', {
    hour: '2-digit',
    minute: '2-digit',
  });
}

export function displayName(user: {
  firstname: string | null;
  lastname: string | null;
  username: string;
}): string {
  const full = `${user.firstname ?? ''} ${user.lastname ?? ''}`.trim();
  return full || user.username;
}

export function isServerAccount(user: {
  active: boolean;
  roles: string[];
}): boolean {
  return user.active && user.roles.includes('serveur');
}

export function todayLabel(value: string | null | undefined): string {
  if (!value) return '';
  const date = new Date(value);
  const now = new Date();
  if (date.toDateString() === now.toDateString()) return 'Aujourd’hui';
  return date.toLocaleDateString('fr-FR', {
    weekday: 'long',
    day: 'numeric',
    month: 'long',
  });
}

type TableAvailability = {
  active?: boolean;
  available?: boolean;
};

export function isTableAvailableForOrder(table: TableAvailability): boolean {
  return table.active !== false && table.available !== false;
}

export function groupOrdersByTable<T extends OrderLike>(orders: T[]): {
  key: string;
  label: string;
  orders: T[];
  total: number;
}[] {
  const groups = new Map<
    string,
    { key: string; label: string; orders: T[]; total: number }
  >();
  for (const order of orders) {
    if (order.status === 'cancelled' || order.status === 'canceled') continue;
    const key = order.table_id ? `table-${order.table_id}` : 'emporter';
    const label = order.table_id ? order.table ?? `Table #${order.table_id}` : 'À emporter';
    const group = groups.get(key) ?? { key, label, orders: [], total: 0 };
    group.orders.push(order);
    group.total += Number(order.solde ?? order.total ?? 0);
    groups.set(key, group);
  }
  return Array.from(groups.values()).sort((left, right) => {
    if (left.key === 'emporter') return 1;
    if (right.key === 'emporter') return -1;
    return left.label.localeCompare(right.label, 'fr');
  });
}

export type OrderLike = {
  table_id: number | null;
  table: string | null;
  total: string | number;
  solde?: string | number;
  status: string;
};
