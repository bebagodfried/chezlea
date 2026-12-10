/**
 * Reproducible in-process benchmark. It measures the pure work the app does
 * for the catalog list, cart totals and ticket rendering on the current
 * machine. It is not a device startup measurement; see scripts/perf-harness.sh
 * for the on-device procedure.
 */
import type { Article } from '../src/types';
import { filterArticles } from '../src/domain/catalog';
import { cartTotals } from '../src/domain/cart';
import { renderLayoutToEscPos, testLayout } from '../src/print/escpos';
import { groupOrdersByTable, type OrderLike } from '../src/utils';

type Order = OrderLike & { id: number };

const articles: Article[] = Array.from({ length: 800 }, (_, index) => ({
  id: index + 1,
  name: `Article ${index + 1}`,
  price: 500 + index,
  familly_id: (index % 6) + 1,
  family: `Famille ${(index % 6) + 1}`,
  description: 'Description courte du plat préparé en cuisine',
  image: null,
  tag: index % 4 === 0 ? 'Épicé' : null,
  stock: index % 9 === 0 ? 0 : 30,
  active: true,
  unit: null,
  stock_threshold: 5,
}));

const orders: Order[] = Array.from({ length: 200 }, (_, index) => ({
  id: index + 1,
  table_id: index % 20 === 0 ? null : (index % 20) + 1,
  table: index % 20 === 0 ? null : `Table ${(index % 20) + 1}`,
  total: '1500',
  solde: '800',
  status: 'pending',
}));

const cart = Array.from({ length: 1000 }, (_, index) => ({
  price: 500 + index,
  quantity: (index % 4) + 1,
}));

function now(): number {
  const clock = (
    globalThis as { performance?: { now?: () => number } }
  ).performance;
  return clock?.now ? clock.now() : Date.now();
}

function measure(label: string, iterations: number, work: () => void): number {
  for (let index = 0; index < 5; index += 1) work();
  const start = now();
  for (let index = 0; index < iterations; index += 1) work();
  const elapsed = now() - start;
  // eslint-disable-next-line no-console
  console.info(
    `[perf-bench] ${label}: ${(elapsed / iterations).toFixed(3)} ms/op (${iterations} ops)`,
  );
  return elapsed / iterations;
}

describe('reproducible JS benchmark', () => {
  it('keeps the catalog, cart, grouping and ticket paths fast', () => {
    const filter = measure('catalog filter + stock display', 100, () =>
      filterArticles(articles, 'epice', null),
    );
    const total = measure('cart totals', 2000, () => cartTotals(cart));
    const grouping = measure('group 200 orders by table', 200, () =>
      groupOrdersByTable(orders),
    );
    const ticket = measure('render 80 mm test ticket', 200, () => {
      renderLayoutToEscPos(testLayout('cuisine'), 576, true);
    });

    // Very loose ceilings: they only catch accidental quadratic work, not
    // machine noise. Report the measured values in the PR/device sheet.
    expect(filter).toBeLessThan(50);
    expect(total).toBeLessThan(5);
    expect(grouping).toBeLessThan(20);
    expect(ticket).toBeLessThan(20);
  });
});
