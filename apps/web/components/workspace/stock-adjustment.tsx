"use client";
import { useState } from "react";
import { Button } from "@/components/ui/button";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogTitle,
  DialogTrigger,
} from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { NativeSelect } from "@/components/ui/native-select";
import type { StockArticle } from "@/lib/operations";
import { OperationForm } from "./operation-form";
export function StockAdjustment({ article }: { article: StockArticle }) {
  const [open, setOpen] = useState(false);
  const [nature, setNature] = useState(
    article.stock === null ? "initial" : "entree",
  );
  return (
    <Dialog
      open={open}
      onOpenChange={(next) => {
        if (next) setNature(article.stock === null ? "initial" : "entree");
        setOpen(next);
      }}
    >
      <DialogTrigger render={<Button variant="outline" size="sm" />}>
        {article.stock === null ? "Initialiser" : "Ajuster"}
      </DialogTrigger>
      <DialogContent>
        <DialogTitle>{article.name}</DialogTitle>
        <DialogDescription>
          Stock actuel :{" "}
          {article.stock === null
            ? "non suivi"
            : `${article.stock} ${article.unit}`}
          . Chaque mouvement est conservé dans le journal.
        </DialogDescription>
        <OperationForm
          key={String(article.stock)}
          kind="stock"
          label="Enregistrer le mouvement"
          onSuccess={() => setOpen(false)}
        >
          <input type="hidden" name="id" value={article.id} />
          <input
            type="hidden"
            name="stock_attendu"
            value={article.stock ?? ""}
          />
          <label
            htmlFor={`stock-${article.id}-nature`}
            className="grid gap-2 text-sm font-medium"
          >
            Mouvement
            <NativeSelect
              id={`stock-${article.id}-nature`}
              name="nature"
              value={nature}
              onChange={(e) => setNature(e.target.value)}
            >
              {article.stock === null ? (
                <option value="initial">Stock initial</option>
              ) : (
                <>
                  <option value="entree">Entrée / réception</option>
                  <option value="sortie">Sortie / perte</option>
                  <option value="inventaire">Comptage d’inventaire</option>
                </>
              )}
            </NativeSelect>
          </label>
          <label
            htmlFor={`stock-${article.id}-quantite`}
            className="grid gap-2 text-sm font-medium"
          >
            {nature === "inventaire" || nature === "initial"
              ? "Quantité comptée"
              : "Quantité du mouvement"}
            <span className="text-xs font-normal text-muted-foreground">
              Unité : {article.unit}
            </span>
            <Input
              id={`stock-${article.id}-quantite`}
              name="quantite"
              type="number"
              step="1"
              min={nature === "entree" || nature === "sortie" ? 1 : 0}
              max="1000000000"
              required
            />
          </label>
          <label
            htmlFor={`stock-${article.id}-motif`}
            className="grid gap-2 text-sm font-medium"
          >
            Motif
            <Input
              id={`stock-${article.id}-motif`}
              name="motif"
              minLength={3}
              maxLength={1000}
              required
              placeholder="Livraison, casse, comptage…"
            />
          </label>
        </OperationForm>
      </DialogContent>
    </Dialog>
  );
}
