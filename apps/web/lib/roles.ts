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

export function getHomePath(roles: string[]) {
  if (roles.includes("admin")) return "/dashboard";
  if (roles.includes("superviseur")) return "/inventory";
  if (roles.includes("cuisine")) return "/kitchen";
  if (roles.includes("serveur")) return "/orders";
  if (roles.includes("caissier")) return "/caisse";
  return "/account";
}

export const canCreateTables = (roles: string[]) =>
  roles.some((role) => ["admin", "serveur"].includes(role)) &&
  !roles.includes("superviseur");
