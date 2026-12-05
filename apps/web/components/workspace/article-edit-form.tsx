"use client";

import { Save } from "lucide-react";
import { useState } from "react";
import { FormField } from "@/components/form-field";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import {
  Card,
  CardContent,
  CardFooter,
  CardHeader,
} from "@/components/ui/card";
import { Checkbox } from "@/components/ui/checkbox";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { NativeSelect } from "@/components/ui/native-select";
import type { Article, Family } from "@/lib/ordering";

export function ArticleEditForm({
  article,
  families,
}: {
  article: Article;
  families: Family[];
}) {
  const [defineStock, setDefineStock] = useState(false);
  const [notice, setNotice] = useState(false);
  return (
    <Card className="w-full max-w-lg gap-5">
      <CardHeader>
        <h2 className="text-lg font-semibold tracking-tight">
          Modifier l’article
        </h2>
      </CardHeader>
      <form
        className="grid gap-5"
        onSubmit={(event) => {
          event.preventDefault();
          setNotice(true);
        }}
      >
        <CardContent className="grid gap-5">
          <FormField
            label="Désignation"
            id="article-name"
            name="name"
            defaultValue={article.name}
            required
            maxLength={255}
            className="h-10 bg-background"
          />
          <FormField
            label="Prix unitaire (Fr CFA)"
            id="article-price"
            name="price"
            type="number"
            defaultValue={article.price}
            min={0}
            step={25}
            required
            className="h-10 bg-background"
          />
          <FormField
            label="Description"
            id="article-description"
            name="description"
            defaultValue={article.description ?? ""}
            className="h-10 bg-background"
          />
          <div className="grid gap-2">
            <Label htmlFor="article-image">Image</Label>
            <Input
              id="article-image"
              name="image"
              type="file"
              accept="image/*"
              className="h-10 bg-background py-2 text-xs file:mr-3 file:border-0 file:bg-transparent file:text-xs file:font-medium"
            />
          </div>
          <FormField
            label="Étiquette"
            id="article-tag"
            name="tag"
            defaultValue={article.tag ?? ""}
            className="h-10 bg-background"
          />
          <div className="grid gap-2">
            <Label htmlFor="article-family">Famille</Label>
            <NativeSelect
              id="article-family"
              name="familly_id"
              defaultValue={article.familly_id}
              required
            >
              {!families.some((family) => family.id === article.familly_id) ? (
                <option value={article.familly_id}>
                  {article.family ?? "Famille actuelle"}
                </option>
              ) : null}
              {families.map((family) => (
                <option key={family.id} value={family.id}>
                  {family.name}
                </option>
              ))}
            </NativeSelect>
          </div>
          <div className="grid gap-4 border-t border-border pt-5">
            <div className="flex items-center gap-3">
              <Checkbox
                id="define-stock"
                checked={defineStock}
                onCheckedChange={setDefineStock}
                aria-controls="article-stock-fields"
                aria-expanded={defineStock}
              />
              <Label htmlFor="define-stock" className="leading-relaxed">
                Définir le stock initial
              </Label>
            </div>
            {defineStock ? (
              <div id="article-stock-fields">
                <FormField
                  label="Quantité"
                  id="article-stock"
                  name="stock"
                  type="number"
                  min={0}
                  step={1}
                  defaultValue={article.stock ?? 0}
                  required
                  className="h-10 bg-background"
                />
              </div>
            ) : null}
          </div>
          {notice ? (
            <Alert message="L’enregistrement des modifications n’est pas encore disponible dans l’API. Aucune modification n’a été enregistrée." />
          ) : null}
        </CardContent>
        <CardFooter className="justify-end border-t border-border pt-5">
          <Button
            className="h-9 bg-sky-500 px-4 text-white hover:bg-sky-600"
            type="submit"
          >
            <Save data-icon="inline-start" />
            Modifier
          </Button>
        </CardFooter>
      </form>
    </Card>
  );
}
