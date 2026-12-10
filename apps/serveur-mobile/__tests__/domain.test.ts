import type { Article } from '../src/types';
import { filterArticles, normalizeSearch } from '../src/domain/catalog';
import { cartTotals } from '../src/domain/cart';

function article(index: number, familyId: number): Article {
  return {
    id: index,
    name: `Article ${index}`,
    price: 500 + index,
    familly_id: familyId,
    family: familyId === 1 ? 'Plats' : 'Boissons',
    description: index % 3 === 0 ? 'Poulet braisé, alloco' : null,
    image: null,
    tag: index % 5 === 0 ? 'Épicé' : null,
    stock: index % 7 === 0 ? 0 : 20,
    active: true,
    unit: null,
    stock_threshold: 5,
  };
}

describe('catalog search and cart totals', () => {
  const articles = Array.from({ length: 500 }, (_, index) =>
    article(index + 1, index % 2 === 0 ? 1 : 2),
  );

  it('finds articles without accents and within a family', () => {
    expect(normalizeSearch('Épicé')).toBe('epice');
    const filtered = filterArticles(articles, 'epice', 1);
    expect(filtered.length).toBeGreaterThan(0);
    expect(filtered.every((entry) => entry.familly_id === 1)).toBe(true);
  });

  it('returns everything when filters are empty', () => {
    expect(filterArticles(articles, '', null)).toHaveLength(articles.length);
  });

  it('sums quantities and prices with integer FCFA', () => {
    const totals = cartTotals([
      { price: 1500, quantity: 2 },
      { price: 250, quantity: 3 },
    ]);
    expect(totals).toEqual({ itemCount: 5, total: 3750 });
  });
});
