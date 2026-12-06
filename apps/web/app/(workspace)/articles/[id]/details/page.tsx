import { Suspense } from "react";
import { BrandLoader } from "@/components/brand-loader";
import {
  ArticleScreen,
  type ArticleScreenProps,
} from "@/components/workspace/article-screen";
export const metadata = { title: "Détails de l’article" };
export default function ArticleDetailsPage({ params }: ArticleScreenProps) {
  return (
    <Suspense fallback={<BrandLoader />}>
      <ArticleScreen params={params} />
    </Suspense>
  );
}
