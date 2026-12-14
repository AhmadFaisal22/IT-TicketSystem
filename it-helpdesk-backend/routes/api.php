<?php

use App\Http\Controllers\Api\AssetController;
use App\Http\Controllers\Api\AssetOptionController;
use App\Http\Controllers\Api\AttachmentController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CommentController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\DepartmentController;
use App\Http\Controllers\Api\ForgotPasswordController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\RegisterController;
use App\Http\Controllers\Api\ResourceFileController;
use App\Http\Controllers\Api\SecurityLogController;
use App\Http\Controllers\Api\SlaController;
use App\Http\Controllers\Api\TicketController;
use App\Http\Controllers\Api\UserController;
use App\Http\Middleware\EnsureCurrentSession;
use Illuminate\Support\Facades\Route;

// OAuth + password login
Route::prefix('auth')->group(function () {
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:login');
    Route::post('forgot-password', [ForgotPasswordController::class, 'sendResetLink'])->middleware('throttle:password-reset');
    Route::post('reset-password', [ForgotPasswordController::class, 'resetPassword'])->middleware('throttle:password-reset');
    Route::post('register', [RegisterController::class, 'register'])->middleware('throttle:register');
    Route::post('verify-email', [RegisterController::class, 'verifyEmail'])->middleware('throttle:verify-email');
    Route::get('register/departments', [RegisterController::class, 'departments']);
    Route::get('providers', [AuthController::class, 'providers']);
    Route::get('redirect/microsoft', [AuthController::class, 'redirectToMicrosoft'])->middleware('throttle:sso');
    Route::post('callback/microsoft', [AuthController::class, 'handleMicrosoftCallback'])->middleware('throttle:sso');

    Route::middleware(['auth:sanctum', EnsureCurrentSession::class])->group(function () {
        Route::get('me', [AuthController::class, 'me']);
        Route::post('logout', [AuthController::class, 'logout']);
        Route::patch('locale', [AuthController::class, 'updateLocale']);
        Route::patch('department', [AuthController::class, 'completeDepartment']);
    });
});

// Protected routes
Route::middleware(['auth:sanctum', EnsureCurrentSession::class])->group(function () {
    // Tickets
    // Static path MUST precede tickets/{ticket} so it is not captured as a wildcard.
    Route::get('tickets/export', [TicketController::class, 'export']);
    Route::apiResource('tickets', TicketController::class);
    Route::patch('tickets/{ticket}/status', [TicketController::class, 'updateStatus']);
    Route::patch('tickets/{ticket}/assign', [TicketController::class, 'assign']);

    // Attachments (authorization mirrors the parent ticket/asset)
    Route::get('attachments/{attachment}/download', [AttachmentController::class, 'download']);

    // Comments
    Route::get('tickets/{ticket}/comments', [CommentController::class, 'index']);
    Route::post('tickets/{ticket}/comments', [CommentController::class, 'store']);
    Route::delete('tickets/{ticket}/comments/{comment}', [CommentController::class, 'destroy']);

    // Assets — IT staff; delete is admin-only.
    // Static paths MUST precede assets/{asset} so they are not captured as a wildcard.
    Route::middleware('role:it_staff')->group(function () {
        Route::get('assets', [AssetController::class, 'index']);
        Route::get('assets/meta', [AssetController::class, 'meta']);
        Route::get('assets/next-tag', [AssetController::class, 'nextTag']);
        Route::get('assets/export', [AssetController::class, 'export']);
        Route::post('assets/import', [AssetController::class, 'import']);
        Route::post('assets/bulk', [AssetController::class, 'bulkStore']);
        Route::get('assets/{asset}', [AssetController::class, 'show']);
        Route::post('assets', [AssetController::class, 'store']);
        Route::put('assets/{asset}', [AssetController::class, 'update']);
        Route::patch('assets/{asset}/assign', [AssetController::class, 'assign']);
        Route::patch('assets/{asset}/status', [AssetController::class, 'updateStatus']);
        Route::post('assets/{asset}/attachments', [AssetController::class, 'storeAttachments']);
        Route::delete('assets/{asset}/attachments/{attachment}', [AssetController::class, 'destroyAttachment']);
    });
    Route::delete('assets/{asset}', [AssetController::class, 'destroy'])->middleware('role:admin');

    // Asset options — list: IT staff, manage: admin.
    Route::middleware('role:it_staff')->group(function () {
        Route::get('asset-categories', [AssetOptionController::class, 'categories']);
        Route::get('asset-locations', [AssetOptionController::class, 'locations']);
        Route::get('asset-manufacturers', [AssetOptionController::class, 'manufacturers']);
    });
    Route::middleware('role:admin')->group(function () {
        Route::post('asset-categories', [AssetOptionController::class, 'storeCategory']);
        Route::put('asset-categories/{assetCategory}', [AssetOptionController::class, 'updateCategory']);
        Route::delete('asset-categories/{assetCategory}', [AssetOptionController::class, 'destroyCategory']);
        Route::post('asset-locations', [AssetOptionController::class, 'storeLocation']);
        Route::put('asset-locations/{assetLocation}', [AssetOptionController::class, 'updateLocation']);
        Route::delete('asset-locations/{assetLocation}', [AssetOptionController::class, 'destroyLocation']);
        Route::post('asset-manufacturers', [AssetOptionController::class, 'storeManufacturer']);
        Route::put('asset-manufacturers/{manufacturer}', [AssetOptionController::class, 'updateManufacturer']);
        Route::delete('asset-manufacturers/{manufacturer}', [AssetOptionController::class, 'destroyManufacturer']);
    });

    // All authenticated users can list departments. Only admins manage them.
    Route::get('departments', [DepartmentController::class, 'index']);
    Route::middleware('role:admin')->group(function () {
        Route::post('departments', [DepartmentController::class, 'store']);
        Route::put('departments/{department}', [DepartmentController::class, 'update']);
        Route::delete('departments/{department}', [DepartmentController::class, 'destroy']);
    });

    // Users — it-staff dropdown is open; assignable is IT staff; the rest are admin.
    Route::get('users/it-staff', [UserController::class, 'itStaff']);
    Route::get('users/assignable', [UserController::class, 'assignable'])->middleware('role:it_staff');
    Route::middleware('role:admin')->group(function () {
        Route::get('admin/security-logs', [SecurityLogController::class, 'index']);
        Route::get('admin/security-logs/export', [SecurityLogController::class, 'export']);
        Route::get('users', [UserController::class, 'index']);
        Route::post('users', [UserController::class, 'store']);
        Route::put('users/{user}', [UserController::class, 'update']);
        Route::delete('users/{user}', [UserController::class, 'destroy']);
        Route::patch('users/{user}/toggle-active', [UserController::class, 'toggleActive']);
    });

    // Dashboard (IT staff)
    Route::middleware('role:it_staff')->group(function () {
        Route::get('dashboard/stats', [DashboardController::class, 'stats']);
        Route::get('dashboard/sla', [DashboardController::class, 'sla']);
    });

    // Resource files (admin-managed templates, e.g. onboarding form)
    // download/metadata: any logged-in user; upload/replace: admin.
    Route::get('resources', [ResourceFileController::class, 'index'])->middleware('role:admin');
    Route::get('resources/{key}', [ResourceFileController::class, 'show']);
    Route::get('resources/{key}/download', [ResourceFileController::class, 'download']);
    Route::post('resources/{key}', [ResourceFileController::class, 'store'])->middleware('role:admin');

    // Notifications (the authenticated user's own)
    Route::get('notifications', [NotificationController::class, 'index']);
    Route::get('notifications/unread-count', [NotificationController::class, 'unreadCount']);
    Route::patch('notifications/{id}/read', [NotificationController::class, 'markRead']);
    Route::patch('notifications/mark-all-read', [NotificationController::class, 'markAllRead']);
    Route::delete('notifications/read', [NotificationController::class, 'clearRead']);

    // The same admin boundary applies to SLA changes.
    Route::get('sla-policies', [SlaController::class, 'index']);
    Route::middleware('role:admin')->group(function () {
        Route::post('sla-policies', [SlaController::class, 'store']);
        Route::delete('sla-policies/{slaPolicy}', [SlaController::class, 'destroy']);
    });
});
