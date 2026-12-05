import { ArrowLeft } from "lucide-react";
import Link from "next/link";
import type { ReactNode } from "react";
import { Button } from "@/components/ui/button";
import { cn } from "@/lib/utils";

export function PageHeading({
  children,
  actions,
  filters,
  backHref,
  backLabel = "Retour",
}: {
  children: ReactNode;
  actions?: ReactNode;
  filters?: ReactNode;
  backHref?: string;
  backLabel?: string;
}) {
  return (
    <div className="flex flex-wrap items-center justify-between gap-4 border-b border-border/70 pb-4">
      <div
        className={cn(
          "flex min-w-0 items-center gap-3 sm:gap-4",
          filters ? "flex-initial" : "flex-1",
        )}
      >
        {backHref ? (
          <Button
            variant="outline"
            size="icon"
            className="shrink-0 rounded-full bg-white shadow-xs"
            render={<Link href={backHref} />}
            nativeButton={false}
            aria-label={backLabel}
            title={backLabel}
          >
            <ArrowLeft className="size-4" />
          </Button>
        ) : null}
        <h1 className="min-w-0 text-2xl font-semibold tracking-tight break-words sm:text-3xl">
          {children}
        </h1>
      </div>
      {filters ? (
        <div className="min-w-0 flex-1 basis-80">{filters}</div>
      ) : null}
      {actions}
    </div>
  );
}
