import { Suspense } from "react";
import { BrandLoader } from "@/components/brand-loader";
import { UnifiedOrderShell } from "@/components/workspace/unified-order-shell";
export default function OrderShellPage() {
  return (
    <Suspense fallback={<BrandLoader className="min-h-svh" />}>
      <UnifiedOrderShell />
    </Suspense>
  );
}
