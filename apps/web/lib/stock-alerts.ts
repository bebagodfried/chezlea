export type StockAlertLevel = "low" | "out";

export function stockAlertLevel(
  stock: number | null,
  threshold: number,
): StockAlertLevel | null {
  if (stock === null || stock > threshold) return null;
  return stock <= 0 ? "out" : "low";
}
