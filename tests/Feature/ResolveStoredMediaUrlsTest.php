<?php

namespace Tests\Feature;

use App\Http\Middleware\ResolveStoredMediaUrls;
use App\Models\EmployeeModel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ResolveStoredMediaUrlsTest extends TestCase
{
    public function test_private_and_public_media_paths_are_returned_as_renderable_urls(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        Storage::disk('local')->put('photos/children/child.jpg', 'private image');
        Storage::disk('public')->put('blogs/cover.jpg', 'public image');

        $request = Request::create('/api/activity/children', 'GET');
        $request->setUserResolver(
            fn () => new EmployeeModel(['role' => 'activity']),
        );
        $response = app(ResolveStoredMediaUrls::class)->handle(
            $request,
            fn () => response()->json([
                'child' => ['photo' => 'photos/children/child.jpg'],
                'blog' => ['cover_photo' => 'blogs/cover.jpg'],
            ]),
        );
        $data = $response->getData(true);
        $privateUrl = $data['child']['photo'];
        $publicUrl = $data['blog']['cover_photo'];

        $this->assertStringContainsString('/api/private-files?', $privateUrl);
        $this->assertStringContainsString('signature=', $privateUrl);
        $this->assertStringContainsString('/api/public-files/blogs/cover.jpg', $publicUrl);
        $this->get($privateUrl)->assertOk();
        $this->get($publicUrl)->assertOk();
    }

    public function test_it_leaves_unavailable_media_paths_unchanged(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $request = Request::create('/api/activity/children', 'GET');
        $request->setUserResolver(
            fn () => new EmployeeModel(['role' => 'activity']),
        );
        $response = app(ResolveStoredMediaUrls::class)->handle(
            $request,
            fn () => response()->json([
                'photo' => 'photos/children/missing.jpg',
                'name' => 'Nama Anak',
            ]),
        );

        $this->assertSame(
            [
                'photo' => 'photos/children/missing.jpg',
                'name' => 'Nama Anak',
            ],
            $response->getData(true),
        );
    }
}
