import type { Metadata } from "next";
import { Suspense } from "react";
import { OfflineSessionGuard } from "@/components/workspace/offline-orders-setup";
import "./globals.css";

export const metadata: Metadata = {
  title: {
    default: "Chez Léa ERP",
    template: "%s · Chez Léa",
  },
  description: "Chez Léa ERP — opérations de restaurant, équipe et paramètres.",
};

export default function RootLayout({ children }: LayoutProps<"/">) {
  return (
    <html lang="fr">
      <body className="min-h-svh antialiased">
        <Suspense fallback={null}>
          <OfflineSessionGuard />
        </Suspense>
        {children}
      </body>
    </html>
  );
}
