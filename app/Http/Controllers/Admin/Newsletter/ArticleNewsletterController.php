<?php

namespace App\Http\Controllers\Admin\Newsletter;

use App\Actions\Audit\RecordAuditEvent;
use App\Actions\Newsletter\SendArticleNewsletter;
use App\Enums\AuditAction;
use App\Http\Controllers\Controller;
use App\Models\Article;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class ArticleNewsletterController extends Controller
{
    public function store(Request $request, Article $article, SendArticleNewsletter $send, RecordAuditEvent $audit): RedirectResponse
    {
        $locale = $request->validate(['locale' => ['required', 'string', 'max:10']])['locale'];
        $translation = $article->translation($locale);

        if ($translation === null) {
            throw ValidationException::withMessages(['locale' => __('admin.newsletter.notSendable')]);
        }

        $send->handle($translation);

        $audit->handle(AuditAction::NewsletterSent, $article, $request->user(), [
            'locale' => RecordAuditEvent::change(null, $locale),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.newsletter.queued')]);

        return back();
    }
}
