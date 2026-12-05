import { ArrowLeft, Pencil, Trash2 } from "lucide-react";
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
import { apiFetch } from "@/lib/api";
import type { Article, Family } from "@/lib/ordering";
import { getAccessToken } from "@/lib/session";
import { ArticleEditForm } from "./article-edit-form";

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
  const families = Array.isArray(familyResult.data) ? familyResult.data : [];
  const family =
    families.find((item) => item.id === article.familly_id)?.name ??
    article.family ??
    "";
  const rows = [
    ["Prix", `${article.price} Fr CFA`],
    ["Famille", family],
    ["Image", article.image],
    ["Description", article.description],
    ["Tag", article.tag],
    ...(article.stock !== null ? [["Stock", String(article.stock)]] : []),
  ];
  return (
    <div className="grid gap-8 text-sm">
      <div className="flex items-center gap-4 border-b border-border pb-4">
        <Button
          variant="outline"
          size="icon"
          className="rounded-full bg-white shadow-xs"
          render={
            <Link href={edit ? `/articles/${id}/details` : "/articles"} />
          }
          nativeButton={false}
          aria-label={
            edit ? "Retour aux détails de l’article" : "Retour aux articles"
          }
        >
          <ArrowLeft className="size-4" />
        </Button>
        <h1 className="min-w-0 text-2xl font-semibold tracking-tight break-words sm:text-3xl">
          {article.name}
        </h1>
      </div>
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
                    {value || (
                      <span
                        className="text-muted-foreground"
                        title="Non renseigné"
                      >
                        —
                      </span>
                    )}
                  </dd>
                </div>
              ))}
            </dl>
          </CardContent>
          <CardFooter className="mt-5 flex-wrap justify-end gap-3 border-t border-border pt-5">
            <Button
              className="bg-sky-500 text-white hover:bg-sky-600"
              render={<Link href={`/articles/${id}`} />}
              nativeButton={false}
            >
              <Pencil data-icon="inline-start" />
              Modifier
            </Button>
            <Button
              variant="destructive"
              disabled
              title="La suppression des articles n’est pas encore disponible dans l’API."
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
