<?php

use App\Http\Controllers\AdvertiserContactRequestController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ListingController;
use App\Http\Controllers\ListingFavoriteController;
use App\Http\Controllers\ListingReportController;
use App\Http\Controllers\ManagePropertyController;
use App\Http\Controllers\MarketplaceNotificationController;
use App\Http\Controllers\OrganizationApplicationController;
use App\Http\Controllers\OrganizationContextController;
use App\Http\Controllers\OrganizationController;
use App\Http\Controllers\OrganizationInvitationController;
use App\Http\Controllers\OrganizationMemberController;
use App\Http\Controllers\OrganizationWorkspaceController;
use App\Http\Controllers\PersonalOwnerController;
use App\Http\Controllers\PreferenceController;
use App\Http\Controllers\PropertyAssignmentController;
use App\Http\Controllers\PropertyController;
use App\Http\Controllers\PropertyMediaController;
use App\Http\Controllers\PublicListingController;
use App\Http\Controllers\RecommendedListingController;
use App\Http\Controllers\ReferenceDataController;
use App\Http\Controllers\SentContactRequestController;
use App\Http\Controllers\UpdateMeController;
use App\Http\Controllers\VerificationController;
use App\Http\Middleware\PrivateResponse;
use App\Models\ContactRequest;
use App\Models\ListingFavorite;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware('throttle:60,1')->group(function () {
    Route::middleware(['marketplace.auth', PrivateResponse::class])
        ->where(['listing' => '[1-9][0-9]{0,17}', 'contactRequest' => '[1-9][0-9]{0,17}'])
        ->group(function () {
            Route::prefix('me/favorites')->middleware('can:manage,'.ListingFavorite::class)->controller(ListingFavoriteController::class)->group(function () {
                Route::get('/', 'index')->name('favorites.index');
                Route::get('status', 'status')->name('favorites.status');
                Route::put('{listing}', 'store');
                Route::delete('{listing}', 'destroy');
            });
            Route::prefix('me/contact-requests')->middleware('can:seeker,'.ContactRequest::class)->controller(SentContactRequestController::class)->group(function () {
                Route::get('/', 'index')->name('contacts.sent');
                Route::post('/', 'store')->middleware('throttle:contact-requests')->name('contacts.store');
                Route::get('{contactRequest}', 'show');
            });
            Route::prefix('advertiser/contact-requests')->controller(AdvertiserContactRequestController::class)->group(function () {
                Route::get('/', 'index')->name('contacts.inbox');
                Route::get('{contactRequest}', 'show');
                Route::post('{contactRequest}/decision', 'decision');
                Route::patch('{contactRequest}/status', 'status')->name('contacts.status');
                Route::post('{contactRequest}/notes', 'note')->name('contacts.notes');
            });
        });

    Route::middleware(['marketplace.auth', PrivateResponse::class])
        ->where([
            'verification' => '[1-9][0-9]{0,17}', 'document' => '[1-9][0-9]{0,17}',
            'report' => '[1-9][0-9]{0,17}', 'notification' => '[1-9][0-9]{0,17}',
            'organization' => '[1-9][0-9]{0,17}', 'property' => '[0-9a-fA-F]{8}(?:-[0-9a-fA-F]{4}){3}-[0-9a-fA-F]{12}',
        ])->group(function () {
            Route::controller(VerificationController::class)->group(function () {
                Route::get('me/verifications', 'index')->name('verification.mine');
                Route::get('me/verifications/{verification}', 'show');
                Route::get('verifications/{verification}/documents/{document}', 'download');
                Route::post('me/verifications', 'submit')->middleware('throttle:verifications')->name('verification.submit.user');
                Route::post('organizations/{organization}/verifications', 'submit')->middleware('throttle:verifications')->name('verification.submit.organization');
                Route::post('advertiser/properties/{property}/verifications', 'submit')->middleware('throttle:verifications')->name('verification.submit.property');
            });
            Route::controller(ListingReportController::class)->group(function () {
                Route::get('me/reports', 'index')->name('report.mine');
                Route::get('me/reports/{report}', 'show');
                Route::post('me/reports', 'submit')->middleware('throttle:listing-reports')->name('report.submit');
            });
            Route::controller(MarketplaceNotificationController::class)->group(function () {
                Route::get('me/notifications', 'index');
                Route::get('me/notifications/unread-count', 'unread');
                Route::post('me/notifications/read-all', 'readAll');
                Route::patch('me/notifications/{notification}/read', 'read');
            });
        });

    Route::prefix('advertiser/personal')->middleware(['marketplace.auth', PrivateResponse::class])
        ->controller(PersonalOwnerController::class)->group(function () {
            Route::get('overview', 'overview');
            Route::get('listings', 'listingIndex');
            Route::get('listings/{listing}', 'listingShow')->where('listing', '[1-9][0-9]{0,17}');
            Route::get('properties', 'propertyIndex');
            Route::get('properties/{property}', 'propertyShow')->whereUuid('property');
            Route::get('locations/{location}/boundary', 'boundary')->whereUuid('location');
            Route::get('renewals', 'renewalIndex');
            Route::get('contact-requests', 'contactIndex');
            Route::get('contact-requests/{contactRequest}', 'contactShow')->where('contactRequest', '[1-9][0-9]{0,17}');
            Route::get('properties/{property}/verification', 'propertyVerification')->whereUuid('property');
        });

    Route::patch('me', UpdateMeController::class)->middleware(['spa.auth', PrivateResponse::class]);
    Route::prefix('me/preferences')->middleware(['marketplace.auth', PrivateResponse::class, 'can:manage,App\\Models\\PropertyPreference'])
        ->where(['preference' => '[1-9][0-9]{0,17}'])->controller(PreferenceController::class)->group(function () {
            Route::get('/', 'index');
            Route::post('/', 'store');
            Route::get('{preference}', 'show');
            Route::patch('{preference}', 'update');
            Route::delete('{preference}', 'destroy');
            Route::post('{preference}/set-default', 'setDefault');
        });

    Route::middleware('spa.session')->group(function () {
        Route::post('register', [AuthController::class, 'register'])->middleware('throttle:auth');
        Route::post('login', [AuthController::class, 'login'])->middleware(['throttle:auth', PrivateResponse::class]);
        Route::post('forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:password-reset');
        Route::post('reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:password-reset');
        Route::post('employee-invitations/inspect', [OrganizationInvitationController::class, 'inspect'])->middleware('throttle:organization-invite-response');
        Route::post('employee-invitations/register', [OrganizationInvitationController::class, 'register'])->middleware('throttle:auth');
        Route::post('employee-invitations/decline', [OrganizationInvitationController::class, 'decline'])->middleware('throttle:organization-invite-response');
    });

    Route::get('email/verify/{id}/{hash}', [AuthController::class, 'verify'])
        ->whereNumber('id')->middleware('signed')->name('verification.verify');

    Route::middleware('spa.auth')->group(function () {
        Route::post('logout', [AuthController::class, 'logout']);
        Route::get('me', [AuthController::class, 'me'])->middleware(PrivateResponse::class);
        Route::post('email/verification-notification', [AuthController::class, 'resendVerification'])
            ->middleware('throttle:6,1')->name('verification.send');
    });

    Route::middleware('marketplace.auth')
        ->where(['organization' => '[1-9][0-9]{0,17}', 'membership' => '[1-9][0-9]{0,17}', 'application' => '[1-9][0-9]{0,17}'])
        ->scopeBindings()->group(function () {
            Route::get('organizations', [OrganizationController::class, 'index']);
            Route::post('organizations', [OrganizationApplicationController::class, 'store'])->middleware(['throttle:organization-application', PrivateResponse::class]);
            Route::prefix('organizations/{organization}')->middleware(PrivateResponse::class)
                ->controller(OrganizationWorkspaceController::class)->group(function () {
                    Route::get('dashboard', 'dashboard');
                    Route::get('properties', 'properties');
                    Route::get('listings', 'listings');
                    Route::get('renewals', 'renewals');
                    Route::get('verifications', 'verifications');
                    Route::get('contact-requests', 'contacts');
                });
            Route::get('organizations/{organization}', [OrganizationController::class, 'show']);
            Route::patch('organizations/{organization}', [OrganizationController::class, 'update']);
            Route::get('organizations/{organization}/members', [OrganizationMemberController::class, 'index']);
            Route::patch('organizations/{organization}/members/{membership}', [OrganizationMemberController::class, 'update']);
            Route::get('organizations/{organization}/invitations', [OrganizationInvitationController::class, 'index']);
            Route::post('organizations/{organization}/invitations', [OrganizationInvitationController::class, 'store'])->middleware('throttle:organization-invite');
            Route::post('invitations/accept', [OrganizationInvitationController::class, 'accept'])->middleware('throttle:organization-invite-response');
            Route::post('invitations/reject', [OrganizationInvitationController::class, 'reject'])->middleware('throttle:organization-invite-response');
            Route::get('organization-applications', [OrganizationApplicationController::class, 'index'])->middleware(PrivateResponse::class);
            Route::get('me/organization-context', [OrganizationContextController::class, 'show']);
            Route::delete('me/organization-context', [OrganizationContextController::class, 'destroy']);
            Route::post('organizations/{organization}/switch', [OrganizationContextController::class, 'select']);
        });

    Route::get('properties', [PropertyController::class, 'index']);
    Route::get('properties/{id}', [PropertyController::class, 'show'])->whereUuid('id');

    Route::get('listings', [PublicListingController::class, 'index']);
    Route::get('listings/map', [PublicListingController::class, 'map'])->name('listings.map');
    Route::get('me/recommended-listings', RecommendedListingController::class)->middleware(['marketplace.auth', PrivateResponse::class, 'can:manage,App\Models\PropertyPreference']);
    Route::get('listings/{slug}', [PublicListingController::class, 'show'])->where('slug', '[a-z0-9-]{1,160}');
    Route::get('listings/{slug}/media/{media}/{variant}', [PropertyMediaController::class, 'publicFile'])
        ->where('slug', '[a-z0-9-]{1,160}')->whereUuid('media')->whereIn('variant', ['display', 'thumbnail'])->name('listings.media.file');

    Route::middleware('marketplace.auth')
        ->where(['listing' => '[1-9][0-9]{0,17}', 'renewal' => '[1-9][0-9]{0,17}', 'membership' => '[1-9][0-9]{0,17}'])
        ->controller(ListingController::class)->group(function () {
            Route::prefix('advertiser/listings')->group(function () {
                Route::get('/', 'index');
                Route::post('/', 'store');
                Route::get('{listing}', 'show');
                Route::patch('{listing}', 'update');
                Route::delete('{listing}', 'destroy');
                Route::post('{listing}/submit', 'submit');
                Route::post('{listing}/renew', 'renew');
                Route::post('{listing}/{decision}', 'retire')->whereIn('decision', ['archive', 'close']);
                Route::get('{listing}/history/{kind?}', 'history')->whereIn('kind', ['status', 'prices', 'reviews', 'renewals', 'assignments']);
                Route::match(['PUT', 'DELETE'], '{listing}/assignments/{membership}', 'assignment');
            });
        });

    Route::prefix('admin')->middleware(['platform.auth', PrivateResponse::class])
        ->where([
            'listing' => '[1-9][0-9]{0,17}', 'renewal' => '[1-9][0-9]{0,17}',
            'verification' => '[1-9][0-9]{0,17}', 'report' => '[1-9][0-9]{0,17}', 'application' => '[1-9][0-9]{0,17}',
        ])->group(function () {
            Route::controller(VerificationController::class)->group(function () {
                Route::get('verifications', 'index')->name('verification.admin.index');
                Route::get('verifications/{verification}', 'show')->name('verification.admin.show');
                Route::post('verifications/{verification}/{decision}', 'review')
                    ->whereIn('decision', ['approve', 'reject', 'revoke'])->name('verification.review');
            });
            Route::controller(ListingReportController::class)->group(function () {
                Route::get('reports', 'index')->name('report.admin.index');
                Route::get('reports/{report}', 'show')->name('report.admin.show');
                Route::patch('reports/{report}/status', 'review')->name('report.review');
            });
            Route::get('audit-logs', [MarketplaceNotificationController::class, 'audit']);
            Route::get('organization-applications', [OrganizationApplicationController::class, 'reviewQueue']);
            Route::post('organization-applications/{application}/decision', [OrganizationApplicationController::class, 'review']);
            Route::controller(ListingController::class)->group(function () {
                Route::get('listings/{listing}/media', [PropertyMediaController::class, 'reviewImages'])->name('listings.admin.media');
                Route::get('listings/{listing}/media/{media}/{variant}', [PropertyMediaController::class, 'reviewFile'])
                    ->whereUuid('media')->whereIn('variant', ['display', 'thumbnail'])->name('listings.admin.media.file');
                Route::get('listings', 'adminIndex');
                Route::get('renewals', 'adminRenewals');
                Route::post('listings/{listing}/{decision}', 'review')->whereIn('decision', ['approve', 'reject', 'suspend'])->name('listings.admin.review');
                Route::post('renewals/{renewal}/{decision}', 'reviewRenewal')->whereIn('decision', ['approve', 'reject'])->name('listings.admin.renewal');
            });
        });

    Route::middleware('marketplace.auth')
        ->where(['property' => '[0-9a-fA-F]{8}(?:-[0-9a-fA-F]{4}){3}-[0-9a-fA-F]{12}', 'membership' => '[1-9][0-9]{0,17}'])
        ->prefix('advertiser/properties')->group(function () {
            Route::get('/', [ManagePropertyController::class, 'index']);
            Route::post('/', [ManagePropertyController::class, 'store']);
            Route::get('{property}', [ManagePropertyController::class, 'show']);
            Route::patch('{property}', [ManagePropertyController::class, 'update']);
            Route::delete('{property}', [ManagePropertyController::class, 'destroy']);
            Route::put('{property}/assignments/{membership}', [PropertyAssignmentController::class, 'update']);
            Route::delete('{property}/assignments/{membership}', [PropertyAssignmentController::class, 'destroy']);
            Route::prefix('{property}/media')->controller(PropertyMediaController::class)->group(function () {
                Route::get('/', 'index');
                Route::post('/', 'store');
                Route::put('reorder', 'reorder')->name('properties.media.reorder');
                Route::patch('{media}', 'update')->whereUuid('media');
                Route::delete('{media}', 'destroy')->whereUuid('media');
                Route::put('{media}/cover', 'cover')->whereUuid('media');
                Route::get('{media}/{variant}', 'privateFile')->whereUuid('media')
                    ->whereIn('variant', ['display', 'thumbnail'])->name('properties.media.file');
            });
        });

    Route::controller(ReferenceDataController::class)->group(function () {
        Route::get('countries', 'countries');
        Route::get('locations', 'locations');
        Route::get('currencies', 'currencies');
        Route::get('property-types', 'propertyTypes');
        Route::get('property-types/{id}/attributes', 'propertyTypeAttributes')->whereNumber('id');
        Route::get('amenities', 'amenities');
    });
});
