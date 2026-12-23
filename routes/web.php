<?php

use App\Actions\ManageVerification;
use App\Enums\AuthorizationPermission;
use App\Http\Controllers\PropertyMediaController;
use App\Http\Controllers\VerificationController;
use App\Http\Middleware\PrivateResponse;
use App\Http\Middleware\RequirePanelAttachmentAccess;
use App\Http\Middleware\RequirePanelSession;
use App\Policies\TrustPolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::prefix('admin/attachments')->middleware([
    'auth:web', RequirePanelSession::class, RequirePanelAttachmentAccess::class,
])->group(function (): void {
    Route::get('listing/{listing}/{media}/{variant}', [PropertyMediaController::class, 'reviewFile'])
        ->where(['listing' => '[1-9][0-9]{0,17}'])->whereUuid('media')->whereIn('variant', ['thumbnail', 'display'])
        ->name('panel.listing-media');
    Route::get('verification/{verification}/{document}', function (
        Request $request, int $verification, int $document,
        VerificationController $controller, ManageVerification $action,
    ) {
        abort_unless(app(TrustPolicy::class)->platform($request->user(), AuthorizationPermission::ReviewVerifications), 403);

        return $controller->download($request, $verification, $document, $action);
    })->where(['verification' => '[1-9][0-9]{0,17}', 'document' => '[1-9][0-9]{0,17}'])
        ->middleware(PrivateResponse::class)->name('panel.verification-document');
});
