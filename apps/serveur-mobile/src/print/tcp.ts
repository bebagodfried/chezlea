import { PermissionsAndroid, Platform } from 'react-native';
import TcpSocket from 'react-native-tcp-socket';
import type { PrinterConfig } from '../types';

export class PrinterTransportError extends Error {
  /** True when some bytes may already have reached the printer. */
  readonly uncertain: boolean;

  constructor(message: string, uncertain: boolean) {
    super(message);
    this.name = 'PrinterTransportError';
    this.uncertain = uncertain;
  }
}

let localNetworkPermission: Promise<boolean> | null = null;

async function ensureLocalNetworkPermission(): Promise<boolean> {
  if (Platform.OS !== 'android' || Platform.Version < 37) return true;
  if (!localNetworkPermission) {
    const attempt = (async () => {
      try {
        const permission = 'android.permission.ACCESS_LOCAL_NETWORK' as never;
        const granted = await PermissionsAndroid.check(permission);
        if (granted) return true;
        const result = await PermissionsAndroid.request(permission);
        return result === PermissionsAndroid.RESULTS.GRANTED;
      } catch {
        return false;
      }
    })();
    localNetworkPermission = attempt;
    // Only remember a grant. A denial must be retried after the user changes
    // the Android setting, otherwise the next test would keep failing.
    attempt.then((granted) => {
      if (!granted && localNetworkPermission === attempt) {
        localNetworkPermission = null;
      }
    }).catch(() => {
      if (localNetworkPermission === attempt) localNetworkPermission = null;
    });
  }
  return localNetworkPermission;
}

export function resetLocalNetworkPermissionCache(): void {
  localNetworkPermission = null;
}

export async function sendToPrinter(
  config: PrinterConfig,
  bytes: Uint8Array,
  timeoutMs = 8_000,
): Promise<void> {
  if (!config.host.trim()) {
    throw new PrinterTransportError(
      'Adresse IP de l’imprimante non configurée.',
      false,
    );
  }
  const permitted = await ensureLocalNetworkPermission();
  if (!permitted) {
    throw new PrinterTransportError(
      'Accès au réseau local refusé. Autorisez Chez Léa Serveur à accéder aux appareils du réseau dans les réglages Android.',
      false,
    );
  }

  return new Promise<void>((resolve, reject) => {
    let connected = false;
    let wrote = false;
    let finished = false;
    let timer: ReturnType<typeof setTimeout>;

    const finish = (error?: PrinterTransportError) => {
      if (finished) return;
      finished = true;
      clearTimeout(timer);
      try {
        socket.destroy();
      } catch {
        // Socket may already be closed.
      }
      if (error) reject(error);
      else resolve();
    };

    const socket = TcpSocket.createConnection(
      {
        host: config.host.trim(),
        port: config.port,
        connectTimeout: timeoutMs,
      },
      () => {
        connected = true;
        try {
          socket.setNoDelay(true);
          socket.write(bytes, undefined, (error?: Error) => {
            if (error) {
              finish(
                new PrinterTransportError(
                  'Écriture interrompue : vérifiez le papier avant toute réimpression.',
                  true,
                ),
              );
              return;
            }
            wrote = true;
            try {
              socket.end();
            } catch {
              // The write callback already confirms the kernel accepted bytes.
            }
            finish();
          });
        } catch {
          finish(
            new PrinterTransportError(
              'Envoi interrompu après connexion : vérifiez le papier avant toute réimpression.',
              true,
            ),
          );
        }
      },
    );

    timer = setTimeout(() => {
      finish(
        new PrinterTransportError(
          connected || wrote
            ? 'Délai dépassé après connexion : vérifiez le papier avant toute réimpression.'
            : 'Imprimante injoignable (délai dépassé). Aucun octet n’a été confirmé envoyé.',
          connected || wrote,
        ),
      );
    }, timeoutMs);

    socket.on('error', () => {
      finish(
        new PrinterTransportError(
          connected || wrote
            ? 'Connexion interrompue pendant l’envoi : vérifiez le papier avant toute réimpression.'
            : 'Connexion refusée ou réseau local inaccessible. Vérifiez l’adresse IP et l’imprimante.',
          connected || wrote,
        ),
      );
    });
    socket.on('timeout', () => {
      finish(
        new PrinterTransportError(
          connected || wrote
            ? 'Délai d’écriture dépassé : vérifiez le papier avant toute réimpression.'
            : 'Imprimante injoignable (délai dépassé). Aucun octet n’a été confirmé envoyé.',
          connected || wrote,
        ),
      );
    });
  });
}
