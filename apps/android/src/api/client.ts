import type { AuthTokens } from '../types';

export class ApiError extends Error {
  status: number;
  errors: Record<string, string[]>;
  code?: string;
  network: boolean;
  timeout: boolean;

  constructor(
    message: string,
    options: {
      status?: number;
      errors?: Record<string, string[]>;
      code?: string;
      network?: boolean;
      timeout?: boolean;
    } = {},
  ) {
    super(message);
    this.name = 'ApiError';
    this.status = options.status ?? 0;
    this.errors = options.errors ?? {};
    this.code = options.code;
    this.network = options.network ?? false;
    this.timeout = options.timeout ?? false;
  }
}

type RequestOptions = {
  method?: 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE';
  body?: unknown;
  auth?: 'access' | 'refresh' | 'none';
  timeoutMs?: number;
  signal?: AbortSignal;
  headers?: Record<string, string>;
};

type TokenSink = (tokens: AuthTokens | null) => void | Promise<void>;
type UnauthorizedHandler = () => void;

const DEFAULT_TIMEOUT = 12_000;

function readMessage(payload: unknown, fallback: string): string {
  if (payload && typeof payload === 'object') {
    const record = payload as Record<string, unknown>;
    if (typeof record.message === 'string' && record.message.trim()) {
      return record.message;
    }
  }
  return fallback;
}

function readErrors(payload: unknown): Record<string, string[]> {
  if (!payload || typeof payload !== 'object') return {};
  const errors = (payload as Record<string, unknown>).errors;
  if (!errors || typeof errors !== 'object') return {};
  const result: Record<string, string[]> = {};
  for (const [key, value] of Object.entries(errors as Record<string, unknown>)) {
    if (Array.isArray(value)) {
      result[key] = value.map(String);
    } else if (typeof value === 'string') {
      result[key] = [value];
    }
  }
  return result;
}

function validationMessage(errors: Record<string, string[]>): string {
  const messages = Object.values(errors).flat().filter(Boolean);
  return messages.length ? messages.join(' ') : '';
}

export class ApiClient {
  readonly baseUrl: string;
  private tokens: AuthTokens | null;
  private readonly saveTokens: TokenSink;
  private readonly onUnauthorized: UnauthorizedHandler;
  private refreshPromise: Promise<AuthTokens> | null = null;

  constructor(options: {
    baseUrl: string;
    tokens: AuthTokens | null;
    saveTokens: TokenSink;
    onUnauthorized: UnauthorizedHandler;
  }) {
    this.baseUrl = options.baseUrl;
    this.tokens = options.tokens;
    this.saveTokens = options.saveTokens;
    this.onUnauthorized = options.onUnauthorized;
  }

  getTokens(): AuthTokens | null {
    return this.tokens;
  }

  setTokens(tokens: AuthTokens | null): void {
    this.tokens = tokens;
  }

  async request<T>(path: string, options: RequestOptions = {}): Promise<T> {
    const auth = options.auth ?? 'access';
    const token =
      auth === 'none'
        ? null
        : auth === 'refresh'
          ? this.tokens?.refresh_token ?? null
          : this.tokens?.access_token ?? null;

    try {
      return await this.send<T>(path, options, token);
    } catch (error) {
      if (
        error instanceof ApiError &&
        error.status === 401 &&
        auth === 'access' &&
        this.tokens?.refresh_token
      ) {
        const refreshed = await this.refreshTokens();
        return this.send<T>(path, options, refreshed.access_token);
      }
      throw error;
    }
  }

  private async send<T>(
    path: string,
    options: RequestOptions,
    token: string | null,
  ): Promise<T> {
    const controller = new AbortController();
    let timedOut = false;
    const timeout = setTimeout(() => {
      timedOut = true;
      controller.abort();
    }, options.timeoutMs ?? DEFAULT_TIMEOUT);
    const abortListener = () => controller.abort();
    options.signal?.addEventListener('abort', abortListener);

    try {
      const headers: Record<string, string> = {
        Accept: 'application/json',
        ...options.headers,
      };
      if (options.body !== undefined) {
        headers['Content-Type'] = 'application/json';
      }
      if (token) headers.Authorization = `Bearer ${token}`;

      const response = await fetch(`${this.baseUrl}${path}`, {
        method: options.method ?? 'GET',
        headers,
        body: options.body === undefined ? undefined : JSON.stringify(options.body),
        signal: controller.signal,
      });

      const text = await response.text();
      let payload: unknown = null;
      if (text) {
        try {
          payload = JSON.parse(text);
        } catch {
          payload = text;
        }
      }

      if (!response.ok) {
        const errors = readErrors(payload);
        const message =
          validationMessage(errors) ||
          readMessage(payload, `Erreur serveur (${response.status}).`);
        throw new ApiError(message, {
          status: response.status,
          errors,
          code:
            payload && typeof payload === 'object'
              ? String((payload as Record<string, unknown>).code ?? '') || undefined
              : undefined,
        });
      }

      return payload as T;
    } catch (error) {
      if (error instanceof ApiError) throw error;
      const aborted = controller.signal.aborted;
      throw new ApiError(
        aborted
          ? 'Le serveur ne répond pas. Vérifiez la connexion et réessayez.'
          : 'Serveur injoignable. Vérifiez la connexion au réseau du restaurant.',
        { network: true, timeout: aborted && timedOut },
      );
    } finally {
      clearTimeout(timeout);
      options.signal?.removeEventListener('abort', abortListener);
    }
  }

  private refreshTokens(): Promise<AuthTokens> {
    if (this.refreshPromise) return this.refreshPromise;
    const refreshToken = this.tokens?.refresh_token;
    if (!refreshToken) {
      return Promise.reject(
        new ApiError('Session expirée. Reconnectez-vous.', { status: 401 }),
      );
    }
    this.refreshPromise = (async () => {
      try {
        const tokens = await this.send<AuthTokens>(
          '/api/v1/auth/refresh',
          { method: 'POST', auth: 'none' },
          refreshToken,
        );
        this.tokens = tokens;
        await this.saveTokens(tokens);
        return tokens;
      } catch (error) {
        if (
          error instanceof ApiError &&
          (error.status === 401 || error.status === 403)
        ) {
          this.tokens = null;
          await this.saveTokens(null);
          this.onUnauthorized();
        }
        throw error;
      } finally {
        this.refreshPromise = null;
      }
    })();
    return this.refreshPromise;
  }
}
