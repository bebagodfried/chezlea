"use client";
import { Coins, Eye, ShieldCheck } from "lucide-react";
import Image from "next/image";
import Link from "next/link";
import { useSearchParams } from "next/navigation";
import { useRef, useState } from "react";
import { EmptyView } from "@/components/orders/empty-view";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Card, CardContent } from "@/components/ui/card";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogTitle,
} from "@/components/ui/dialog";
import { NativeSelect } from "@/components/ui/native-select";
import { StockAlertIndicator } from "@/components/workspace/stock-alert-indicator";
import { articlePhoto } from "@/lib/article-images";
import type { Article, Family } from "@/lib/ordering";
import { stockAlertLevel } from "@/lib/stock-alerts";
import type { User } from "@/lib/types";
import { FamilyManager } from "./family-manager";
import { Filters } from "./filters";
import { PageHeading } from "./page-heading";
import { Pagination } from "./pagination";
import { PersonnelEditForm } from "./personnel-edit-form";
export function CatalogClient({
  articles,
  families,
  users,
  message,
  canManageFamilies = false,
  canManageUsers = false,
  availableRoles = [],
  currentUserId,
}: {
  articles?: Article[];
  families?: Family[];
  users?: User[];
  message?: string;
  canManageFamilies?: boolean;
  canManageUsers?: boolean;
  availableRoles?: string[];
  currentUserId?: number;
}) {
  const searchParams = useSearchParams();
  const query = searchParams.get("q")?.toLocaleLowerCase("fr") ?? "";
  const [filter, setFilter] = useState("");
  const [status, setStatus] = useState("all");
  const [page, setPage] = useState(1);
  const [selected, setSelected] = useState<User | null>(null);
  const lastTrigger = useRef<HTMLElement | null>(null);
  const [updatedUsers, setUpdatedUsers] = useState<Record<number, User>>({});
  const isUsers = users !== undefined;
  const categories = isUsers
    ? [
        "admin",
        "superviseur",
        "caissier",
        "cuisine",
        "fournisseur",
        "partenaire",
        "serveur",
      ]
    : [...(families ?? [])]
        .sort((a, b) => a.name.localeCompare(b.name, "fr"))
        .map((f) => f.name);
  const available = (a: Article) =>
    a.active && families?.find((f) => f.id === a.familly_id)?.active !== false;
  const filtered = isUsers
    ? users
        .map((user) => updatedUsers[user.id] ?? user)
        .filter(
          (u) =>
            (!filter || u.roles.includes(filter)) &&
            `${u.firstname} ${u.lastname} ${u.username}`
              .toLocaleLowerCase("fr")
              .includes(query),
        )
    : [...(articles ?? [])]
        .filter(
          (a) =>
            (status === "all" || available(a) === (status === "active")) &&
            (!filter ||
              families?.find((f) => f.id === a.familly_id)?.name === filter) &&
            a.name.toLocaleLowerCase("fr").includes(query),
        )
        .sort((a, b) => a.name.localeCompare(b.name, "fr"));
  const pages = Math.max(1, Math.ceil(filtered.length / 9));
  const safePage = Math.min(page, pages);
  const visible = filtered.slice((safePage - 1) * 9, safePage * 9);
  return (
    <div className="grid min-w-0 gap-6">
      <PageHeading
        actions={
          !isUsers &&
          canManageFamilies && <FamilyManager families={families ?? []} />
        }
        filters={
          <div className="flex flex-wrap items-center justify-end gap-3">
            {!isUsers && (
              <NativeSelect
                aria-label="Filtrer par statut de l’article"
                value={status}
                onChange={(event) => {
                  setStatus(event.target.value);
                  setPage(1);
                }}
              >
                <option value="all">Tous les statuts</option>
                <option value="active">Actifs</option>
                <option value="inactive">Désactivés</option>
              </NativeSelect>
            )}
            <Filters
              className="sm:justify-end"
              options={categories}
              value={filter}
              label={isUsers ? "Filtrer par rôle" : "Filtrer par famille"}
              onChange={(value) => {
                setFilter(value);
                setPage(1);
              }}
            />
          </div>
        }
      >
        {isUsers ? "Gestion du personnel" : "Gestion des articles"}
      </PageHeading>
      {message ? <Alert message={message} /> : null}
      <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        {visible.map((item) => {
          const user = "username" in item ? item : null;
          const article = "price" in item ? item : null;
          const name = article?.name ?? user?.username ?? "";
          return (
            <Card key={item.id} className="gap-0 py-0">
              <CardContent className="flex items-center gap-4 p-4">
                <Image
                  src={
                    user
                      ? "/images/avatar.png"
                      : (article ? articlePhoto(article) : null) ||
                        "/images/placeholder.jpg"
                  }
                  unoptimized={Boolean(article?.image)}
                  alt=""
                  width={80}
                  height={80}
                  className="size-16 shrink-0 rounded-full object-cover sm:size-20"
                />
                <div className="grid min-w-0 flex-1 gap-3">
                  <h2 className="truncate text-sm font-semibold" title={name}>
                    {name}
                    {article &&
                      (!article.active ||
                        families?.find((f) => f.id === article.familly_id)
                          ?.active === false) && (
                        <span className="ml-2 text-xs font-normal text-muted-foreground">
                          {article.active ? "Famille désactivée" : "Désactivé"}
                        </span>
                      )}
                  </h2>
                  {article && (
                    <StockAlertIndicator
                      level={stockAlertLevel(
                        article.stock,
                        article.stock_threshold,
                      )}
                    />
                  )}
                  <div className="flex flex-wrap items-center justify-between gap-3">
                    <span className="inline-flex items-center gap-1.5 text-xs text-muted-foreground">
                      {user ? (
                        <ShieldCheck className="size-4" />
                      ) : (
                        <Coins className="size-4" />
                      )}
                      {user
                        ? user.roles.join(", ")
                        : `${article?.price} Fr CFA`}
                    </span>
                    {article ? (
                      <Button
                        size="sm"
                        render={
                          <Link href={`/articles/${article.id}/details`} />
                        }
                        nativeButton={false}
                        aria-label={`Détails de ${name}`}
                      >
                        <Eye />
                        Détails
                      </Button>
                    ) : (
                      <Button
                        size="sm"
                        aria-label={`Détails de ${name}`}
                        onClick={(event) => {
                          lastTrigger.current = event.currentTarget;
                          setSelected(user);
                        }}
                      >
                        <Eye />
                        Détails
                      </Button>
                    )}
                  </div>
                </div>
              </CardContent>
            </Card>
          );
        })}
        {!visible.length && !message ? (
          <EmptyView
            content={isUsers ? "utilisateur" : "article"}
            message={
              isUsers ? "Aucun utilisateur trouvé" : "Aucun article trouvé"
            }
          />
        ) : null}
      </div>
      <Pagination page={safePage} pages={pages} onChange={setPage} />
      <Dialog
        open={selected !== null}
        onOpenChange={(open) => {
          if (!open) setSelected(null);
        }}
      >
        <DialogContent finalFocus={lastTrigger}>
          <DialogTitle className="pr-6 text-xl font-semibold">
            {selected?.username}
          </DialogTitle>
          <DialogDescription className="text-muted-foreground">
            Informations du membre du personnel.
          </DialogDescription>
          {selected && canManageUsers && (
            <PersonnelEditForm
              key={selected.id}
              user={selected}
              availableRoles={availableRoles}
              isSelf={selected.id === currentUserId}
              onSaved={(user) => {
                setUpdatedUsers((previous) => ({
                  ...previous,
                  [user.id]: user,
                }));
                setSelected(user);
              }}
            />
          )}
          {selected ? (
            <dl className="grid gap-4">
              {[
                ["Nom", `${selected.firstname} ${selected.lastname}`],
                ["E-mail", selected.email],
                ["Rôles", selected.roles.join(", ")],
                [
                  "Statut",
                  selected.active ? "Compte actif" : "Compte désactivé",
                ],
              ].map(([label, value]) => (
                <div key={label} className="grid gap-1">
                  <dt className="text-xs text-muted-foreground">{label}</dt>
                  <dd className="break-words font-medium">{value}</dd>
                </div>
              ))}
            </dl>
          ) : null}
        </DialogContent>
      </Dialog>
    </div>
  );
}
