"use client";
import Image from "next/image";
import { useEffect, useRef, useState } from "react";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
export function ArticlePhotoField({
  currentPhoto = null,
}: {
  currentPhoto?: string | null;
}) {
  const [removeExisting, setRemoveExisting] = useState(false);
  const input = useRef<HTMLInputElement>(null);
  const [file, setFile] = useState<File | null>(null);
  const [preview, setPreview] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  useEffect(() => {
    if (!file) {
      setPreview(null);
      return;
    }
    const url = URL.createObjectURL(file);
    setPreview(url);
    return () => URL.revokeObjectURL(url);
  }, [file]);
  const shownPhoto = preview ?? (removeExisting ? null : currentPhoto);
  return (
    <div className="grid gap-3">
      <input
        type="hidden"
        name="remove_image"
        value={removeExisting ? "1" : "0"}
      />
      <div className="grid gap-2">
        <Label htmlFor="creation-image">Photo de l’article (facultative)</Label>
        <Input
          ref={input}
          id="creation-image"
          name="image"
          type="file"
          accept="image/jpeg,image/png,image/webp"
          aria-describedby="creation-image-help"
          onChange={(event) => {
            const selected = event.target.files?.[0] ?? null;
            setError(null);
            if (
              selected &&
              (!["image/jpeg", "image/png", "image/webp"].includes(
                selected.type,
              ) ||
                selected.size > 2 * 1024 * 1024)
            ) {
              setError(
                "Choisissez une image JPG, PNG ou WebP de 2 Mo maximum.",
              );
              event.target.value = "";
              setFile(null);
              return;
            }
            if (selected) setRemoveExisting(false);
            setFile(selected);
          }}
        />
        <p id="creation-image-help" className="text-xs text-muted-foreground">
          JPG, PNG ou WebP · 2 Mo maximum · 4 096 × 4 096 px maximum.
        </p>
      </div>
      {error && <Alert variant="error" message={error} />}
      {shownPhoto && (
        <div className="flex items-center gap-4">
          <Image
            src={shownPhoto}
            unoptimized
            alt="Aperçu de la photo de l’article"
            width={96}
            height={96}
            className="size-24 rounded-lg border object-cover"
          />
          <Button
            type="button"
            variant="outline"
            size="sm"
            onClick={() => {
              if (input.current) input.current.value = "";
              if (!file) setRemoveExisting(true);
              setFile(null);
              setError(null);
            }}
          >
            {file ? "Annuler la sélection" : "Retirer la photo"}
          </Button>
        </div>
      )}
      {removeExisting && !file && (
        <div className="grid gap-2">
          <p className="text-xs text-muted-foreground">
            La photo sera retirée à l’enregistrement.
          </p>
          <Button
            type="button"
            variant="outline"
            size="sm"
            onClick={() => setRemoveExisting(false)}
          >
            Conserver la photo actuelle
          </Button>
        </div>
      )}
    </div>
  );
}
