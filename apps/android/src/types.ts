export type RoleName =
   | 'serveur'
   | 'cuisine'
   | 'admin'
   | 'user'
   | 'caissier'
   | 'superviseur'
   | string;

export type AuthUser = {
   id: number;
   uuid?: string;
   username: string;
   firstname: string | null;
   lastname: string | null;
   email: string | null;
   email_verified_at?: string | null;
   active: boolean;
   two_fa_enabled?: boolean;
   roles: RoleName[];
   permissions?: string[];
};

export type AuthTokens = {
   access_token: string;
   refresh_token: string;
   token_type: string;
   expires_in?: number;
   user?: {
      id: number;
      username: string;
      firstname: string | null;
      lastname: string | null;
      email: string | null;
   };
};

export type LoginSuccess = { kind: 'tokens'; tokens: AuthTokens };
export type LoginOtp = { kind: 'otp'; otpToken: string; message?: string };
export type LoginResult = LoginSuccess | LoginOtp;

export type Article = {
   uuid?: string;
   id: number;
   name: string;
   price: number;
   familly_id: number;
   family: string | null;
   description: string | null;
   image: string | null;
   tag: string | null;
   stock: number | null;
   active: boolean;
   unit: string | null;
   stock_threshold: number;
};

export type Family = {
   uuid?: string;
   id: number;
   name: string;
   description: string | null;
   active: boolean;
   articles_count?: number;
};

export type RestaurantTable = {
   uuid?: string;
   id: number;
   label: string;
   description: string | null;
   active: boolean;
   available: boolean;
};

export type OrderItem = {
   uuid?: string;
   id: number;
   article_id: number;
   name: string | null;
   annule_le: string | null;
   commentaire: string | null;
   bon_preparation_id: number | null;
   quantity: number;
   price: number;
   status: string;
};

export type Preparation = {
   id: number;
   uuid?: string;
   order_id: number;
   numero: number;
   status: 'pending' | 'preparing' | 'ready' | 'served' | string;
   commentaire: string | null;
   emise_le: string | null;
   preparee_le: string | null;
   prete_le: string | null;
   servie_le: string | null;
   created_at: string | null;
   print_key?: string;
   items?: OrderItem[];
   order?: {
      id: number;
      uuid?: string;
      type: string;
      table: string | null;
      status: string;
      server_id: number;
      commentaire: string | null;
      server: string | null;
   };
};

export type Order = {
   uuid?: string;
   id: number;
   table_id: number | null;
   table: string | null;
   server_id: number;
   server: {
      id: number;
      uuid?: string;
      name: string;
      username: string;
   } | null;
   type: 'sur_place' | 'a_emporter' | string;
   status: 'pending' | 'paid' | 'cancelled' | 'canceled' | string;
   total: string | number;
   remise: string;
   solde: string;
   montant_annule: string;
   a_rembourser: string;
   commentaire: string | null;
   date_validation: string | null;
   created_at: string | null;
   preparations?: Preparation[];
   items?: OrderItem[];
};

export type CatalogData = {
   articles: Article[];
   families: Family[];
   tables: RestaurantTable[];
   syncedAt: string;
};

export type OrdersCache = {
   orders: Order[];
   syncedAt: string;
};

export type CreateOrderPayload = {
   owner_id?: number;
   cle_idempotence: string;
   type: 'sur_place' | 'a_emporter';
   table_id: number | null;
   commentaire: string | null;
   items: {
      article_id: number;
      quantity: number;
      commentaire: string | null;
   }[];
};

export type PrintLayoutBlock =
   | {
        type: 'text';
        text: string;
        size?: 'brand' | 'heading' | 'large' | 'normal' | 'small';
        bold?: boolean;
        align?: 'left' | 'center' | 'right';
     }
   | { type: 'rule' }
   | {
        type: 'columns';
        left: string;
        right: string;
        bold?: boolean;
        size?: string;
     }
   | {
        type: 'item';
        quantity: string;
        name: string;
        total?: string | null;
     };

export type PrintLayout = {
   version: 1;
   blocks: PrintLayoutBlock[];
};

export type PrintDestination = 'caisse' | 'cuisine';

export type PrintDocument = {
   key: string;
   type: string;
   destination: PrintDestination;
   content: string;
   layout: PrintLayout;
   escpos?: string;
   guard?: {
      orders?: number[];
      items?: number[];
   };
};

export type PrintDocumentRequest =
   | { type: 'preparation'; id: number; key: string }
   | { type: 'table'; order_ids: number[] }
   | { type: 'receipt'; id: number };

export type PrinterConfig = {
   enabled: boolean;
   host: string;
   port: number;
   dots: 416 | 576;
   cut: boolean;
};

export type PrintersConfig = {
   caisse: PrinterConfig;
   cuisine: PrinterConfig;
};

export type QueueStatus = 'pending' | 'uncertain' | 'rejected';

export type QueueKind = 'order' | 'complement';

export type QueuedOrderSnapshot = {
   kind: QueueKind;
   orderId?: number;
   tableId: number | null;
   tableLabel: string | null;
   type: 'sur_place' | 'a_emporter';
   commentaire: string | null;
   total: number;
   items: {
      articleId: number;
      name: string;
      price: number;
      quantity: number;
      commentaire: string | null;
   }[];
};

export type QueuedOrder = {
   localId: string;
   createdAt: string;
   updatedAt: string;
   status: QueueStatus;
   attempts: number;
   lastError?: string | null;
   payload: CreateOrderPayload;
   snapshot: QueuedOrderSnapshot;
};

export type PrintJobKind = 'preparation' | 'table' | 'test';

export type PrintJobState =
   | 'pending'
   | 'sending'
   | 'sent'
   | 'failed'
   | 'uncertain'
   | 'skipped';

export type PrintJob = {
   id: string;
   sourceKey: string;
   createdAt: string;
   updatedAt: string;
   userId: number;
   kind: PrintJobKind;
   destination: PrintDestination;
   documentType?: string;
   label: string;
   state: PrintJobState;
   attempts: number;
   error?: string | null;
   sentAt?: string | null;
   duplicate?: boolean;
   request?: PrintDocumentRequest;
   localOrderId?: string;
   orderId?: number;
   test?: boolean;
};
