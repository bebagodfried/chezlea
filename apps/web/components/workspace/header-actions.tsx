"use client";
import { LogOut, Search, UserRound } from "lucide-react";
import Link from "next/link";
import { logoutAction } from "@/app/actions/auth";
import { Clock } from "@/components/orders/clock";
import { Button } from "@/components/ui/button";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogTitle,
  DialogTrigger,
} from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
export function HeaderActions({ name }: { name: string }) {
  return (
    <div className="flex items-center gap-3">
      <Clock />
      <Dialog>
        <DialogTrigger
          render={
            <Button
              variant="outline"
              size="icon"
              className="rounded-full bg-white"
            />
          }
          aria-label="Rechercher"
        >
          <Search className="size-4" />
        </DialogTrigger>
        <DialogContent>
          <DialogTitle className="text-lg font-semibold">
            Rechercher un article
          </DialogTitle>
          <DialogDescription className="text-muted-foreground">
            Recherchez dans le catalogue par désignation.
          </DialogDescription>
          <form action="/articles" className="flex gap-2">
            <Input
              name="q"
              aria-label="Rechercher un article"
              placeholder="Recherche…"
              required
            />
            <Button type="submit">
              <Search />
              Rechercher
            </Button>
          </form>
        </DialogContent>
      </Dialog>
      <details className="group relative">
        <summary
          className="flex size-8 cursor-pointer list-none items-center justify-center rounded-full border bg-white shadow-xs outline-none focus-visible:ring-3 focus-visible:ring-ring/50 [&::-webkit-details-marker]:hidden"
          aria-label="Mon compte"
        >
          <UserRound className="size-4" />
        </summary>
        <div className="absolute top-11 right-0 z-40 grid w-60 gap-3 rounded-xl border bg-popover p-4 text-popover-foreground shadow-lg">
          <p className="truncate text-sm font-medium">{name}</p>
          <Button
            variant="outline"
            render={<Link href="/account" />}
            nativeButton={false}
          >
            <UserRound />
            Mon compte
          </Button>
          <form action={logoutAction}>
            <Button variant="destructive" className="w-full" type="submit">
              <LogOut />
              Déconnexion
            </Button>
          </form>
        </div>
      </details>
    </div>
  );
}
