import { PackageOpen } from "lucide-react";
import Link from "next/link";
import { Button } from "@/components/ui/button";
import { Card } from "@/components/ui/card";
export function EmptyView({
  content,
  message,
  route,
}: {
  content: string;
  message?: string;
  route?: string | null;
}) {
  return (
    <Card className="col-span-full items-center gap-3 border-dashed bg-white/60 px-6 py-10 text-center shadow-none">
      <PackageOpen
        className="size-8 text-muted-foreground"
        aria-hidden="true"
      />
      <p className="text-sm text-muted-foreground">
        {message ?? `Aucun ${content} enregistré`}
      </p>
      {route ? (
        <Button render={<Link href={route} />} nativeButton={false}>
          Ajouter
        </Button>
      ) : null}
    </Card>
  );
}
