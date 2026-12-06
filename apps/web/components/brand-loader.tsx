import Image from "next/image";
import { cn } from "@/lib/utils";

export function BrandLoader({
  label = "Chargement en cours",
  className,
}: {
  label?: string;
  className?: string;
}) {
  return (
    <output
      aria-live="polite"
      aria-label={label}
      className={cn(
        "fixed inset-0 z-[100] flex h-dvh w-screen items-center justify-center bg-black print:hidden",
        className,
      )}
    >
      <Image
        src="/images/brand-logo-2x.png"
        alt=""
        width={160}
        height={160}
        loading="eager"
        className="size-32 object-contain motion-safe:animate-pulse motion-reduce:animate-none sm:size-40"
      />
    </output>
  );
}
