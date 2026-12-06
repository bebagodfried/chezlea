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
        "flex min-h-[40svh] w-full items-center justify-center",
        className,
      )}
    >
      <Image
        src="/images/brand-logo-2x.png"
        alt=""
        width={64}
        height={64}
        loading="eager"
        className="size-16 object-contain motion-safe:animate-pulse motion-reduce:animate-none"
      />
    </output>
  );
}
