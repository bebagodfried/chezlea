import {
  canAddArticle,
  stockAlertLevel,
  stockAlertText,
} from '../src/domain/stock';

describe('stockAlertLevel', () => {
  it('does not alert when stock is unknown', () => {
    expect(stockAlertLevel(null, 5)).toBeNull();
    expect(stockAlertLevel(null, null)).toBeNull();
  });

  it('does not alert above the threshold', () => {
    expect(stockAlertLevel(6, 5)).toBeNull();
  });

  it('alerts when stock is positive and at or below the threshold', () => {
    expect(stockAlertLevel(5, 5)).toBe('low');
    expect(stockAlertLevel(1, 5)).toBe('low');
  });

  it('alerts out of stock at zero or below', () => {
    expect(stockAlertLevel(0, 5)).toBe('out');
    expect(stockAlertLevel(-2, 5)).toBe('out');
  });

  it('does not alert when the threshold is missing', () => {
    expect(stockAlertLevel(0, undefined)).toBeNull();
    expect(stockAlertLevel(0, null)).toBeNull();
  });
});

describe('stockAlertText', () => {
  it('uses the exact French wording', () => {
    expect(stockAlertText('low')).toBe('Seuil d’alerte atteint');
    expect(stockAlertText('out')).toBe('Rupture de stock');
    expect(stockAlertText(null)).toBeNull();
  });
});

describe('canAddArticle', () => {
  it('allows untracked stock and positive stock only', () => {
    expect(canAddArticle(null)).toBe(true);
    expect(canAddArticle(1)).toBe(true);
    expect(canAddArticle(0)).toBe(false);
  });
});
