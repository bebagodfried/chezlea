const roleLabels: Record<string, string> = {
  admin: "Administrateur",
  superviseur: "Superviseur",
  manager: "Gestionnaire",
  user: "Utilisateur",
};

export function formatRole(role: string) {
  return roleLabels[role] ?? role;
}
