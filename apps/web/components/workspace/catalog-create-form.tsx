"use client";
import { useRouter } from "next/navigation";
import { Input } from "@/components/ui/input";
import { NativeSelect } from "@/components/ui/native-select";
import type { Family } from "@/lib/ordering";
import { OperationForm } from "./operation-form";
export function CatalogCreateForm({
  kind,
  families = [],
}: {
  kind: "article" | "table";
  families?: Family[];
}) {
  const router = useRouter();
  const article = kind === "article";
  return (
    <OperationForm
      kind={kind}
      label={article ? "Créer l’article" : "Créer la table"}
      onSuccess={(id) =>
        router.push(article ? `/articles/${id}/details` : "/tables")
      }
    >
      <label htmlFor="creation-name" className="grid gap-2">
        {article ? "Désignation" : "Nom de la table"}
        <Input
          id="creation-name"
          name={article ? "name" : "label"}
          required
          maxLength={255}
        />
      </label>
      {article && (
        <>
          <label htmlFor="creation-price" className="grid gap-2">
            Prix unitaire (FCFA)
            <Input
              id="creation-price"
              name="price"
              type="number"
              min="0"
              max="1000000000"
              step="1"
              required
            />
          </label>
          <label htmlFor="creation-family" className="grid gap-2">
            Famille
            <NativeSelect
              id="creation-family"
              name="familly_id"
              required
              defaultValue=""
            >
              <option value="" disabled>
                Sélectionner une famille
              </option>
              {families.map((f) => (
                <option value={f.id} key={f.id}>
                  {f.name}
                </option>
              ))}
            </NativeSelect>
          </label>
          <label htmlFor="creation-tag" className="grid gap-2">
            Étiquette
            <Input id="creation-tag" name="tag" maxLength={255} />
          </label>
        </>
      )}
      <label htmlFor="creation-description" className="grid gap-2">
        Description
        <Input
          id="creation-description"
          name="description"
          maxLength={article ? 5000 : 255}
        />
      </label>
    </OperationForm>
  );
}
