<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BlogModel;
use App\Models\DocumentationModel;
use App\Models\BlogBookmarkModel;
use Illuminate\Http\Request;

class ContentController extends Controller
{
    public function blogs(Request $request)
    {
        $validated = $request->validate([
            'category' => ['nullable', 'string'],
            'search' => ['nullable', 'string', 'max:100'],
            'saved' => ['nullable', 'boolean'],
        ]);

        $blogs = BlogModel::query()
            ->whereNotNull('published_at')
            ->when($validated['category'] ?? null, function ($query, $category) {
                $query->where('category', $category);
            })
            ->when($validated['search'] ?? null, function ($query, $search) {
                $query->where(function ($query) use ($search) {
                    $query->where('title', 'like', "%{$search}%")
                        ->orWhere('summary', 'like', "%{$search}%");
                });
            })
            ->when(($validated['saved'] ?? false) === true, function ($query) use ($request) {
                $query->whereIn('id', BlogBookmarkModel::where('parent_code', $request->user()->parent_code)->select('blog_id'));
            })
            ->latest('published_at')
            ->paginate(10);

        return response()->json($blogs);
    }

    public function documentations()
    {
        return response()->json(DocumentationModel::latest('activity_date')->paginate(10));
    }

    public function bookmarks(Request $request)
    {
        return response()->json(BlogBookmarkModel::where('parent_code', $request->user()->parent_code)->pluck('blog_id')->values());
    }

    public function toggleBookmark(Request $request, int $blog)
    {
        $bookmark = BlogBookmarkModel::where('parent_code', $request->user()->parent_code)->where('blog_id', $blog)->first();
        if ($bookmark) {
            $bookmark->delete();
            return response()->json(['saved' => false]);
        }
        BlogBookmarkModel::create(['blog_id' => $blog, 'parent_code' => $request->user()->parent_code]);
        return response()->json(['saved' => true]);
    }
}
