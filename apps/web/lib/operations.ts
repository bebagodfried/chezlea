export type PageData<T> = {
  data: T[];
  page: number;
  last_page: number;
  total: number;
};
export type StockArticle = {
  id: number;
  name: string;
  family: string | null;
  stock: number | null;
};
export type Inventory = {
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
export type CashSession = {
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
  today: string;
  current: CashSession | null;
  sessions: CashSession[];
  encaissements: {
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
  especes: "Espèces",
  mobile_money: "Mobile Money",
  carte: "Carte",
  autre: "Autre",
};
