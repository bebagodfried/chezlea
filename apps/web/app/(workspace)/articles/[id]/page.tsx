import { Suspense } from "react";
import {
  ArticleScreen,
  type ArticleScreenProps,
} from "@/components/workspace/article-screen";
export const metadata = { title: "Modifier l’article" };
export default function EditArticlePage({ params }: ArticleScreenProps) {
  return (
    <Suspense fallback={<p>Chargement de l’article…</p>}>
      <ArticleScreen params={params} edit />
    </Suspense>
  );
}
