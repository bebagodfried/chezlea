export type PageData<T> = {
  data: T[];
  page: number;
  last_page: number;
  total: number;
};
export type StockArticle = {
  active: boolean;
  unit: string;
  stock_threshold: number;
  id: number;
  name: string;
  family: string | null;
  stock: number | null;
};
export type Inventory = {
  can_manage: boolean;
  summary: { tracked: number; untracked: number; low: number; out: number };
  articles: PageData<StockArticle>;
  movements: PageData<{
    id: number;
    article: string;
    user: string | null;
    nature: string;
    quantite: string;
    stock_avant: string | null;
    stock_apres: string | null;
    motif: string;
    survenu_le: string;
  }>;
};
export type CashPolicy = {
  modes: Record<string, boolean>;
  partial_payments: boolean;
  discounts: boolean;
};
export type CashBalance = {
  fond_initial: string;
  encaissements_especes: string;
  remboursements_especes: string;
  decaissements: string;
  attendu: string;
  modes: Record<
    string,
    { encaissements: string; remboursements: string; net: string }
  >;
};
export type CashSession = {
  user_id?: number;
  cashier?: string;
  bilan?: CashBalance;
  bilan_cloture?: CashBalance | null;
  montant_attendu?: string | null;
  id: number;
  date_operationnelle: string;
  fond_initial: string;
  attendu?: string;
  montant_compte?: string | null;
  ecart?: string | null;
  motif_ecart?: string | null;
  ouverte_le: string;
  cloturee_le?: string | null;
};
export type CashData = {
  can_manage: boolean;
  policy?: CashPolicy;
  can_configure?: boolean;
  decaissements?: {
    id: number;
    uuid: string;
    montant: string;
    motif: string;
    categorie: string;
    reference: string | null;
    survenu_le: string;
    session_caisse_id: number;
  }[];
  remboursements?: {
    id: number;
    uuid: string;
    montant: string;
    motif: string;
    mode: string;
    order_id: number;
    paiement_id: number;
    encaisse_le: string;
    session_caisse_id: number;
  }[];
  today: string;
  current: CashSession | null;
  sessions: CashSession[];
  encaissements: {
    user_id?: number;
    cashier?: string;
    id: number;
    uuid: string;
    montant_recu: string | null;
    monnaie_rendue: string | null;
    montant: string;
    remise: string;
    mode: string;
    order_ids: number[];
    encaisse_le: string;
  }[];
};
export const money = (value: string | number) =>
  `${Number(value).toLocaleString("fr-FR", { maximumFractionDigits: 2 })} FCFA`;
export const paymentModes: Record<string, string> = {
  especes: "Espèce",
  tmoney: "Tmoney",
  flooz: "Flooz",
  carte: "Carte bancaire",
};

export const paymentModeLabels: Record<string, string> = {
  ...paymentModes,
  mobile_money: "Mobile Money (ancien)",
  autre: "Autre (ancien)",
};
