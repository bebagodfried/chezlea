import Link from "next/link";
import { Button } from "@/components/ui/button";
export function OperationsPagination({
  path,
  query,
  param,
  page,
  last,
  total,
}: {
  path: string;
  query: Record<string, string>;
  param: string;
  page: number;
  last: number;
  total: number;
}) {
  const href = (n: number) =>
    `${path}?${new URLSearchParams({ ...query, [param]: String(n) })}`;
  return (
    <div className="flex flex-wrap items-center justify-between gap-3 text-sm text-muted-foreground">
      <span>
        {total} résultat(s) · Page {page} / {last}
      </span>
      <div className="flex gap-2">
        {page > 1 && (
          <Button
            variant="outline"
            size="sm"
            render={<Link href={href(page - 1)} />}
            nativeButton={false}
          >
            Précédent
          </Button>
        )}
        {page < last && (
          <Button
            variant="outline"
            size="sm"
            render={<Link href={href(page + 1)} />}
            nativeButton={false}
          >
            Suivant
          </Button>
        )}
      </div>
    </div>
  );
}
