import type {
   PrintDestination,
   PrintDocument,
   PrintDocumentRequest,
   PrinterConfig,
   PrintersConfig,
   PrintJob,
   PrintLayout,
} from '../types';
import { resolvePrintDocuments } from '../api/endpoints';
import type { ApiClient } from '../api/client';
import { ApiError } from '../api/client';
import { createRequestKey } from '../utils';
import { renderLayoutToEscPos, renderTextFallback, testLayout } from './escpos';
import { PrinterTransportError, sendToPrinter } from './tcp';

export function defaultPrinters(): PrintersConfig {
   return {
      caisse: { enabled: false, host: '', port: 9100, dots: 576, cut: true },
      cuisine: { enabled: false, host: '', port: 9100, dots: 576, cut: true },
   };
}

export function normalizePrinter(config: PrinterConfig): PrinterConfig {
   return {
      enabled: Boolean(config.enabled),
      host: String(config.host ?? '').trim(),
      port:
         Number.isSafeInteger(Number(config.port)) && Number(config.port) > 0
            ? Number(config.port)
            : 9100,
      dots: config.dots === 416 ? 416 : 576,
      cut: config.cut !== false,
   };
}

export function printSourceKey(
   request: PrintDocumentRequest,
   destination: PrintDestination,
   documentType?: string,
): string {
   if (request.type === 'preparation') {
      return `prep:${request.id}:${request.key}:${destination}:${
         documentType ?? ''
      }`;
   }
   if (request.type === 'receipt') {
      return `receipt:${request.id}:${destination}`;
   }
   const ids = [...request.order_ids].sort((left, right) => left - right);
   return `table:${ids.join(',')}:${destination}`;
}

export function makePrintJob(options: {
   userId: number;
   request?: PrintDocumentRequest;
   destination: PrintDestination;
   documentType?: string;
   label: string;
   kind: PrintJob['kind'];
   localOrderId?: string;
   orderId?: number;
   duplicate?: boolean;
   test?: boolean;
}): PrintJob {
   const now = new Date().toISOString();
   const sourceKey = options.request
      ? printSourceKey(
           options.request,
           options.destination,
           options.documentType,
        )
      : `test:${options.destination}:${createRequestKey()}`;
   return {
      id: createRequestKey(),
      sourceKey,
      createdAt: now,
      updatedAt: now,
      userId: options.userId,
      kind: options.kind,
      destination: options.destination,
      documentType: options.documentType,
      label: options.label,
      state: 'pending',
      attempts: 0,
      duplicate: options.duplicate,
      request: options.request,
      localOrderId: options.localOrderId,
      orderId: options.orderId,
      test: options.test,
   };
}

function messageFor(error: unknown): string {
   if (error instanceof ApiError) {
      if (error.status === 401)
         return 'Session expirée : reconnectez-vous avant d’imprimer.';
      if (error.status === 403) return 'Accès refusé pour ce document.';
      if (error.status === 404) return 'Document introuvable sur le serveur.';
      if (error.status === 422) return error.message;
      if (error.network) {
         return 'Serveur indisponible : le ticket n’a pas été envoyé. Réessayez quand la connexion revient.';
      }
      return error.message;
   }
   if (error instanceof PrinterTransportError) return error.message;
   if (error instanceof Error) return error.message;
   return 'Impression impossible.';
}

function selectDocument(
   documents: PrintDocument[],
   job: PrintJob,
): PrintDocument | null {
   return (
      documents.find(
         document =>
            document.destination === job.destination &&
            (!job.documentType || document.type === job.documentType),
      ) ?? null
   );
}

function decodeBase64(value: string): Uint8Array {
   const alphabet =
      'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+/';
   const output: number[] = [];
   let accumulator = 0;
   let bits = 0;
   for (const character of value) {
      if (character === '=') break;
      const digit = alphabet.indexOf(character);
      if (digit < 0) continue;
      accumulator = (accumulator << 6) | digit;
      bits += 6;
      if (bits >= 8) {
         bits -= 8;
         output.push((accumulator >> bits) & 0xff);
         accumulator &= (1 << bits) - 1;
      }
   }
   return Uint8Array.from(output);
}

type ExecuteOptions = {
   client: ApiClient;
   printers: PrintersConfig;
   job: PrintJob;
   persist: (job: PrintJob) => Promise<void>;
};

/**
 * Resolve fresh API print data then send it over raw TCP. A "sent" state only
 * means the printer accepted the TCP write; it is never proof that paper came
 * out. Each destination has an independent job and result.
 */
export async function executePrintJob({
   client,
   printers,
   job,
   persist,
}: ExecuteOptions): Promise<PrintJob> {
   const config = normalizePrinter(printers[job.destination]);
   if (!job.test && (!config.enabled || !config.host)) {
      const failed: PrintJob = {
         ...job,
         state: 'failed',
         updatedAt: new Date().toISOString(),
         error:
            job.destination === 'caisse'
               ? 'Imprimante caisse non configurée ou désactivée. Configurez-la dans Réglages.'
               : 'Imprimante cuisine non configurée ou désactivée. Configurez-la dans Réglages.',
      };
      await persist(failed);
      return failed;
   }

   let layout: PrintLayout;
   let renderedBytes: Uint8Array | null = null;
   let fallbackContent = '';
   try {
      if (job.test) {
         layout = testLayout(job.destination);
      } else if (job.request) {
         const documents = await resolvePrintDocuments(
            client,
            job.request,
            config.dots,
            config.cut,
            job.duplicate ?? false,
         );
         const document = selectDocument(documents, job);
         if (!document) {
            const skipped: PrintJob = {
               ...job,
               state: 'skipped',
               updatedAt: new Date().toISOString(),
               attempts: job.attempts + 1,
               error:
                  job.destination === 'cuisine'
                     ? 'Aucun article à préparer pour la cuisine (articles suivis en stock ou annulés).'
                     : 'Aucun ticket à imprimer pour ce document.',
            };
            await persist(skipped);
            return skipped;
         }
         layout = document.layout;
         renderedBytes = document.escpos ? decodeBase64(document.escpos) : null;
         fallbackContent = document.content;
      } else {
         throw new Error('Document d’impression manquant.');
      }
      if (job.duplicate && !renderedBytes) {
         layout = {
            version: 1,
            blocks: [
               {
                  type: 'text',
                  text: 'DUPLICATA',
                  size: 'heading',
                  bold: true,
                  align: 'center',
               },
               ...layout.blocks,
            ],
         };
         fallbackContent = `DUPLICATA\n${fallbackContent}`;
      }
   } catch (error) {
      const failed: PrintJob = {
         ...job,
         state: 'failed',
         updatedAt: new Date().toISOString(),
         attempts: job.attempts + 1,
         error: messageFor(error),
      };
      await persist(failed);
      return failed;
   }

   const sending: PrintJob = {
      ...job,
      state: 'sending',
      updatedAt: new Date().toISOString(),
      attempts: job.attempts + 1,
      error: null,
   };
   await persist(sending);

   let bytes: Uint8Array;
   try {
      bytes =
         renderedBytes ?? renderLayoutToEscPos(layout, config.dots, config.cut);
   } catch {
      try {
         bytes = renderTextFallback(fallbackContent, config.dots, config.cut);
      } catch (error) {
         const failed: PrintJob = {
            ...sending,
            state: 'failed',
            updatedAt: new Date().toISOString(),
            error: messageFor(error),
         };
         await persist(failed);
         return failed;
      }
   }

   try {
      await sendToPrinter(config, bytes);
      const sent: PrintJob = {
         ...sending,
         state: 'sent',
         updatedAt: new Date().toISOString(),
         sentAt: new Date().toISOString(),
         error: 'Transmis à l’imprimante par le réseau. Cela ne prouve pas que le papier est sorti : contrôlez la découpe.',
      };
      await persist(sent);
      return sent;
   } catch (error) {
      const uncertain =
         error instanceof PrinterTransportError ? error.uncertain : true;
      const failed: PrintJob = {
         ...sending,
         state: uncertain ? 'uncertain' : 'failed',
         updatedAt: new Date().toISOString(),
         error: messageFor(error),
      };
      await persist(failed);
      return failed;
   }
}
