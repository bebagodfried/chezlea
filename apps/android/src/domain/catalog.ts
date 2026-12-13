import type { Article } from '../types';

export function normalizeSearch(value: string): string {
  return value
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .toLowerCase()
    .trim();
}

export function filterArticles(
  articles: Article[],
  search: string,
  familyId: number | null,
): Article[] {
  const needle = normalizeSearch(search);
  return articles.filter((article) => {
    if (familyId !== null && article.familly_id !== familyId) return false;
    if (!needle) return true;
    const haystack = normalizeSearch(
      `${article.name} ${article.description ?? ''} ${article.family ?? ''} ${article.tag ?? ''}`,
    );
    return haystack.includes(needle);
  });
}
