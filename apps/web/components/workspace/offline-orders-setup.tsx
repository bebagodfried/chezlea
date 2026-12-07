"use client";

import { Wifi, WifiOff } from "lucide-react";
import { usePathname } from "next/navigation";
import { useCallback, useEffect, useRef, useState } from "react";
import { createPortal } from "react-dom";
import { Button } from "@/components/ui/button";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogTitle,
  DialogTrigger,
} from "@/components/ui/dialog";
import { createOfflineStore } from "../../public/offline/store.mjs";

export function OfflineSessionGuard() {
  const path = usePathname();
  useEffect(() => {
    if (["/login", "/session-expired", "/verify-email"].includes(path)) {
      try {
        createOfflineStore(localStorage).clearProfile();
      } catch {
        /* Keep any pending orders untouched. */
      }
    }
  }, [path]);
  return null;
}

export function OfflineOrdersSetup({
  userId,
  allowed,
}: {
  userId: number;
  allowed: boolean;
}) {
  const [status, setStatus] = useState("Préparation de la tablette…");
  const [target, setTarget] = useState<HTMLElement | null>(null);
  const [pending, setPending] = useState(0);
  const connected = useRef<boolean | null>(null);
  const prepared = useRef(false);
  const connectionText = useCallback(() => {
    if (connected.current)
      return prepared.current
        ? "Connecté · hors connexion prêt"
        : "Connecté · préparation de l’application…";
    return prepared.current
      ? "Hors connexion · commandes sauvegardées sur cet appareil"
      : "Hors connexion · préparation initiale encore nécessaire";
  }, []);

  const prepare = useCallback(async () => {
    try {
      const store = createOfflineStore(localStorage);
      if (!allowed || store.profile()?.id !== userId) {
        store.clearProfile();
        prepared.current = false;
      }
      if (!allowed) return;
      if (!("serviceWorker" in navigator) || !window.isSecureContext) {
        setStatus(
          "Le mode hors connexion nécessite HTTPS et un navigateur compatible.",
        );
        return;
      }
      const registration = await navigator.serviceWorker.register(
        "/offline-worker.js",
        {
          scope: "/",
          updateViaCache: "none",
        },
      );
      const candidate = registration.installing ?? registration.waiting;
      if (candidate && candidate.state !== "activated")
        await Promise.race([
          new Promise<void>((resolve, reject) => {
            candidate.addEventListener("statechange", () => {
              if (candidate.state === "activated") resolve();
              if (candidate.state === "redundant")
                reject(new Error("Application unavailable"));
            });
          }),
          new Promise((_, reject) =>
            setTimeout(
              () => reject(new Error("Installation interrompue")),
              20000,
            ),
          ),
        ]);
      const shell = await caches.open("chezlea-order-shell-v3");
      if (!(await shell.match("/order-shell")))
        throw new Error("Application locale indisponible");
      const previous = store.snapshot(userId);
      if (store.profile()?.id === userId && previous) {
        prepared.current = true;
        setStatus(
          `Hors connexion prêt · catalogue du ${new Date(previous.preparedAt).toLocaleString("fr-FR")}`,
        );
      }
      const response = await fetch("/mobile/bootstrap", {
        cache: "no-store",
        signal: AbortSignal.timeout(8000),
      });
      if (response.status === 401 || response.status === 403) {
        store.clearProfile();
        prepared.current = false;
        setStatus("Reconnectez-vous pour préparer la tablette.");
        return;
      }
      if (!response.ok) throw new Error("Catalogue indisponible");
      const snapshot = await response.json();
      if (snapshot.user.id !== userId) throw new Error("Compte modifié");
      store.prepare(snapshot);
      prepared.current = true;
      setStatus(
        `Hors connexion prêt · catalogue du ${new Date(snapshot.preparedAt).toLocaleString("fr-FR")}`,
      );
    } catch {
      try {
        const store = createOfflineStore(localStorage);
        prepared.current =
          store.profile()?.id === userId &&
          Boolean(store.snapshot(userId)) &&
          Boolean(
            await (await caches.open("chezlea-order-shell-v3")).match(
              "/order-shell",
            ),
          );
      } catch {
        prepared.current = false;
      }
      setStatus(connectionText());
    }
  }, [allowed, userId, connectionText]);
  useEffect(() => {
    setTarget(document.getElementById("offline-status-action"));
    const refresh = () => {
      try {
        setPending(createOfflineStore(localStorage).pending(userId).length);
      } catch {
        setStatus(
          "Impossible de lire les commandes locales. Elles sont conservées ; vérifiez le stockage.",
        );
      }
    };
    if (allowed) refresh();
    window.addEventListener("chezlea:orders-updated", refresh);
    window.addEventListener("storage", refresh);
    return () => {
      window.removeEventListener("chezlea:orders-updated", refresh);
      window.removeEventListener("storage", refresh);
    };
  }, [allowed, userId]);
  useEffect(() => {
    void prepare();
    const navigate = (event: MouseEvent) => {
      if (
        event.defaultPrevented ||
        event.button !== 0 ||
        event.metaKey ||
        event.ctrlKey ||
        event.shiftKey ||
        event.altKey
      )
        return;
      const link = (event.target as Element)?.closest?.(
        "a[href]",
      ) as HTMLAnchorElement | null;
      if (!allowed || !link || link.target || link.hasAttribute("download"))
        return;
      const target = new URL(link.href);
      if (
        target.origin === location.origin &&
        /^\/orders(?:$|\/create$|\/[1-9][0-9]*\/complement$)/.test(
          target.pathname,
        )
      ) {
        event.preventDefault();
        event.stopPropagation();
        location.assign(target.href);
      }
    };
    document.addEventListener("click", navigate, true);
    const network = (event: Event) => {
      connected.current = (event as CustomEvent<boolean>).detail;
      setStatus(connectionText());
    };
    window.addEventListener("chezlea:connection", network);
    const online = () => void prepare();
    window.addEventListener("online", online);
    return () => {
      window.removeEventListener("online", online);
      document.removeEventListener("click", navigate, true);
      window.removeEventListener("chezlea:connection", network);
    };
  }, [prepare, allowed, connectionText]);
  if (!allowed || !target) return null;
  const Icon = connected.current ? Wifi : WifiOff;
  return createPortal(
    <Dialog>
      <DialogTrigger
        render={
          <Button
            variant="ghost"
            size="icon"
            className={`relative size-9 shrink-0 rounded-full hover:bg-white/10 hover:text-white sm:size-10 ${connected.current ? "text-zinc-200" : "text-amber-300"}`}
          />
        }
        aria-label="Connexion et envois"
        title={
          pending > 0
            ? `${pending} commande(s) en attente d’envoi`
            : "État de connexion"
        }
      >
        <Icon
          className={
            connected.current ? "size-5 text-zinc-100" : "size-5 text-amber-300"
          }
        />
        {pending > 0 ? (
          <span
            aria-hidden="true"
            className="absolute -top-1 -right-1 flex min-w-4 items-center justify-center rounded-full bg-amber-400 px-1 text-[10px] font-bold text-zinc-900"
          >
            {pending}
          </span>
        ) : null}
      </DialogTrigger>
      <DialogContent>
        <DialogTitle className="text-lg font-semibold">
          Connexion et envois
        </DialogTitle>
        <DialogDescription>
          État de la connexion et des commandes conservées sur cet appareil.
        </DialogDescription>
        <output>{status}</output>
        {pending > 0 ? (
          <div className="grid gap-3">
            <p>{pending} commande(s) en attente d’envoi.</p>
            <a
              href="/orders"
              className="text-primary underline underline-offset-4"
            >
              Voir les commandes en attente
            </a>
          </div>
        ) : null}
        <Button variant="outline" onClick={() => void prepare()}>
          Actualiser l’état
        </Button>
      </DialogContent>
    </Dialog>,
    target,
  );
}
