// One durable record per request: concurrent tabs cannot overwrite the entire queue.
const PREFIX = "chezlea_pending_v2_";
const LEGACY = "chezlea_order_queue";
const PROFILE = "chezlea_offline_profile_v1";
const SNAPSHOT = "chezlea_offline_snapshot_v1_";
const DRAFT = "chezlea_offline_draft_v1_";

export function createOfflineStore(storage) {
  function parse(value) {
    try {
      return value === null ? null : JSON.parse(value);
    } catch {
      throw new Error(
        "Données locales illisibles. Ne les effacez pas ; contactez le responsable.",
      );
    }
  }
  function migrate() {
    const legacy = parse(storage.getItem(LEGACY));
    if (legacy === null) return;
    if (!Array.isArray(legacy)) throw new Error("File locale illisible.");
    for (const order of legacy) {
      if (!order?.localId) throw new Error("Commande locale sans référence.");
      if (storage.getItem(PREFIX + order.localId) === null)
        storage.setItem(PREFIX + order.localId, JSON.stringify(order));
    }
    storage.removeItem(LEGACY);
  }
  function all() {
    migrate();
    const records = [];
    for (let i = 0; i < storage.length; i++) {
      const key = storage.key(i);
      if (key?.startsWith(PREFIX)) {
        const order = parse(storage.getItem(key));
        if (!order?.localId || !order.items)
          throw new Error("Commande locale illisible.");
        records.push(order);
      }
    }
    return records.sort((a, b) => a.createdAt.localeCompare(b.createdAt));
  }
  function save(order) {
    storage.setItem(PREFIX + order.localId, JSON.stringify(order));
    if (typeof window !== "undefined")
      window.dispatchEvent(new Event("chezlea:orders-updated"));
  }
  return {
    entries: all,
    pending(ownerId) {
      return all().filter(
        (o) => o.ownerId === ownerId && o.status === "queued",
      );
    },
    enqueue(order) {
      migrate();
      const existing = parse(storage.getItem(PREFIX + order.localId));
      if (existing) return;
      if (!Number.isInteger(order.ownerId) || !order.items.length)
        throw new Error("Commande locale invalide.");
      save(order); // Caller must not clear the cart before this succeeds.
    },
    update(id, ownerId, patch) {
      migrate();
      const order = parse(storage.getItem(PREFIX + id));
      if (order?.ownerId !== ownerId || order.status !== "queued") return;
      save({ ...order, ...patch, localId: id, ownerId });
    },
    acknowledge(id, ownerId, result) {
      this.update(id, ownerId, {
        status: "acknowledged",
        serverOrderId: result.orderId,
        printHref: result.printHref ?? null,
        acknowledgedAt: new Date().toISOString(),
        lastError: null,
      });
    },
    claim(id, ownerId) {
      migrate();
      const order = parse(storage.getItem(PREFIX + id));
      if (order && order.ownerId === undefined) save({ ...order, ownerId });
    },
    remove(id, ownerId) {
      migrate();
      const order = parse(storage.getItem(PREFIX + id));
      if (order?.ownerId === ownerId) {
        storage.removeItem(PREFIX + id);
        if (typeof window !== "undefined")
          window.dispatchEvent(new Event("chezlea:orders-updated"));
      }
    },
    profile() {
      return parse(storage.getItem(PROFILE));
    },
    clearProfile() {
      storage.removeItem(PROFILE);
    },
    prepare(snapshot) {
      if (
        !Number.isInteger(snapshot.user?.id) ||
        !snapshot.catalog?.articles?.length
      )
        throw new Error(
          "Catalogue incomplet. Préparez la tablette avec le serveur disponible.",
        );
      storage.setItem(SNAPSHOT + snapshot.user.id, JSON.stringify(snapshot));
      storage.setItem(PROFILE, JSON.stringify(snapshot.user));
    },
    snapshot(ownerId) {
      return parse(storage.getItem(SNAPSHOT + ownerId));
    },
    draft(ownerId) {
      return parse(storage.getItem(DRAFT + ownerId));
    },
    saveDraft(ownerId, draft) {
      storage.setItem(DRAFT + ownerId, JSON.stringify(draft));
    },
    clearDraft(ownerId) {
      storage.removeItem(DRAFT + ownerId);
    },
  };
}

export function orderPayload(order) {
  return {
    owner_id: order.ownerId,
    order_id: order.orderId,
    cle_idempotence: order.localId,
    type: order.type,
    table_id: order.tableId,
    commentaire: order.commentaire,
    items: order.items.map((item) => ({
      article_id: item.article_id,
      quantity: item.quantity,
      commentaire: item.commentaire ?? null,
      name: item.name,
      price: item.price,
    })),
  };
}

export async function syncPending(store, ownerId, send, retryRejected = false) {
  for (const order of store.pending(ownerId)) {
    if (order.errorKind === "rejected" && !retryRejected) continue;
    store.update(order.localId, ownerId, {
      attempts: (order.attempts ?? 0) + 1,
      lastAttemptAt: new Date().toISOString(),
    });
    let result;
    try {
      result = await send(orderPayload(order));
    } catch {
      store.update(order.localId, ownerId, {
        errorKind: "network",
        lastError:
          "Envoi interrompu. Commande conservée ; une reprise utilisera la même référence.",
      });
      return { offline: true };
    }
    if (result.ok && !result.queued) {
      // A failed local acknowledgement must stop the loop, not resend immediately.
      store.acknowledge(order.localId, ownerId, result);
    } else if (result.ok) {
      store.update(order.localId, ownerId, {
        errorKind: "network",
        lastError: result.message,
      });
      return { offline: true };
    } else if (result.reason === "table_unavailable") {
      store.remove(order.localId, ownerId);
    } else {
      store.update(order.localId, ownerId, {
        errorKind: "rejected",
        lastError: result.message,
      });
      if (result.reason === "auth" || result.reason === "forbidden")
        return { offline: false, denied: true };
    }
  }
  return { offline: false };
}
