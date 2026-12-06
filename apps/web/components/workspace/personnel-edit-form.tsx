"use client";

import { useState } from "react";
import { updatePersonnel } from "@/app/actions/personnel";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Checkbox } from "@/components/ui/checkbox";
import { Input } from "@/components/ui/input";
import { NativeSelect } from "@/components/ui/native-select";
import { formatRole } from "@/lib/roles";
import type { User } from "@/lib/types";

export function PersonnelEditForm({
  user,
  onSaved,
  availableRoles,
  isSelf,
}: {
  user: User;
  onSaved: (user: User) => void;
  availableRoles: string[];
  isSelf: boolean;
}) {
  const [active, setActive] = useState(user.active);
  const [role, setRole] = useState(
    user.roles.length === 1 ? user.roles[0] : "",
  );
  const [pending, setPending] = useState(false);
  const [result, setResult] = useState<{ ok: boolean; message: string } | null>(
    null,
  );
  return (
    <form
      className="grid gap-4"
      onSubmit={async (event) => {
        event.preventDefault();
        if (pending) return;
        const form = new FormData(event.currentTarget);
        setPending(true);
        setResult(null);
        try {
          const response = await updatePersonnel(user.id, form);
          setResult(response);
          if (response.ok && response.user) onSaved(response.user);
        } catch {
          setResult({
            ok: false,
            message: "Connexion interrompue. Réessayez.",
          });
        } finally {
          setPending(false);
        }
      }}
    >
      <fieldset disabled={pending} className="grid gap-4 sm:grid-cols-2">
        {(
          [
            ["firstname", "Prénom", user.firstname, 2],
            ["lastname", "Nom", user.lastname, 2],
            ["username", "Identifiant", user.username, 3],
            ["email", "E-mail", user.email, 1],
          ] as const
        ).map(([name, label, value, minLength]) => (
          <label
            key={name}
            htmlFor={`personnel-${name}`}
            className="grid gap-2"
          >
            {label}
            <Input
              id={`personnel-${name}`}
              name={name}
              type={name === "email" ? "email" : "text"}
              defaultValue={value}
              minLength={minLength}
              maxLength={225}
              required
            />
          </label>
        ))}
      </fieldset>
      <fieldset disabled={pending} className="grid gap-4">
        <input type="hidden" name="active" value={active ? "1" : "0"} />
        <label className="flex items-center gap-3" htmlFor="personnel-active">
          <Checkbox
            id="personnel-active"
            checked={active}
            onCheckedChange={setActive}
            disabled={isSelf}
          />
          Compte actif
        </label>
        {isSelf && (
          <p className="text-xs text-muted-foreground">
            Vous ne pouvez pas désactiver votre propre compte.
          </p>
        )}
        {availableRoles.length ? (
          <label className="grid gap-2" htmlFor="personnel-role">
            Rôle
            <NativeSelect
              id="personnel-role"
              name="role"
              value={role}
              onChange={(event) => setRole(event.target.value)}
              required
            >
              <option value="" disabled>
                Sélectionner un rôle
              </option>
              {availableRoles.map((value) => (
                <option key={value} value={value}>
                  {formatRole(value)}
                </option>
              ))}
            </NativeSelect>
          </label>
        ) : (
          <Alert message="Impossible de charger les rôles. Réessayez pour les modifier." />
        )}
      </fieldset>
      {result && (
        <Alert
          variant={result.ok ? "success" : "error"}
          message={result.message}
        />
      )}
      <Button
        type="submit"
        disabled={pending || (availableRoles.length > 0 && !role)}
      >
        {pending ? "Enregistrement…" : "Enregistrer les modifications"}
      </Button>
    </form>
  );
}
