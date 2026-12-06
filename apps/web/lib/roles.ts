const roleLabels: Record<string, string> = {
  caissier: "Caissier",
  serveur: "Serveur",
  cuisine: "Cuisine",
  admin: "Administrateur",
  superviseur: "Superviseur",
  manager: "Gestionnaire",
  user: "Utilisateur",
};

export function formatRole(role: string) {
  return roleLabels[role] ?? role;
}

export const canCreateOrders = (roles: string[]) =>
  roles.includes("serveur") &&
  !roles.includes("admin") &&
  !roles.includes("superviseur");
export const canManageCash = (roles: string[]) =>
  roles.includes("caissier") &&
  !roles.includes("admin") &&
  !roles.includes("superviseur");
