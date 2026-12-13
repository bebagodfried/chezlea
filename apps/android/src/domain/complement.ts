import type { Order, Preparation } from '../types';

/**
 * Merge a confirmed complement into a cached order.
 *
 * The API adds the new lines and increases both the order total and its
 * outstanding balance by the same amount (payments and discounts are left
 * untouched). A retried acknowledgement returns the same batch, so the merge
 * must be idempotent: when the batch is already cached we only refresh it.
 */
export function mergeConfirmedComplement(
  order: Order,
  batch: Preparation,
): Order {
  if (order.id !== batch.order_id) return order;

  const alreadyApplied = (order.preparations ?? []).some(
    (entry) => entry.id === batch.id,
  );
  const preparations = [
    ...(order.preparations ?? []).filter((entry) => entry.id !== batch.id),
    batch,
  ];

  if (alreadyApplied) {
    return { ...order, preparations };
  }

  const knownItemIds = new Set((order.items ?? []).map((item) => item.id));
  const addedItems = (batch.items ?? []).filter(
    (item) => !knownItemIds.has(item.id),
  );
  const added = addedItems.reduce(
    (sum, item) => sum + Number(item.price) * item.quantity,
    0,
  );

  return {
    ...order,
    preparations,
    items: order.items ? [...order.items, ...addedItems] : order.items,
    total: Number(order.total) + added,
    solde: (Number(order.solde) + added).toFixed(2),
  };
}
