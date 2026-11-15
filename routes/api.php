<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\RegistController;
use App\Http\Controllers\Api\LoginController;
use App\Http\Controllers\Api\ChildRegistController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\PermissionController;
use App\Http\Controllers\Api\ParentController;
use App\Http\Controllers\Api\ChildDataController;
use App\Http\Controllers\Api\ActivityController;
use App\Http\Controllers\Api\FoodRecordController;
use App\Http\Controllers\Api\MemorizationController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\ContentController;
use App\Http\Controllers\Api\BillingController;
use App\Http\Controllers\Api\EmployeeActivityController;
use App\Http\Controllers\Api\EmployeeLoginController;
use App\Http\Controllers\Api\EmployeeProfileController;
use App\Http\Controllers\Api\AdminController;
use App\Http\Controllers\Api\AttendanceController;
use App\Http\Controllers\Api\ParentHealthController;
use App\Http\Controllers\Api\EmployeeDirectoryController;
use App\Http\Controllers\Api\ParentChatController;
use App\Http\Controllers\Api\ParentPickupController;

Route::post('/register', [RegistController::class, 'register']);
Route::post('/login', [LoginController::class, 'login']);
Route::post('/employee/login', [EmployeeLoginController::class, 'login']);

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/profile', [ParentController::class, 'profile']);
    Route::patch('/profile', [ParentController::class, 'updateProfile']);
    Route::post('/profile/photo', [ParentController::class, 'updatePhoto']);
    Route::patch('/profile/password', [ParentController::class, 'updatePassword']);
    Route::post('/auth/logout-all', [ParentController::class, 'logoutAllDevices']);
    Route::get('/auth/security', [ParentController::class, 'security']);
    Route::get('/auth/sessions', [ParentController::class, 'sessions']);
    Route::delete('/auth/sessions/{token}', [ParentController::class, 'revokeSession']);
    Route::post('/auth/two-factor', [ParentController::class, 'toggleTwoFactor']);
    Route::post('/auth/verify-account', [ParentController::class, 'verifyAccount']);
    Route::get('/notification-preferences', [ParentController::class, 'notificationPreferences']);
    Route::patch('/notification-preferences', [ParentController::class, 'updateNotificationPreferences']);
    Route::post('/register-child', [ChildRegistController::class, 'register_child']);
    Route::get('/children', [ChildDataController::class, 'index']);
    Route::get('/children/{child}', [ChildDataController::class, 'show']);
    Route::get('/children/{child}/health', [ParentHealthController::class, 'show']);
    Route::get('/pickups', [ParentPickupController::class, 'index']);
    Route::post('/pickups', [ParentPickupController::class, 'store']);
    Route::post('/pickups/{pickup}/request', [ParentPickupController::class, 'request']);
    Route::post('/pickups/{pickup}/apply-all', [ParentPickupController::class, 'applyToAll']);
    Route::get('/pickup-history', [ParentPickupController::class, 'history']);
    Route::get('/employees', [EmployeeDirectoryController::class, 'index']);
    Route::get('/activities', [ActivityController::class, 'index']);
    Route::get('/food-records', [FoodRecordController::class, 'index']);
    Route::get('/memorizations', [MemorizationController::class, 'index']);
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::get('/chats', [ParentChatController::class, 'index']);
    Route::post('/chats', [ParentChatController::class, 'store']);
    Route::delete('/chats', [ParentChatController::class, 'clear']);
    Route::patch('/notifications/{notification}/read', [NotificationController::class, 'markAsRead']);
    Route::get('/blogs', [ContentController::class, 'blogs']);
    Route::get('/blogs/bookmarks', [ContentController::class, 'bookmarks']);
    Route::post('/blogs/{blog}/bookmark', [ContentController::class, 'toggleBookmark']);
    Route::get('/documentations', [ContentController::class, 'documentations']);
    Route::get('/attendance/summary', [AttendanceController::class, 'summary']);
    Route::get('/permissions', [PermissionController::class, 'index']);
    Route::post('/permission', [PermissionController::class, 'permission']);
    Route::post('/permissions', [PermissionController::class, 'permission']);
    Route::post('/payments', [PaymentController::class, 'create_payment']);
    Route::post('/payments/{payment}/payment', [PaymentController::class, 'fill_payment']);
    Route::patch('/payments/{payment}/payment', [PaymentController::class, 'fill_payment']);
    Route::get('/payments', [PaymentController::class, 'get_payments']);

    Route::middleware('employee.role:billing')->prefix('billing')->group(function () {
        Route::get('/profile', [EmployeeProfileController::class, 'profile']);
        Route::patch('/profile', [EmployeeProfileController::class, 'updateProfile']);
        Route::get('/security', [EmployeeProfileController::class, 'security']);
        Route::patch('/password', [EmployeeProfileController::class, 'updatePassword']);
        Route::post('/two-factor', [EmployeeProfileController::class, 'toggleTwoFactor']);
        Route::get('/sessions', [EmployeeProfileController::class, 'sessions']);
        Route::post('/logout-all', [EmployeeProfileController::class, 'logoutAll']);
        Route::get('/notification-preferences', [EmployeeProfileController::class, 'preferences']);
        Route::patch('/notification-preferences', [EmployeeProfileController::class, 'updatePreferences']);
    Route::get('/dashboard', [BillingController::class, 'dashboard']);
        Route::get('/children', [BillingController::class, 'children']);
        Route::get('/payments', [BillingController::class, 'index']);
        Route::get('/payments/export', [BillingController::class, 'export']);
        Route::get('/payments/{payment}', [BillingController::class, 'show']);
        Route::post('/payments', [BillingController::class, 'store']);
        Route::patch('/payments/{payment}/approve', [BillingController::class, 'approve']);
        Route::patch('/payments/{payment}/reject', [BillingController::class, 'reject']);
    });

    Route::middleware('employee.role:activity')->prefix('activity')->group(function () {
        Route::get('/dashboard', [EmployeeActivityController::class, 'dashboard']);
        Route::get('/children', [EmployeeActivityController::class, 'children']);
        Route::get('/activities', [EmployeeActivityController::class, 'activities']);
        Route::post('/documentations', [EmployeeActivityController::class, 'storeDocumentation']);
        Route::post('/schedules', [EmployeeActivityController::class, 'storeSchedule']);
        Route::post('/activities', [EmployeeActivityController::class, 'storeActivity']);
        Route::patch('/activities/{activity}', [EmployeeActivityController::class, 'updateActivity']);
        Route::get('/food-records', [EmployeeActivityController::class, 'foodRecords']);
        Route::post('/food-records', [EmployeeActivityController::class, 'storeFoodRecord']);
        Route::get('/memorizations', [EmployeeActivityController::class, 'memorizations']);
        Route::post('/memorizations', [EmployeeActivityController::class, 'storeMemorization']);
        Route::patch('/memorizations/{memorization}', [EmployeeActivityController::class, 'updateMemorization']);
        Route::get('/health-records', [EmployeeActivityController::class, 'healthRecords']);
        Route::get('/health/{child}', [EmployeeActivityController::class, 'health']);
        Route::put('/health/{child}', [EmployeeActivityController::class, 'saveHealth']);
        Route::post('/attendance', [AttendanceController::class, 'store']);
    });

    Route::middleware('employee.role:admin')->prefix('admin')->group(function () {
        Route::get('/dashboard', [AdminController::class, 'dashboard']);
        Route::get('/children', [AdminController::class, 'children']);
        Route::post('/blogs', [AdminController::class, 'storeBlog']);
        Route::post('/attendance', [AdminController::class, 'storeAttendance']);
        Route::get('/last-activities', [AdminController::class, 'lastActivities']);
        Route::get('/permissions', [AdminController::class, 'permissions']);
        Route::get('/permissions/export', [AdminController::class, 'exportPermissions']);
        Route::patch('/permissions/{permission}/review', [AdminController::class, 'reviewPermission']);
        Route::get('/pickups', [AdminController::class, 'pickups']);
        Route::patch('/pickups/{pickup}/picked-up', [AdminController::class, 'markPickedUp']);
        Route::get('/chats', [AdminController::class, 'chats']);
        Route::post('/chats', [AdminController::class, 'sendChat']);
        Route::delete('/chats/{parentCode}', [AdminController::class, 'clearChat']);
        Route::patch('/chats/{message}/read', [AdminController::class, 'markChatRead']);
    });
});



