export function articlePhoto(article: {
  id: number;
  image?: string | null;
}): string | null {
  return article.image?.startsWith("articles/")
    ? `/article-images/${article.id}`
    : article.image || null;
}
