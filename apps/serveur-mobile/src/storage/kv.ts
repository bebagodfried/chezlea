import AsyncStorage from '@react-native-async-storage/async-storage';
import type {
  AuthUser,
  CatalogData,
  OrdersCache,
  PrintJob,
  PrintersConfig,
  QueuedOrder,
} from '../types';

const PREFIX = 'chezlea:serveur:v3';
const LAST_SERVER = `${PREFIX}:last-server`;
const LAST_USER = (serverHash: string) => `${PREFIX}:${serverHash}:last-user`;
const USER_BASE = (serverHash: string, userId: number) =>
  `${PREFIX}:${serverHash}:user:${userId}`;

const writes = new Map<string, Promise<void>>();

async function readJson<T>(key: string): Promise<T | null> {
  try {
    const raw = await AsyncStorage.getItem(key);
    return raw ? (JSON.parse(raw) as T) : null;
  } catch {
    return null;
  }
}

function enqueueWrite(key: string, operation: () => Promise<void>): Promise<void> {
  // Serialize writes and removals to the same key. Rapid cart taps must not
  // lose updates because two asynchronous operations race each other, and a
  // clear must never be undone by a save queued just before it.
  const previous = writes.get(key) ?? Promise.resolve();
  const next = previous.catch(() => undefined).then(operation);
  writes.set(key, next);
  return next.finally(() => {
    if (writes.get(key) === next) writes.delete(key);
  });
}

function writeJson(key: string, value: unknown): Promise<void> {
  return enqueueWrite(key, async () => {
    await AsyncStorage.setItem(key, JSON.stringify(value));
  });
}

export async function loadLastServer(): Promise<string | null> {
  return AsyncStorage.getItem(LAST_SERVER);
}

export async function saveLastServer(serverUrl: string): Promise<void> {
  await AsyncStorage.setItem(LAST_SERVER, serverUrl);
}

export async function loadLastUserId(serverHash: string): Promise<number | null> {
  const value = await AsyncStorage.getItem(LAST_USER(serverHash));
  const parsed = value ? Number(value) : NaN;
  return Number.isSafeInteger(parsed) && parsed > 0 ? parsed : null;
}

export async function saveLastUserId(
  serverHash: string,
  userId: number,
): Promise<void> {
  await AsyncStorage.setItem(LAST_USER(serverHash), String(userId));
}

export type CartDraft = {
  items: {
    articleId: number;
    name: string;
    price: number;
    quantity: number;
    comment: string;
    image: string | null;
    stock: number | null;
  }[];
  comment: string;
  type: 'sur_place' | 'a_emporter';
  tableId: number | null;
  updatedAt: string;
};

export class ScopedStore {
  readonly serverHash: string;
  readonly userId: number;
  private readonly base: string;

  constructor(serverHash: string, userId: number) {
    this.serverHash = serverHash;
    this.userId = userId;
    this.base = USER_BASE(serverHash, userId);
  }

  private key(name: string): string {
    return `${this.base}:${name}`;
  }

  /**
   * Printer settings belong to the restaurant tablet, not to the signed-in
   * server. They are shared by every server account on the same API.
   */
  private deviceKey(name: string): string {
    return `${PREFIX}:${this.serverHash}:device:${name}`;
  }

  async loadProfile(): Promise<AuthUser | null> {
    return readJson<AuthUser>(this.key('profile'));
  }

  async saveProfile(user: AuthUser): Promise<void> {
    await writeJson(this.key('profile'), user);
  }

  async loadCatalog(): Promise<CatalogData | null> {
    return readJson<CatalogData>(this.key('catalog'));
  }

  async saveCatalog(catalog: CatalogData): Promise<void> {
    await writeJson(this.key('catalog'), catalog);
  }

  async loadOrders(): Promise<OrdersCache | null> {
    return readJson<OrdersCache>(this.key('orders'));
  }

  async saveOrders(orders: OrdersCache): Promise<void> {
    await writeJson(this.key('orders'), orders);
  }

  async loadQueue(): Promise<QueuedOrder[]> {
    return (await readJson<QueuedOrder[]>(this.key('queue'))) ?? [];
  }

  async saveQueue(queue: QueuedOrder[]): Promise<void> {
    await writeJson(this.key('queue'), queue);
  }

  async loadCart(scope: string): Promise<CartDraft | null> {
    return readJson<CartDraft>(this.key(`cart:${scope}`));
  }

  async saveCart(scope: string, cart: CartDraft): Promise<void> {
    await writeJson(this.key(`cart:${scope}`), cart);
  }

  async clearCart(scope: string): Promise<void> {
    const key = this.key(`cart:${scope}`);
    await enqueueWrite(key, async () => {
      await AsyncStorage.removeItem(key);
    });
  }

  async loadLastCartScope(): Promise<string> {
    return (await AsyncStorage.getItem(this.key('cart-scope'))) ?? 'new';
  }

  async saveLastCartScope(scope: string): Promise<void> {
    await AsyncStorage.setItem(this.key('cart-scope'), scope);
  }

  async loadPrinters(): Promise<PrintersConfig | null> {
    return readJson<PrintersConfig>(this.deviceKey('printers'));
  }

  async savePrinters(config: PrintersConfig): Promise<void> {
    await writeJson(this.deviceKey('printers'), config);
  }

  async loadPrintJobs(): Promise<PrintJob[]> {
    return (await readJson<PrintJob[]>(this.key('print-jobs'))) ?? [];
  }

  async savePrintJobs(jobs: PrintJob[]): Promise<void> {
    await writeJson(this.key('print-jobs'), jobs.slice(0, 200));
  }
}

export { readJson as readStoredJson, writeJson as writeStoredJson };
