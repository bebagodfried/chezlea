"use client";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { useState } from "react";
import { Button } from "@/components/ui/button";
import { Checkbox } from "@/components/ui/checkbox";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { NativeSelect } from "@/components/ui/native-select";
import { articlePhoto } from "@/lib/article-images";
import type { Article, Family } from "@/lib/ordering";
import { ArticlePhotoField } from "./article-photo-field";
import { OperationForm } from "./operation-form";
export function CatalogCreateForm({
  kind,
  families = [],
  initialArticle,
}: {
  kind: "article" | "table";
  families?: Family[];
  initialArticle?: Article;
}) {
  const router = useRouter();
  const [destockable, setDestockable] = useState(false);
  const [active, setActive] = useState(initialArticle?.active ?? true);
  const article = kind === "article";
  const tracked =
    initialArticle?.stock !== null && initialArticle?.stock !== undefined;
  return (
    <OperationForm
      kind={initialArticle ? "article-update" : kind}
      label={
        initialArticle
          ? "Enregistrer les modifications"
          : article
            ? "Créer l’article"
            : "Créer la table"
      }
      onSuccess={(id) =>
        router.push(article ? `/articles/${id}/details` : "/tables")
      }
    >
      {initialArticle && (
        <input type="hidden" name="id" value={initialArticle.id} />
      )}
      <label htmlFor="creation-name" className="grid gap-2">
        {article ? "Désignation" : "Nom de la table"}
        <Input
          id="creation-name"
          name={article ? "name" : "label"}
          defaultValue={initialArticle?.name}
          required
          maxLength={255}
        />
      </label>
      {article && (
        <>
          <input type="hidden" name="active" value={active ? "1" : "0"} />
          <div className="grid gap-2">
            <div className="flex items-center gap-3">
              <Checkbox
                id="creation-active"
                checked={active}
                onCheckedChange={setActive}
              />
              <Label htmlFor="creation-active">
                Article actif — disponible à la commande
              </Label>
            </div>
            <p className="text-xs text-muted-foreground">
              Un article désactivé reste consultable dans le catalogue et
              l’historique.
            </p>
          </div>
          <label htmlFor="creation-price" className="grid gap-2">
            Prix unitaire (FCFA)
            <Input
              id="creation-price"
              name="price"
              defaultValue={initialArticle?.price}
              type="number"
              min="0"
              max="1000000000"
              step="1"
              required
            />
          </label>
          <label htmlFor="creation-unit" className="grid gap-2">
            Unité de vente
            <Input
              id="creation-unit"
              name="unit"
              defaultValue={initialArticle?.unit ?? "pièce"}
              required
              maxLength={32}
              placeholder="Ex. : bouteille, portion, canette"
            />
            <span className="text-xs text-muted-foreground">
              Les quantités sont comptées en unités entières.
            </span>
          </label>
          <label htmlFor="creation-threshold" className="grid gap-2">
            Seuil d’alerte de stock
            <Input
              id="creation-threshold"
              name="stock_threshold"
              type="number"
              min="0"
              max="1000000000"
              step="1"
              required
              defaultValue={initialArticle?.stock_threshold ?? 5}
            />
            <span className="text-xs text-muted-foreground">
              Alerte lorsque le stock suivi atteint ce seuil. À 0, seule la
              rupture est signalée.
            </span>
          </label>
          <label htmlFor="creation-family" className="grid gap-2">
            Famille
            <NativeSelect
              id="creation-family"
              name="familly_id"
              required
              defaultValue={initialArticle?.familly_id ?? ""}
            >
              <option value="" disabled>
                Sélectionner une famille
              </option>
              {initialArticle &&
                !families.some((f) => f.id === initialArticle.familly_id) && (
                  <option value={initialArticle.familly_id}>
                    {initialArticle.family ?? "Famille actuelle"}
                  </option>
                )}
              {families.map((f) => (
                <option value={f.id} key={f.id}>
                  {f.name}
                  {!f.active && " (désactivée)"}
                </option>
              ))}
            </NativeSelect>
          </label>
          <ArticlePhotoField
            currentPhoto={initialArticle ? articlePhoto(initialArticle) : null}
          />
          <label htmlFor="creation-tag" className="grid gap-2">
            Étiquette
            <Input
              id="creation-tag"
              name="tag"
              defaultValue={initialArticle?.tag ?? ""}
              maxLength={255}
            />
          </label>
          {tracked ? (
            <div className="grid gap-3 border-t pt-4">
              <p className="text-sm font-medium">
                Déstockable · Stock actuel : {initialArticle?.stock} unité(s)
              </p>
              <p className="text-xs text-muted-foreground">
                Les entrées, sorties et corrections de stock sont enregistrées
                dans l’inventaire.
              </p>
              <Button
                variant="outline"
                size="sm"
                render={
                  <Link
                    href={`/inventory?q=${encodeURIComponent(initialArticle?.name ?? "")}`}
                  />
                }
                nativeButton={false}
              >
                Gérer le stock dans l’inventaire
              </Button>
            </div>
          ) : (
            <div className="grid gap-3 border-t pt-4">
              <input
                type="hidden"
                name="destockable"
                value={destockable ? "1" : "0"}
              />
              <div className="flex items-start gap-3">
                <Checkbox
                  id="creation-destockable"
                  checked={destockable}
                  onCheckedChange={setDestockable}
                  aria-controls="creation-stock-fields"
                  aria-expanded={destockable}
                  aria-describedby="creation-stock-help"
                />
                <Label
                  htmlFor="creation-destockable"
                  className="leading-relaxed"
                >
                  Déstockable — suivre le stock
                </Label>
              </div>
              <p
                id="creation-stock-help"
                className="text-xs text-muted-foreground"
              >
                {destockable
                  ? "Le stock initial sera enregistré dans l’inventaire et diminuera à chaque commande."
                  : "Le stock de cet article ne sera pas suivi. Vous pourrez l’initialiser plus tard dans l’inventaire."}
              </p>
              {destockable && (
                <div id="creation-stock-fields" className="grid gap-2">
                  <Label htmlFor="creation-stock">Stock initial (unités)</Label>
                  <Input
                    id="creation-stock"
                    name="stock_initial"
                    type="number"
                    min="0"
                    max="1000000000"
                    step="1"
                    required
                    placeholder="Ex. : 24"
                    aria-describedby="creation-stock-zero"
                  />
                  <p
                    id="creation-stock-zero"
                    className="text-xs text-muted-foreground"
                  >
                    Un stock initial de 0 indique une rupture de stock.
                  </p>
                </div>
              )}
            </div>
          )}
        </>
      )}
      <label htmlFor="creation-description" className="grid gap-2">
        Description
        <Input
          id="creation-description"
          name="description"
          defaultValue={initialArticle?.description ?? ""}
          maxLength={article ? 5000 : 255}
        />
      </label>
    </OperationForm>
  );
}
