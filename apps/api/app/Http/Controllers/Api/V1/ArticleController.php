<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreArticleRequest;
use App\Http\Resources\ArticleResource;
use App\Models\Article;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ArticleController extends Controller
{
    public function store(StoreArticleRequest $request): JsonResponse
    {
        $record = Article::query()->create($request->validated())->load('familly');

        return new JsonResponse(new ArticleResource($record), 201);
    }

    public function index(Request $request): JsonResponse
    {
        $articles = Article::query()->with('familly')->orderBy('name');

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
