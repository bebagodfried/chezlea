import Image from "next/image";
import Link from "next/link";

import { cn } from "@/lib/utils";

type BrandProps = {
  className?: string;
  href?: string;
};

function Brand({ className, href = "/" }: BrandProps) {
  return (
    <Link
      href={href}
      className={cn(
        "inline-flex items-center gap-2.5 text-foreground",
        className,
      )}
    >
      <Image
        src="/images/brand-logo.png"
        alt="Logo Chez Léa"
        width={554}
        height={554}
        className="size-9 rounded-lg object-cover shadow-sm ring-1 ring-black/5"
      />
      <span className="flex flex-col leading-none">
        <span className="text-base font-semibold tracking-tight">Chez Léa</span>
        <span className="text-[0.65rem] font-medium tracking-[0.18em] text-muted-foreground uppercase">
          GOLDEN AFRICA
        </span>
      </span>
    </Link>
  );
}

export { Brand };
