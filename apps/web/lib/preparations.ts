import type { PreparationStatus } from "@/lib/ordering";

export const preparationLabels: Record<PreparationStatus, string> = {
  pending: "À préparer",
  preparing: "En préparation",
  ready: "Prête",
  served: "Servie / remise",
};
export const preparationColors: Record<PreparationStatus, string> = {
  pending: "bg-amber-50 text-amber-800",
  preparing: "bg-sky-50 text-sky-700",
  ready: "bg-emerald-50 text-emerald-700",
  served: "bg-zinc-100 text-zinc-600",
};
