<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\ParentPickupController;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ParentPickupPhotoValidationTest extends TestCase
{
    public function test_photo_is_required_for_non_ride_hailing_pickup_relationships(): void
    {
        $request = Request::create('/api/pickups', 'POST', [
            'child_code' => 'CHD-1',
            'name' => 'Nama Penjemput',
            'relationship' => 'Wali',
            'phone' => '08123456789',
        ]);
        $request->setUserResolver(fn () => (object) ['parent_code' => 'PAR-1']);

        try {
            app(ParentPickupController::class)->store($request);
            $this->fail('A pickup photo is required for this relationship.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('photo', $exception->errors());
        }
    }
}
