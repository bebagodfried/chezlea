"use client";

import { FolderTree } from "lucide-react";
import { Button } from "@/components/ui/button";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogTitle,
  DialogTrigger,
} from "@/components/ui/dialog";
import type { Family } from "@/lib/ordering";
import { CatalogDefinitionEditor } from "./catalog-definition-editor";

export function FamilyManager({ families }: { families: Family[] }) {
  return (
    <Dialog>
      <DialogTrigger render={<Button variant="outline" size="sm" />}>
        <FolderTree />
        Familles
      </DialogTrigger>
      <DialogContent className="sm:max-w-xl">
        <DialogTitle>Gestion des familles</DialogTitle>
        <DialogDescription>
          Créez, renommez ou désactivez les familles. Les articles et les
          historiques sont conservés.
        </DialogDescription>
        <div>
          <CatalogDefinitionEditor kind="family" />
        </div>
        <div className="grid max-h-[50svh] gap-2 overflow-y-auto">
          {families.map((f) => (
            <div
              key={f.id}
              className="flex min-w-0 items-center justify-between gap-4 rounded-xl border p-3"
            >
              <div className="min-w-0">
                <h3 className="break-words font-semibold">{f.name}</h3>
                <p className="text-xs text-muted-foreground">
                  {f.active ? "Active" : "Désactivée"} · {f.articles_count ?? 0}{" "}
                  article(s)
                </p>
                {f.description && (
                  <p className="break-words text-sm text-muted-foreground">
                    {f.description}
                  </p>
                )}
              </div>
              <CatalogDefinitionEditor kind="family" value={f} />
            </div>
          ))}
          {!families.length && (
            <p className="text-sm text-muted-foreground">
              Aucune famille. Créez-en une pour ajouter des articles.
            </p>
          )}
        </div>
      </DialogContent>
    </Dialog>
  );
}
