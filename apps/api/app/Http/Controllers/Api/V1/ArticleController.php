<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\ArticleQueryRequest;
use App\Http\Requests\StoreArticleRequest;
use App\Http\Requests\UpdateArticleRequest;
use App\Http\Resources\ArticleResource;
use App\Models\Article;
use App\Services\ArticleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ArticleController extends Controller
{
    public function store(StoreArticleRequest $request, ArticleService $articles): JsonResponse
    {
        $record = $articles->create($request->validated(), (int) $request->user()->id);

        return new JsonResponse(new ArticleResource($record), 201);
    }

    public function update(UpdateArticleRequest $request, Article $article, ArticleService $articles): JsonResponse
    {
        $updated = $articles->update((int) $article->id, $request->validated(), (int) $request->user()->id);

        return new JsonResponse(new ArticleResource($updated));
    }

    public function photo(Article $article): BinaryFileResponse
    {
        $path = $article->image;
        abort_unless(is_string($path) && preg_match('/\Aarticles\/[a-zA-Z0-9]+\.(?:jpg|jpeg|png|webp)\z/', $path) && Storage::disk('local')->exists($path), 404);

        return response()->file(Storage::disk('local')->path($path), ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function index(ArticleQueryRequest $request): JsonResponse
    {
        $articles = Article::query()->with('familly')->orderBy('name');

        if ($request->has('active')) {
            $articles->where('active', $request->boolean('active'));
            if ($request->boolean('active')) {
                $articles->whereHas('familly', fn ($query) => $query->where('active', true));
            }
        }

        $family = $request->query('family');
        if (is_string($family) && $family !== '') {
            $articles->whereHas('familly', function ($query) use ($family): void {
                $query->where('name', $family);
            });
        }

        $familyId = $request->query('familly_id');
        if (is_numeric($familyId)) {
            $articles->where('familly_id', (int) $familyId);
        }

        $perPage = (int) $request->query('per_page', 0);
        if ($perPage > 0) {
            $paginator = $articles->paginate(min($perPage, 100));
            $paginator->getCollection()->transform(fn (Article $article) => new ArticleResource($article));

            return new JsonResponse(data: $paginator);
        }

        return new JsonResponse(data: ArticleResource::collection($articles->get()));
    }
}
