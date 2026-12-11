import React, {
  createContext,
  useCallback,
  useContext,
  useEffect,
  useMemo,
  useRef,
  useState,
} from 'react';
import type { AuthTokens, AuthUser, LoginResult } from '../types';
import { ApiClient, ApiError } from '../api/client';
import {
  fetchCurrentUser,
  login as loginRequest,
  logout as logoutRequest,
  verifyOtp as verifyOtpRequest,
} from '../api/endpoints';
import { loadTokens, saveTokens } from '../storage/secure';
import {
  loadLastServer,
  loadLastUserId,
  saveLastServer,
  saveLastUserId,
  ScopedStore,
} from '../storage/kv';
import { isServerAccount, normalizeBaseUrl, stableKey } from '../utils';

type ActiveState = {
  status: 'active';
  serverUrl: string;
  serverHash: string;
  client: ApiClient;
  store: ScopedStore;
  user: AuthUser;
  tokens: AuthTokens;
};

type SignedOutState = {
  status: 'signedOut';
  serverUrl: string | null;
  notice?: string | null;
};

type BlockedState = {
  status: 'blocked';
  serverUrl: string;
  serverHash: string;
  message: string;
  user: AuthUser | null;
};

export type AuthState =
  | { status: 'booting' }
  | ActiveState
  | SignedOutState
  | BlockedState;

type AuthContextValue = {
  state: AuthState;
  login: (
    serverUrl: string,
    identifier: string,
    password: string,
  ) => Promise<LoginResult>;
  verifyOtp: (
    serverUrl: string,
    otpToken: string,
    code: string,
  ) => Promise<void>;
  logout: () => Promise<void>;
  refreshUser: () => Promise<void>;
  clearNotice: () => void;
};

const AuthContext = createContext<AuthContextValue | null>(null);

function clientFor(
  serverUrl: string,
  serverHash: string,
  tokens: AuthTokens | null,
  onTokens: (next: AuthTokens | null) => Promise<void>,
  onUnauthorized: () => void,
): ApiClient {
  return new ApiClient({
    baseUrl: serverUrl,
    tokens,
    saveTokens: onTokens,
    onUnauthorized,
  });
}

export function AuthProvider({ children }: { children: React.ReactNode }) {
  const [state, setState] = useState<AuthState>({ status: 'booting' });
  const stateRef = useRef(state);
  stateRef.current = state;

  const setSignedOut = useCallback(
    (serverUrl: string | null, notice?: string | null) => {
      setState({ status: 'signedOut', serverUrl, notice });
    },
    [],
  );

  useEffect(() => {
    let cancelled = false;

    const boot = async () => {
      const lastServer = await loadLastServer();
      if (!lastServer) {
        if (!cancelled) setSignedOut(null);
        return;
      }
      let serverUrl: string;
      try {
        serverUrl = normalizeBaseUrl(lastServer);
      } catch {
        if (!cancelled) setSignedOut(null);
        return;
      }
      const serverHash = stableKey(serverUrl);
      const [tokens, userId] = await Promise.all([
        loadTokens(serverHash),
        loadLastUserId(serverHash),
      ]);
      if (!tokens || !userId) {
        if (!cancelled) setSignedOut(serverUrl);
        return;
      }
      const store = new ScopedStore(serverHash, userId);
      const profile = await store.loadProfile();
      if (!profile) {
        if (!cancelled) setSignedOut(serverUrl);
        return;
      }

      let currentClient: ApiClient;
      const save = async (next: AuthTokens | null) => {
        await saveTokens(serverHash, next);
        if (next) {
          setState((previous) =>
            previous.status === 'active'
              ? { ...previous, tokens: next }
              : previous,
          );
        }
      };
      currentClient = clientFor(serverUrl, serverHash, tokens, save, () => {
        setSignedOut(serverUrl, 'Session expirée. Reconnectez-vous.');
      });

      if (!isServerAccount(profile)) {
        if (!cancelled) {
          setState({
            status: 'blocked',
            serverUrl,
            serverHash,
            message:
              'Ce compte n’a pas le rôle serveur actif requis pour cette application.',
            user: profile,
          });
        }
        return;
      }

      if (!cancelled) {
        setState({
          status: 'active',
          serverUrl,
          serverHash,
          client: currentClient,
          store,
          user: profile,
          tokens,
        });
      }

      // Validate in the background. A network failure keeps the offline
      // session alive; only a definitive auth/role rejection changes the gate.
      try {
        const fresh = await fetchCurrentUser(currentClient);
        await store.saveProfile(fresh);
        if (!cancelled) {
          if (!isServerAccount(fresh)) {
            setState({
              status: 'blocked',
              serverUrl,
              serverHash,
              message:
                'Ce compte n’a pas le rôle serveur actif requis pour cette application.',
              user: fresh,
            });
          } else {
            setState((previous) =>
              previous.status === 'active'
                ? { ...previous, user: fresh }
                : previous,
            );
          }
        }
      } catch (error) {
        if (error instanceof ApiError && error.status === 401) {
          if (!cancelled) {
            setSignedOut(serverUrl, 'Session expirée. Reconnectez-vous.');
          }
        }
      }
    };

    boot().catch(() => {
      if (!cancelled) setSignedOut(null);
    });
    return () => {
      cancelled = true;
    };
  }, [setSignedOut]);

  const completeAuthentication = useCallback(
    async (
      serverUrl: string,
      serverHash: string,
      tokens: AuthTokens,
    ): Promise<void> => {
      await saveTokens(serverHash, tokens);
      await saveLastServer(serverUrl);
      const temporary = clientFor(serverUrl, serverHash, tokens, async (next) => {
        await saveTokens(serverHash, next);
      }, () => undefined);
      let user: AuthUser;
      try {
        user = await fetchCurrentUser(temporary);
      } catch (error) {
        await saveTokens(serverHash, null);
        if (error instanceof ApiError && error.status === 403) {
          throw new Error(
            'Adresse e-mail non vérifiée. Validez votre compte sur le web avant d’utiliser la tablette.',
          );
        }
        throw error;
      }
      if (!isServerAccount(user)) {
        await saveTokens(serverHash, null);
        setState({
          status: 'blocked',
          serverUrl,
          serverHash,
          message:
            'Ce compte n’a pas le rôle serveur actif requis. Connectez-vous avec un compte serveur actif.',
          user,
        });
        return;
      }
      await saveLastUserId(serverHash, user.id);
      const store = new ScopedStore(serverHash, user.id);
      await store.saveProfile(user);
      const client = clientFor(serverUrl, serverHash, tokens, async (next) => {
        await saveTokens(serverHash, next);
        if (!next) {
          setSignedOut(serverUrl, 'Session expirée. Reconnectez-vous.');
          return;
        }
        setState((previous) =>
          previous.status === 'active' ? { ...previous, tokens: next } : previous,
        );
      }, () => {
        setSignedOut(serverUrl, 'Session expirée. Reconnectez-vous.');
      });
      setState({
        status: 'active',
        serverUrl,
        serverHash,
        client,
        store,
        user,
        tokens,
      });
    },
    [setSignedOut],
  );

  const login = useCallback(
    async (
      serverUrlInput: string,
      identifier: string,
      password: string,
    ): Promise<LoginResult> => {
      const serverUrl = normalizeBaseUrl(serverUrlInput);
      const serverHash = stableKey(serverUrl);
      await saveLastServer(serverUrl);
      const temporary = clientFor(
        serverUrl,
        serverHash,
        null,
        async () => undefined,
        () => undefined,
      );
      const result = await loginRequest(temporary, identifier, password);
      if (result.kind === 'tokens') {
        await completeAuthentication(serverUrl, serverHash, result.tokens);
      }
      return result;
    },
    [completeAuthentication],
  );

  const verifyOtp = useCallback(
    async (serverUrlInput: string, otpToken: string, code: string) => {
      const serverUrl = normalizeBaseUrl(serverUrlInput);
      const serverHash = stableKey(serverUrl);
      await saveLastServer(serverUrl);
      const temporary = clientFor(
        serverUrl,
        serverHash,
        null,
        async () => undefined,
        () => undefined,
      );
      const tokens = await verifyOtpRequest(temporary, otpToken, code.trim());
      await completeAuthentication(serverUrl, serverHash, tokens);
    },
    [completeAuthentication],
  );

  const logout = useCallback(async () => {
    const current = stateRef.current;
    if (current.status === 'active') {
      try {
        await logoutRequest(current.client);
      } catch {
        // Local sign-out must succeed even if the API is unreachable; unsent
        // orders and carts stay on the device for the next login.
      }
      await saveTokens(current.serverHash, null);
      setSignedOut(current.serverUrl);
      return;
    }
    if (current.status === 'blocked') {
      await saveTokens(current.serverHash, null);
      setSignedOut(current.serverUrl);
      return;
    }
    setSignedOut(current.status === 'signedOut' ? current.serverUrl : null);
  }, [setSignedOut]);

  const refreshUser = useCallback(async () => {
    const current = stateRef.current;
    if (current.status !== 'active') return;
    const fresh = await fetchCurrentUser(current.client);
    await current.store.saveProfile(fresh);
    if (!isServerAccount(fresh)) {
      setState({
        status: 'blocked',
        serverUrl: current.serverUrl,
        serverHash: current.serverHash,
        message:
          'Ce compte n’a plus le rôle serveur actif requis pour cette application.',
        user: fresh,
      });
      return;
    }
    setState((previous) =>
      previous.status === 'active' ? { ...previous, user: fresh } : previous,
    );
  }, []);

  const clearNotice = useCallback(() => {
    setState((previous) =>
      previous.status === 'signedOut'
        ? { ...previous, notice: null }
        : previous,
    );
  }, []);

  const value = useMemo<AuthContextValue>(
    () => ({ state, login, verifyOtp, logout, refreshUser, clearNotice }),
    [state, login, verifyOtp, logout, refreshUser, clearNotice],
  );

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

export function useAuth(): AuthContextValue {
  const value = useContext(AuthContext);
  if (!value) throw new Error('useAuth must be used inside AuthProvider');
  return value;
}

export function useActiveAuth(): ActiveState {
  const { state } = useAuth();
  if (state.status !== 'active') {
    throw new Error('An active server session is required.');
  }
  return state;
}
