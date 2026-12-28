<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BlogModel;
use App\Models\DocumentationModel;
use App\Models\BlogBookmarkModel;
use App\Models\BlogViewModel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ContentController extends Controller
{
    private function purgeExpiredDocumentations(): void
    {
        $expired = DocumentationModel::whereDate('activity_date', '<', today()->toDateString())->get();

        foreach ($expired as $documentation) {
            if ($documentation->photo) {
                Storage::disk('public')->delete($documentation->photo);
            }
        }

        DocumentationModel::whereIn('id', $expired->modelKeys())->delete();
    }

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
                    $query->where('title', 'like', "%{$search}%");
                });
            })
            ->when($request->boolean('saved'), function ($query) use ($request) {
                $query->whereIn('id', BlogBookmarkModel::where('parent_code', $request->user()->parent_code)->select('blog_id'));
            })
            ->latest('published_at')
            ->paginate(5);

        return response()->json($blogs);
    }

    public function documentations(Request $request)
    {
        $this->purgeExpiredDocumentations();

        $query = DocumentationModel::latest('activity_date');

        if ($request->filled('date')) {
            $query->whereDate('activity_date', $request->date('date'));
        }

        if ($request->filled('category')) {
            $query->where('category', $request->string('category')->toString());
        }

        return response()->json([
            'data' => $query->take(5)->get(),
        ]);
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

    public function view(Request $request, BlogModel $blog)
    {
        BlogViewModel::firstOrCreate([
            'blog_id' => $blog->id,
            'parent_code' => $request->user()->parent_code,
        ]);

        $count = BlogViewModel::where('blog_id', $blog->id)->count();
        $blog->update(['view_count' => $count]);

        return response()->json([
            'view_count' => $count,
        ]);
    }
}
