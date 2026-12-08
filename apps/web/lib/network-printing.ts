export type PrinterEndpoint = {
  host: string;
  port: number;
  dots: number;
  cut: boolean;
};
export type PrintJob = {
  reference: string;
  id: number;
  uuid: string;
  user_id: number;
  document_type: string;
  destination: "caisse" | "cuisine";
  status: string;
  attempts: number;
  error: string | null;
  original_id: number | null;
  motif: string | null;
  created_at: string;
  sent_at: string | null;
};
export type NetworkPrinting = {
  mode: "browser" | "network";
  can_configure: boolean;
  printers: Record<"caisse" | "cuisine", PrinterEndpoint> | null;
  jobs: PrintJob[];
};
export const printStatusLabels: Record<string, string> = {
  pending: "En attente",
  processing: "Préparation",
  sending: "Envoi en cours",
  sent: "Transmis à l’imprimante",
  failed: "Échec avant envoi",
  uncertain: "Résultat incertain",
  obsolete: "Document périmé",
  paused: "Suspendue — reprise manuelle",
};
export const printDocumentLabels: Record<string, string> = {
  bon_cuisine: "Bon cuisine",
  ticket_client: "Ticket de caisse à régler",
  reglement_client: "Reçu de paiement",
  ticket_table: "Ticket de table",
  test: "Test d’impression",
};
