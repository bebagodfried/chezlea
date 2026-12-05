"use client";

import { Pencil, Plus } from "lucide-react";
import { useState } from "react";
import { Button } from "@/components/ui/button";
import { Checkbox } from "@/components/ui/checkbox";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogTitle,
  DialogTrigger,
} from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import type { Family, Table } from "@/lib/ordering";
import { OperationForm } from "./operation-form";

export function CatalogDefinitionEditor({
  kind,
  value,
}: {
  kind: "family" | "table";
  value?: Family | Table;
}) {
  const [open, setOpen] = useState(false);
  const [active, setActive] = useState(value?.active ?? true);
  const family = kind === "family";
  const name = value ? ("name" in value ? value.name : value.label) : "";
  const title = value
    ? `Modifier ${name}`
    : family
      ? "Nouvelle famille"
      : "Nouvelle table";
  return (
    <Dialog
      open={open}
      onOpenChange={(next) => {
        if (next) setActive(value?.active ?? true);
        setOpen(next);
      }}
    >
      <DialogTrigger
        render={<Button variant="outline" size={value ? "icon-sm" : "sm"} />}
        aria-label={title}
        title={title}
      >
        {value ? (
          <Pencil />
        ) : (
          <>
            <Plus />
            {title}
          </>
        )}
      </DialogTrigger>
      <DialogContent>
        <DialogTitle>{title}</DialogTitle>
        <DialogDescription>
          {family
            ? "Une famille désactivée retire ses articles de la prise de commande. Le statut individuel des articles est conservé."
            : "Une table désactivée ne peut plus recevoir de nouvelle commande. Ses commandes existantes restent accessibles."}
        </DialogDescription>
        <OperationForm
          key={`${value?.id ?? "new"}-${open}`}
          kind={value ? `${kind}-update` : kind}
          label={
            value
              ? "Enregistrer les modifications"
              : family
                ? "Créer la famille"
                : "Créer la table"
          }
          onSuccess={() => setOpen(false)}
        >
          {value && <input type="hidden" name="id" value={value.id} />}
          <label className="grid gap-2" htmlFor={`${kind}-name`}>
            {family ? "Nom de la famille" : "Nom de la table"}
            <Input
              id={`${kind}-name`}
              name="name"
              defaultValue={name}
              maxLength={255}
              required
            />
          </label>
          <label className="grid gap-2" htmlFor={`${kind}-description`}>
            Description
            <Input
              id={`${kind}-description`}
              name="description"
              defaultValue={value?.description ?? ""}
              maxLength={255}
            />
          </label>
          <input type="hidden" name="active" value={active ? "1" : "0"} />
          <div className="flex items-center gap-3">
            <Checkbox
              id={`${kind}-active`}
              checked={active}
              onCheckedChange={setActive}
            />
            <Label htmlFor={`${kind}-active`}>
              {family ? "Famille active" : "Table active"}
            </Label>
          </div>
        </OperationForm>
      </DialogContent>
    </Dialog>
  );
}
