<?php

namespace App\Services;

use App\Models\ChatMessageModel;
use App\Models\ChildModel;
use App\Models\EmployeeModel;
use App\Models\ParentModel;
use App\Models\PaymentModel;
use App\Models\PickupModel;

class SensitiveFileAccess
{
    private const SENSITIVE_PREFIXES = [
        'document/birth_certificate/',
        'document/family_card/',
        'document/doctor_note/',
        'photos/children/',
        'photos/parents/',
        'photos/pickup/',
        'photo/pickup/',
        'photos/employees/',
        'photos/chat/',
        'photo/payment_proof/',
    ];

    private const PUBLIC_PREFIXES = [
        'blogs/',
        'documentation/',
    ];

    public function isAllowedSensitivePath(string $path): bool
    {
        return $this->isSafeRelativePath($path)
            && $this->hasPrefix($path, self::SENSITIVE_PREFIXES);
    }

    public function isAllowedPublicPath(string $path): bool
    {
        return $this->isSafeRelativePath($path)
            && $this->hasPrefix($path, self::PUBLIC_PREFIXES);
    }

    public function canAccess(mixed $user, string $path): bool
    {
        if ($user instanceof EmployeeModel) {
            return \in_array(
                $user->getAttribute('role'),
                ['admin', 'activity', 'billing'],
                true,
            );
        }

        if (! $user instanceof ParentModel) {
            return false;
        }

        $parentCode = $user->getAttribute('parent_code');
        $childOwnsPath = ChildModel::where('parent_code', $parentCode)
            ->where(function ($query) use ($path) {
                $query->where('birth_certificate', $path)
                    ->orWhere('family_card', $path)
                    ->orWhere('photo', $path);
            })
            ->exists();

        if ($childOwnsPath) {
            return true;
        }

        $childCodes = ChildModel::where('parent_code', $parentCode)
            ->pluck('child_code');

        return PickupModel::whereIn('child_code', $childCodes)
            ->where('photo', $path)
            ->exists()
            || ChatMessageModel::where('parent_code', $parentCode)
                ->where('photo', $path)
                ->exists()
            || PaymentModel::whereIn('child_code', $childCodes)
                ->where('payment_proof', $path)
                ->exists()
            || EmployeeModel::where('photo', $path)->exists()
            || $user->getAttribute('photo') === $path;
    }

    private function isSafeRelativePath(string $path): bool
    {
        return $path !== ''
            && ! str_contains($path, '..')
            && ! str_starts_with($path, '/')
            && ! str_contains($path, "\0");
    }

    private function hasPrefix(string $path, array $prefixes): bool
    {
        foreach ($prefixes as $prefix) {
            if (str_starts_with($path, $prefix)) {
                return true;
            }
        }

        return false;
    }
}
