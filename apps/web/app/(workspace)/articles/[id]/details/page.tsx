import { Suspense } from "react";
import {
  ArticleScreen,
  type ArticleScreenProps,
} from "@/components/workspace/article-screen";
export const metadata = { title: "Détails de l’article" };
export default function ArticleDetailsPage({ params }: ArticleScreenProps) {
  return (
    <Suspense fallback={<p>Chargement de l’article…</p>}>
      <ArticleScreen params={params} />
    </Suspense>
  );
}
