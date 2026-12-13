import { ArrowLeft, Pencil, Trash2 } from "lucide-react";
import Image from "next/image";
import Link from "next/link";
import { notFound } from "next/navigation";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import {
  Card,
  CardContent,
  CardFooter,
  CardHeader,
} from "@/components/ui/card";
import { StockAlertIndicator } from "@/components/workspace/stock-alert-indicator";
import { apiFetch } from "@/lib/api";
import { articlePhoto } from "@/lib/article-images";
import type { Article, Family } from "@/lib/ordering";
import { getAccessToken } from "@/lib/session";
import { stockAlertLevel } from "@/lib/stock-alerts";
import { ArticleEditForm } from "./article-edit-form";
import { PageHeading } from "./page-heading";

export type ArticleScreenProps = { params: Promise<{ id: string }> };

export async function ArticleScreen({
  params,
  edit = false,
}: ArticleScreenProps & { edit?: boolean }) {
  const { id } = await params;
  if (!/^[1-9]\d*$/.test(id)) notFound();
  const token = await getAccessToken();
  const [result, familyResult] = await Promise.all([
    apiFetch<Article[]>("/articles", { token }),
    apiFetch<Family[]>("/families", { token }),
  ]);
  if (!result.ok || !Array.isArray(result.data))
    return (
      <>
        <Button
          variant="outline"
          render={<Link href="/articles" />}
          nativeButton={false}
        >
          <ArrowLeft />
          Retour aux articles
        </Button>
        <Alert
          className="mt-4"
          variant="error"
          message="Impossible de charger l’article. Vérifiez la connexion à l’API."
        />
      </>
    );
  const article = result.data.find((item) => String(item.id) === id);
  if (!article) notFound();
  const photo = articlePhoto(article);
  const families = Array.isArray(familyResult.data) ? familyResult.data : [];
  const family =
    families.find((item) => item.id === article.familly_id)?.name ??
    article.family ??
    "";
  const rows = [
    ["Prix", `${article.price} Fr CFA`],
    ["Famille", family],
    ["Statut", article.active ? "Actif" : "Désactivé"],
    ["Unité", article.unit],
    ["Image", article.image],
    ["Description", article.description],
    ["Tag", article.tag],
    ["Seuil d’alerte", `${article.stock_threshold} ${article.unit}`],
    ...(article.stock !== null
      ? [["Stock", `${article.stock} ${article.unit}`]]
      : []),
  ];
  return (
    <div className="grid gap-8 text-sm">
      <PageHeading
        backHref={edit ? `/articles/${id}/details` : "/articles"}
        backLabel={
          edit ? "Retour aux détails de l’article" : "Retour aux articles"
        }
      >
        {article.name}
      </PageHeading>
      {edit ? (
        <ArticleEditForm article={article} families={families} />
      ) : (
        <Card className="mx-auto w-full max-w-md gap-0 overflow-hidden">
          <CardHeader className="pb-5">
            <h2
              id="article-detail-title"
              className="text-xl font-semibold tracking-tight"
            >
              Détails de l’article
            </h2>
            <StockAlertIndicator
              level={stockAlertLevel(article.stock, article.stock_threshold)}
            />
          </CardHeader>
          <CardContent>
            <dl className="divide-y divide-border/60">
              {rows.map(([label, value]) => (
                <div
                  key={label}
                  className="grid grid-cols-[7rem_minmax(0,1fr)] gap-4 py-3 first:pt-0"
                >
                  <dt className="font-medium text-muted-foreground">{label}</dt>
                  <dd className="min-w-0 break-words text-foreground">
                    {label === "Image" && photo ? (
                      <Image
                        src={photo}
                        unoptimized
                        alt={`Photo de ${article.name}`}
                        width={320}
                        height={240}
                        className="max-h-48 w-full rounded-lg object-contain"
                      />
                    ) : (
                      value || (
                        <span
                          className="text-muted-foreground"
                          title="Non renseigné"
                        >
                          —
                        </span>
                      )
                    )}
                  </dd>
                </div>
              ))}
            </dl>
          </CardContent>
          <CardFooter className="mt-5 flex-wrap justify-end gap-3 border-t border-border pt-5">
            <Button
              className="bg-primary text-primary-foreground hover:bg-primary/80"
              render={<Link href={`/articles/${id}`} />}
              nativeButton={false}
            >
              <Pencil data-icon="inline-start" />
              Modifier
            </Button>
            <Button
              variant="destructive"
              disabled
              title="Désactivez cet article depuis Modifier pour conserver son historique."
            >
              <Trash2 data-icon="inline-start" />
              Supprimer
            </Button>
          </CardFooter>
        </Card>
      )}
    </div>
  );
}
