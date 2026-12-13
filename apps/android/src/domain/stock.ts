export type StockAlertLevel = 'low' | 'out' | null;

/**
 * Mirrors the API/web rule: no alert when stock is null or above the
 * threshold; "low" only while stock is strictly positive; "out" at zero or
 * below. The API remains the authority on actual available stock.
 */
export function stockAlertLevel(
  stock: number | null,
  threshold: number | null | undefined,
): StockAlertLevel {
  if (stock === null || threshold === null || threshold === undefined) {
    return null;
  }
  if (stock > threshold) return null;
  return stock <= 0 ? 'out' : 'low';
}

export function stockAlertText(level: StockAlertLevel): string | null {
  if (level === 'out') return 'Rupture de stock';
  if (level === 'low') return 'Seuil d’alerte atteint';
  return null;
}

export function canAddArticle(stock: number | null): boolean {
  return stock === null || stock > 0;
}
