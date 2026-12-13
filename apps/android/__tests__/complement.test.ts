import type { Order, OrderItem, Preparation } from '../src/types';
import { mergeConfirmedComplement } from '../src/domain/complement';

function item(id: number, price: number, quantity: number): OrderItem {
  return {
    id,
    article_id: id,
    name: `Article ${id}`,
    annule_le: null,
    commentaire: null,
    bon_preparation_id: 2,
    quantity,
    price,
    status: 'pending',
  };
}

function order(overrides: Partial<Order> = {}): Order {
  return {
    id: 7,
    table_id: 3,
    table: 'Table 3',
    server_id: 2,
    server: null,
    type: 'sur_place',
    status: 'pending',
    total: '5000.00',
    remise: '0.00',
    solde: '5000.00',
    montant_annule: '0.00',
    a_rembourser: '0.00',
    commentaire: null,
    date_validation: null,
    created_at: '2026-01-01T10:00:00.000Z',
    preparations: [],
    items: [item(1, 1000, 2), item(2, 3000, 1)],
    ...overrides,
  };
}

function batch(overrides: Partial<Preparation> = {}): Preparation {
  return {
    id: 12,
    order_id: 7,
    numero: 2,
    status: 'pending',
    commentaire: null,
    emise_le: '2026-01-01T10:05:00.000Z',
    preparee_le: null,
    prete_le: null,
    servie_le: null,
    created_at: '2026-01-01T10:05:00.000Z',
    print_key: 'bon-12',
    items: [item(3, 800, 2), item(4, 1500, 1)],
    ...overrides,
  };
}

describe('mergeConfirmedComplement', () => {
  it('adds the new lines and raises the total and balance by the same amount', () => {
    const merged = mergeConfirmedComplement(order(), batch());
    expect(merged.items?.map((entry) => entry.id)).toEqual([1, 2, 3, 4]);
    expect(merged.total).toBe(8100);
    expect(merged.solde).toBe('8100.00');
    expect(merged.preparations?.map((entry) => entry.id)).toEqual([12]);
  });

  it('is idempotent when the same batch is acknowledged twice', () => {
    const once = mergeConfirmedComplement(order(), batch());
    const twice = mergeConfirmedComplement(once, batch());
    expect(twice.items?.map((entry) => entry.id)).toEqual([1, 2, 3, 4]);
    expect(twice.total).toBe(8100);
    expect(twice.solde).toBe('8100.00');
    expect(twice.preparations).toHaveLength(1);
  });

  it('ignores a batch that belongs to another order', () => {
    const current = order();
    expect(mergeConfirmedComplement(current, batch({ order_id: 99 }))).toBe(
      current,
    );
  });
});
