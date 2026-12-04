const roleLabels: Record<string, string> = {
  admin: "Administrateur",
  manager: "Gestionnaire",
  user: "Utilisateur",
};

export function formatRole(role: string) {
  return roleLabels[role] ?? role;
}
