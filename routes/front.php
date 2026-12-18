<?php

use App\Http\Controllers\Booking\BookingController;
use App\Http\Controllers\Comments\CommentController;
use App\Http\Controllers\Comments\CommentParticipantController;
use App\Http\Controllers\Contact\ContactMessageController;
use App\Http\Controllers\Content\HomeController;
use App\Http\Controllers\Content\PublicArticleController;
use App\Http\Controllers\Content\PublicProjectController;
use App\Http\Controllers\Content\PublicServiceController;
use App\Http\Controllers\LeadMagnets\LeadMagnetDownloadController;
use App\Http\Controllers\LeadMagnets\LeadMagnetRequestController;
use App\Http\Controllers\LeadMagnets\PublicLeadMagnetController;
use App\Http\Controllers\Newsletter\NewsletterActionController;
use App\Http\Controllers\Newsletter\NewsletterSubscriptionController;
use App\Http\Controllers\Reactions\ReactionController;
use App\Http\Controllers\Search\PublicSearchController;
use App\Http\Requests\Admin\Pages\PageTranslationRules;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');

Route::get('/articles', [PublicArticleController::class, 'index'])->name('articles.index');
Route::get('/articles/{slug}', [PublicArticleController::class, 'show'])
    ->where('slug', PageTranslationRules::SLUG_ROUTE_PATTERN)
    ->name('articles.show');

// Reader comments: signed in with a verified address, module on.
Route::middleware(['module:comments', 'auth', 'verified'])->group(function () {
    Route::post('/articles/{slug}/comments', [CommentController::class, 'store'])
        ->where('slug', PageTranslationRules::SLUG_ROUTE_PATTERN)
        ->middleware('throttle:comments')
        ->name('comments.store');
    Route::get('/articles/{slug}/comments/participants', CommentParticipantController::class)
        ->where('slug', PageTranslationRules::SLUG_ROUTE_PATTERN)
        ->middleware('throttle:60,1')
        ->name('comments.participants');
    Route::delete('/comments/{comment}', [CommentController::class, 'destroy'])
        ->whereNumber('comment')
        ->name('comments.destroy');
});

// Likes and dislikes: signed in with a verified address, module on.
Route::middleware(['module:reactions', 'auth', 'verified', 'throttle:reactions'])->group(function () {
    Route::put('/articles/{slug}/reaction', [ReactionController::class, 'article'])
        ->where('slug', PageTranslationRules::SLUG_ROUTE_PATTERN)
        ->name('reactions.article');
    Route::put('/comments/{comment}/reaction', [ReactionController::class, 'comment'])
        ->whereNumber('comment')
        ->name('reactions.comment');
});

Route::get('/services', [PublicServiceController::class, 'index'])->name('services.index');
Route::get('/services/{slug}', [PublicServiceController::class, 'show'])
    ->where('slug', PageTranslationRules::SLUG_ROUTE_PATTERN)
    ->name('services.show');

Route::get('/projects', [PublicProjectController::class, 'index'])->name('projects.index');
Route::get('/projects/{slug}', [PublicProjectController::class, 'show'])
    ->where('slug', PageTranslationRules::SLUG_ROUTE_PATTERN)
    ->name('projects.show');

// Public search: results page and as-you-type suggestions (module on).
Route::middleware(['module:search', 'throttle:search'])->group(function () {
    Route::get('/search', [PublicSearchController::class, 'index'])->name('search.index');
    Route::get('/search/suggestions', [PublicSearchController::class, 'suggestions'])->name('search.suggestions');
});

// app:make-resource: public routes

Route::post('/newsletter-subscriptions', [NewsletterSubscriptionController::class, 'store'])
    ->middleware('throttle:5,1')
    ->name('newsletter.store');

// Signed links of the newsletter mails (module on).
Route::middleware(['module:newsletter', 'signed', 'throttle:30,1'])
    ->prefix('newsletter-subscriptions/{subscriber}')
    ->group(function () {
        Route::get('/confirm', [NewsletterActionController::class, 'showConfirm'])->whereNumber('subscriber')->name('newsletter.confirm');
        Route::post('/confirm', [NewsletterActionController::class, 'confirm'])->whereNumber('subscriber');
        Route::get('/unsubscribe', [NewsletterActionController::class, 'showUnsubscribe'])->whereNumber('subscriber')->name('newsletter.unsubscribe');
        Route::post('/unsubscribe', [NewsletterActionController::class, 'unsubscribe'])->whereNumber('subscriber');
        Route::get('/download', [NewsletterActionController::class, 'download'])->whereNumber('subscriber')->name('newsletter.download');
    });

// Materials offered for a newsletter sign-up (module on).
Route::middleware('module:lead_magnets')->group(function () {
    Route::get('/materials/{slug}', [PublicLeadMagnetController::class, 'show'])
        ->where('slug', PageTranslationRules::SLUG_ROUTE_PATTERN)
        ->name('lead-magnets.show');

    Route::post('/lead-magnet-requests', [LeadMagnetRequestController::class, 'store'])
        ->middleware('throttle:5,1')
        ->name('lead-magnets.store');

    Route::get('/newsletter-subscriptions/{subscriber}/materials/{magnet:slug}', [LeadMagnetDownloadController::class, 'show'])
        ->whereNumber('subscriber')
        ->middleware(['signed', 'throttle:30,1'])
        ->name('lead-magnets.download');
});

Route::get('/book-appointment', BookingController::class)->name('booking');

// Not `/contact`: first path segments of routes are reserved page slugs, and
// editors should be able to publish a CMS page called "contact".
Route::post('/contact-messages', [ContactMessageController::class, 'store'])
    ->middleware('throttle:contact')
    ->name('contact.store');
