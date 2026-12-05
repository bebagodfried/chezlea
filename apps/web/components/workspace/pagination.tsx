"use client";
import { ChevronLeft, ChevronRight } from "lucide-react";
import { Button } from "@/components/ui/button";
export function Pagination({
  page,
  pages,
  onChange,
}: {
  page: number;
  pages: number;
  onChange: (page: number) => void;
}) {
  if (pages <= 1) return null;
  return (
    <nav
      className="flex flex-wrap items-center justify-center gap-2 pt-4"
      aria-label="Pagination"
    >
      <Button
        variant="outline"
        size="icon"
        className="rounded-full bg-white"
        aria-label="Page précédente"
        disabled={page <= 1}
        onClick={() => onChange(page - 1)}
      >
        <ChevronLeft />
      </Button>
      {Array.from({ length: pages }, (_, i) => i + 1).map((n) => (
        <Button
          key={n}
          variant={page === n ? "default" : "outline"}
          size="icon"
          className="rounded-full"
          aria-label={`Page ${n}`}
          aria-current={page === n ? "page" : undefined}
          onClick={() => onChange(n)}
        >
          {n}
        </Button>
      ))}
      <Button
        variant="outline"
        size="icon"
        className="rounded-full bg-white"
        aria-label="Page suivante"
        disabled={page >= pages}
        onClick={() => onChange(page + 1)}
      >
        <ChevronRight />
      </Button>
    </nav>
  );
}
