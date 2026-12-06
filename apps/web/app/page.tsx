import { redirect } from "next/navigation";
import { Suspense } from "react";
import { BrandLoader } from "@/components/brand-loader";
import { Alert } from "@/components/ui/alert";
import { getHomePath } from "@/lib/roles";
import { getSessionUser } from "@/lib/session";

export default function Home() {
  return (
    <Suspense fallback={<BrandLoader />}>
      <Destination />
    </Suspense>
  );
}

async function Destination() {
  const session = await getSessionUser();
  if (session.kind === "authenticated")
    redirect(getHomePath(session.user.roles));
  if (session.kind === "expired") redirect("/session-expired");
  if (session.kind === "unverified") redirect("/verify-email");
  if (session.kind === "error")
    return <Alert variant="error" message={session.message} />;
  redirect("/login");
}
