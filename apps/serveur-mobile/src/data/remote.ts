import { useCallback, useEffect, useRef, useState } from 'react';
import { useFocusEffect } from '@react-navigation/native';
import { useActiveAuth } from '../auth/AuthProvider';
import type { CatalogData, Order } from '../types';
import { fetchCatalog, fetchOrders } from '../api/endpoints';
import { ApiError } from '../api/client';

const AUTO_REFRESH_MS = 20_000;

type DataState<T> = {
  data: T;
  loading: boolean;
  refreshing: boolean;
  error: string | null;
  syncedAt: string | null;
  refresh: (options?: { force?: boolean }) => Promise<void>;
};

function errorMessage(error: unknown): string {
  if (error instanceof ApiError) {
    if (error.network) {
      return 'Serveur injoignable. Les données affichées proviennent du dernier échange réussi.';
    }
    return error.message;
  }
  return 'Chargement impossible pour le moment.';
}

export function useOrdersData(): DataState<Order[]> {
  const { client, store } = useActiveAuth();
  const [data, setData] = useState<Order[]>([]);
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [syncedAt, setSyncedAt] = useState<string | null>(null);
  const loaded = useRef(false);
  const inFlight = useRef<Promise<void> | null>(null);
  const lastFetch = useRef(0);
  const mounted = useRef(true);

  useEffect(() => {
    mounted.current = true;
    return () => {
      mounted.current = false;
    };
  }, []);

  useEffect(() => {
    let cancelled = false;
    const boot = async () => {
      const cached = await store.loadOrders();
      if (cancelled) return;
      if (cached) {
        setData(cached.orders);
        setSyncedAt(cached.syncedAt);
      }
      loaded.current = true;
      setLoading(false);
    };
    boot().catch(() => {
      if (!cancelled) {
        loaded.current = true;
        setLoading(false);
      }
    });
    return () => {
      cancelled = true;
    };
  }, [store]);

  const refresh = useCallback(
    async (options?: { force?: boolean }) => {
      if (inFlight.current) return inFlight.current;
      if (
        !options?.force &&
        Date.now() - lastFetch.current < AUTO_REFRESH_MS &&
        lastFetch.current > 0
      ) {
        return;
      }
      const task = (async () => {
        if (mounted.current) {
          setRefreshing(true);
          setError(null);
        }
        try {
          const orders = await fetchOrders(client);
          const when = new Date().toISOString();
          await store.saveOrders({ orders, syncedAt: when });
          lastFetch.current = Date.now();
          if (mounted.current) {
            setData(orders);
            setSyncedAt(when);
          }
        } catch (caught) {
          if (mounted.current) setError(errorMessage(caught));
        } finally {
          if (mounted.current) {
            setRefreshing(false);
            setLoading(false);
          }
        }
      })();
      inFlight.current = task;
      try {
        await task;
      } finally {
        if (inFlight.current === task) inFlight.current = null;
      }
    },
    [client, store],
  );

  useFocusEffect(
    useCallback(() => {
      let cancelled = false;
      void store.loadOrders().then((cached) => {
        if (!cancelled && cached) {
          setData(cached.orders);
          setSyncedAt(cached.syncedAt);
        }
      }).catch(() => {});
      void refresh({ force: true });
      return () => { cancelled = true; };
    }, [refresh, store]),
  );

  return { data, loading, refreshing, error, syncedAt, refresh };
}

export function useCatalogData(): DataState<CatalogData> {
  const { client, store } = useActiveAuth();
  const empty: CatalogData = {
    articles: [],
    families: [],
    tables: [],
    syncedAt: new Date(0).toISOString(),
  };
  const [data, setData] = useState<CatalogData>(empty);
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [syncedAt, setSyncedAt] = useState<string | null>(null);
  const inFlight = useRef<Promise<void> | null>(null);
  const lastFetch = useRef(0);
  const mounted = useRef(true);

  useEffect(() => {
    mounted.current = true;
    return () => {
      mounted.current = false;
    };
  }, []);

  useEffect(() => {
    let cancelled = false;
    const boot = async () => {
      const cached = await store.loadCatalog();
      if (cancelled) return;
      if (cached) {
        setData(cached);
        setSyncedAt(cached.syncedAt);
      }
      setLoading(false);
    };
    boot().catch(() => {
      if (!cancelled) setLoading(false);
    });
    return () => {
      cancelled = true;
    };
  }, [store]);

  const refresh = useCallback(
    async (options?: { force?: boolean }) => {
      if (inFlight.current) return inFlight.current;
      if (
        !options?.force &&
        Date.now() - lastFetch.current < AUTO_REFRESH_MS &&
        lastFetch.current > 0
      ) {
        return;
      }
      const task = (async () => {
        if (mounted.current) {
          setRefreshing(true);
          setError(null);
        }
        try {
          const catalog = await fetchCatalog(client);
          await store.saveCatalog(catalog);
          lastFetch.current = Date.now();
          if (mounted.current) {
            setData(catalog);
            setSyncedAt(catalog.syncedAt);
          }
        } catch (caught) {
          if (mounted.current) setError(errorMessage(caught));
        } finally {
          if (mounted.current) {
            setRefreshing(false);
            setLoading(false);
          }
        }
      })();
      inFlight.current = task;
      try {
        await task;
      } finally {
        if (inFlight.current === task) inFlight.current = null;
      }
    },
    [client, store],
  );

  useFocusEffect(
    useCallback(() => {
      void refresh();
    }, [refresh]),
  );

  return { data, loading, refreshing, error, syncedAt, refresh };
}
