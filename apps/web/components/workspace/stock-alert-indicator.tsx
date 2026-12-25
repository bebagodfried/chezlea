import type { StockAlertLevel } from "@/lib/stock-alerts";

export function StockAlertIndicator({
  level,
}: {
  level: StockAlertLevel | null;
}) {
  if (!level) return null;
  return (
    <span className="inline-flex items-center gap-2 text-xs font-semibold text-red-700 dark:text-red-400">
      <span
        className="stock-alert-dot size-2.5 shrink-0 rounded-full bg-red-600 dark:bg-red-400"
        aria-hidden="true"
      />
      {level === "out" ? "Rupture de stock" : "Seuil d’alerte atteint"}
    </span>
  );
}
