import {
  formatMoney,
  groupOrdersByTable,
  isTableAvailableForOrder,
  priceToFcfa,
  normalizeBaseUrl,
} from '../src/utils';

describe('formatMoney', () => {
  it('formats whole FCFA without decimals', () => {
    expect(formatMoney(1000).replace(/\s/g, ' ')).toBe('1 000 FCFA');
    expect(formatMoney(0)).toBe('0 FCFA');
  });

  it('rounds and keeps a negative sign', () => {
    expect(formatMoney(-1500).replace(/\s/g, ' ')).toBe('−1 500 FCFA');
    expect(formatMoney(12.6)).toBe('13 FCFA');
  });
});

describe('priceToFcfa', () => {
  it('keeps integer API prices unchanged', () => {
    expect(priceToFcfa(1500)).toBe(1500);
    expect(priceToFcfa('2500')).toBe(2500);
  });
});

describe('normalizeBaseUrl', () => {
  it('keeps only the HTTPS origin', () => {
    expect(normalizeBaseUrl('https://api.chezlea.fr/')).toBe(
      'https://api.chezlea.fr',
    );
    expect(normalizeBaseUrl('https://api.chezlea.fr:8443')).toBe(
      'https://api.chezlea.fr:8443',
    );
  });

  it('rejects plain HTTP outside the local dev exception', () => {
    expect(() => normalizeBaseUrl('http://api.chezlea.fr')).toThrow(
      /HTTPS/,
    );
  });

  it('rejects credentials, paths and query strings', () => {
    expect(() => normalizeBaseUrl('https://user:pass@example.fr')).toThrow();
    expect(() => normalizeBaseUrl('https://example.fr/api')).toThrow();
    expect(() => normalizeBaseUrl('https://example.fr?x=1')).toThrow();
  });
});

describe('isTableAvailableForOrder', () => {
  it('accepts active tables without an open order', () => {
    expect(isTableAvailableForOrder({ active: true, available: true })).toBe(
      true,
    );
    expect(isTableAvailableForOrder({ active: true })).toBe(true);
  });

  it('rejects inactive or occupied tables', () => {
    expect(isTableAvailableForOrder({ active: false, available: true })).toBe(
      false,
    );
    expect(isTableAvailableForOrder({ active: true, available: false })).toBe(
      false,
    );
  });
});

describe('groupOrdersByTable', () => {
  it('groups by table, keeps takeaway last and sums the balance', () => {
    const groups = groupOrdersByTable([
      {
        id: 1,
        table_id: 2,
        table: 'Table 2',
        total: '1000',
        solde: '800',
        status: 'pending',
      },
      {
        id: 2,
        table_id: null,
        table: null,
        total: '500',
        solde: '500',
        status: 'pending',
      },
      {
        id: 3,
        table_id: 2,
        table: 'Table 2',
        total: '2000',
        solde: '2000',
        status: 'pending',
      },
    ]);
    expect(groups.map((group) => group.key)).toEqual(['table-2', 'emporter']);
    expect(groups[0].total).toBe(2800);
    expect(groups[1].label).toBe('À emporter');
  });

  it('ignores cancelled orders', () => {
    const groups = groupOrdersByTable([
      {
        id: 1,
        table_id: 1,
        table: 'Table 1',
        total: '1000',
        status: 'cancelled',
      },
    ]);
    expect(groups).toHaveLength(0);
  });
});
