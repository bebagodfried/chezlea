import * as Keychain from 'react-native-keychain';
import type { AuthTokens } from '../types';

const serviceFor = (serverHash: string) =>
  `com.chezlea.serveur.tokens.${serverHash}`;

export async function saveTokens(
  serverHash: string,
  tokens: AuthTokens | null,
): Promise<void> {
  const service = serviceFor(serverHash);
  if (!tokens) {
    await Keychain.resetGenericPassword({ service });
    return;
  }
  const stored = await Keychain.setGenericPassword(
    'tokens',
    JSON.stringify(tokens),
    {
      service,
      accessible: Keychain.ACCESSIBLE.WHEN_UNLOCKED_THIS_DEVICE_ONLY,
    },
  );
  if (stored === false) {
    throw new Error('Impossible de sécuriser la session sur cet appareil.');
  }
}

export async function loadTokens(serverHash: string): Promise<AuthTokens | null> {
  try {
    const stored = await Keychain.getGenericPassword({
      service: serviceFor(serverHash),
    });
    if (!stored) return null;
    const parsed = JSON.parse(stored.password) as AuthTokens;
    if (!parsed?.access_token || !parsed?.refresh_token) return null;
    return parsed;
  } catch {
    return null;
  }
}

export async function clearTokens(serverHash: string): Promise<void> {
  try {
    await Keychain.resetGenericPassword({ service: serviceFor(serverHash) });
  } catch {
    // The token may already be absent; local business data must stay intact.
  }
}
