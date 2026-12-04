import Link from "next/link";

type Props = {
  content: string;
  message?: string;
  route?: string | null;
};

export function EmptyView({ content, message, route }: Props) {
  return (
    <div className="py-8 text-center text-gray-500">
      <div className="mx-auto mb-2 grid size-10 place-items-center rounded-full border border-gray-300 text-2xl text-gray-400">
        *
      </div>
      <p>{message ?? `Aucune ${content} enregistre`}</p>
      <p className="text-sm">Ajoutez des {content}s pour continuer</p>
      {route ? (
        <Link
          href={route}
          className="mt-3 inline-flex items-center gap-2 rounded-full bg-[#03a9f4] px-4 py-2 text-sm text-black"
        >
          <span>+</span>
          Ajouter
        </Link>
      ) : null}
    </div>
  );
}
