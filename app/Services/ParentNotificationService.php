<?php

namespace App\Services;

use App\Models\ChildModel;
use App\Models\NotificationModel;
use App\Models\ParentModel;

class ParentNotificationService
{
    public static function personal(
        ChildModel $child,
        string $title,
        string $message,
        string $type,
    ): NotificationModel {
        $parent = ParentModel::where('parent_code', $child->parent_code)->first();
        if ($parent !== null && !self::isEnabled($parent, $type)) {
            return new NotificationModel();
        }

        return NotificationModel::create([
            'parent_code' => $child->parent_code,
            'title' => $title,
            'message' => $message,
            'type' => $type,
        ]);
    }

    public static function general(
        string $title,
        string $message,
        string $type,
    ): void {
        ParentModel::query()->each(function (ParentModel $parent) use ($title, $message, $type) {
            if (!self::isEnabled($parent, $type)) {
                return;
            }

            NotificationModel::firstOrCreate([
                'parent_code' => $parent->parent_code,
                'title' => $title,
                'message' => $message,
                'type' => $type,
            ]);
        });
    }

    public static function personalOnce(
        ChildModel $child,
        string $title,
        string $message,
        string $type,
    ): NotificationModel {
        $parent = ParentModel::where('parent_code', $child->parent_code)->first();
        if ($parent !== null && !self::isEnabled($parent, $type)) {
            return new NotificationModel();
        }

        $existing = NotificationModel::where('parent_code', $child->parent_code)
            ->where('title', $title)
            ->where('message', $message)
            ->where('type', $type)
            ->whereDate('created_at', now()->toDateString())
            ->first();

        return $existing ?? NotificationModel::create([
            'parent_code' => $child->parent_code,
            'title' => $title,
            'message' => $message,
            'type' => $type,
        ]);
    }

    public static function firstName(?string $name): string
    {
        return trim(explode(' ', trim($name ?? ''))[0] ?? 'Anak');
    }

    private static function isEnabled(ParentModel $parent, string $type): bool
    {
        $preferences = $parent->notification_preferences ?? [];

        if (($preferences['push'] ?? true) !== true) {
            return false;
        }

        $preferenceKey = match ($type) {
            'chat', 'message' => 'daycare_message',
            'payment', 'schedule', 'billing' => 'schedule_payment',
            'blog' => 'daycare_information',
            'health', 'food', 'pickup', 'attendance', 'documentation' => 'child_activity',
            default => null,
        };

        return $preferenceKey === null || ($preferences[$preferenceKey] ?? true) === true;
    }
}
