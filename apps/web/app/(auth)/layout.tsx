import Image from "next/image";
import type { ReactNode } from "react";

import { Brand } from "@/components/brand";

export default function AuthLayout({ children }: { children: ReactNode }) {
  return (
    <div className="grid min-h-svh bg-[#f5f5f5] lg:grid-cols-2">
      <div className="hidden items-center justify-center p-10 lg:flex">
        <Image
          src="/images/brand-logo.png"
          alt="Logo Chez Léa"
          width={554}
          height={554}
          className="h-auto w-full max-w-[26rem]"
        />
      </div>

      <div className="flex items-center justify-center p-5 sm:p-8 lg:p-12">
        <div className="w-full max-w-[31rem] rounded-xl bg-white px-5 pt-8 pb-6 shadow-md sm:px-8 sm:pt-10 sm:pb-8">
          <Brand className="mb-6 lg:hidden" />
          {children}
        </div>
      </div>
    </div>
  );
}
