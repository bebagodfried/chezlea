import type { ReactNode } from "react";
export function PageHeading({
  children,
  actions,
}: {
  children: ReactNode;
  actions?: ReactNode;
}) {
  return (
    <div className="flex flex-wrap items-center justify-between gap-4 border-b border-border/70 pb-4">
      <h1 className="min-w-0 text-2xl font-semibold tracking-tight break-words sm:text-3xl">
        {children}
      </h1>
      {actions}
    </div>
  );
}
