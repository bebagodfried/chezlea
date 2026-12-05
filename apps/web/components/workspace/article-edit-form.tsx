"use client";
import { Card, CardContent, CardHeader } from "@/components/ui/card";
import type { Article, Family } from "@/lib/ordering";
import { CatalogCreateForm } from "./catalog-create-form";
export function ArticleEditForm({
  article,
  families,
}: {
  article: Article;
  families: Family[];
}) {
  return (
    <Card className="w-full max-w-lg gap-5">
      <CardHeader>
        <h2 className="text-lg font-semibold tracking-tight">
          Modifier l’article
        </h2>
      </CardHeader>
      <CardContent>
        <CatalogCreateForm
          kind="article"
          families={families}
          initialArticle={article}
        />
      </CardContent>
    </Card>
  );
}
