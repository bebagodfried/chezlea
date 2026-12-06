import Image from "next/image";
import type { ReactNode } from "react";
import { Card, CardContent } from "@/components/ui/card";

export default function AuthLayout({ children }: { children: ReactNode }) {
  return (
    <div className="grid min-h-svh bg-zinc-50 lg:grid-cols-2">
      <div className="hidden items-center justify-center p-10 lg:flex">
        <Image
          src="/images/brand-logo.png"
          alt="Logo Chez Léa"
          width={554}
          height={554}
          className="h-auto w-full max-w-[26rem]"
        />
      </div>

      <div className="flex flex-col items-center justify-center gap-6 p-5 sm:p-8 lg:p-12">
        <Image
          src="/images/brand-logo.png"
          alt="Logo Chez Léa"
          width={192}
          height={192}
          sizes="(max-width: 639px) 160px, 192px"
          className="size-40 object-contain sm:size-48 lg:hidden"
        />
        <Card className="w-full max-w-[31rem]">
          <CardContent className="grid gap-6">{children}</CardContent>
        </Card>
      </div>
    </div>
  );
}
