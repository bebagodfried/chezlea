<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Article;

class UpdateArticleRequest extends StoreArticleRequest
{
    public function rules(): array
    {
        $rules                 = parent::rules();
        $rules['remove_image'] = ['sometimes', 'boolean'];
        $rules['image'][]      = 'prohibited_if:remove_image,true';
        $article               = $this->route('article');
        if ($article instanceof Article && $article->hasStock()) {
            $rules['destockable']   = ['sometimes', 'boolean', 'accepted'];
            $rules['stock_initial'] = ['prohibited'];
        }

        return $rules;
    }
}
