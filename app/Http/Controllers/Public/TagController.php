<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Tag;
use Illuminate\View\View;

class TagController extends Controller
{
    public function index(): View
    {
        $tags = Tag::query()
            ->where('status', 'published')
            ->withCount([
                'works' => function ($query) {
                    $query->where('status', 'published');
                },
                'characters' => function ($query) {
                    $query->where('status', 'published');
                },
            ])
            ->orderedForDisplay()
            ->get();

        return view('public.tags.index', [
            'tags' => $tags,
            'tagGroups' => $tags
                ->reject(fn (Tag $tag) => $tag->type === \App\Support\TagTaxonomy::TYPE_META)
                ->groupBy(fn (Tag $tag) => \App\Support\TagTaxonomy::isType($tag->type) ? $tag->type : \App\Support\TagTaxonomy::TYPE_OTHER),
        ]);
    }
}
