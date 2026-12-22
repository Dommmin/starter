<?php

namespace App\Http\Controllers\Admin\Newsletter;

use App\Actions\Audit\RecordAuditEvent;
use App\Actions\Newsletter\DeleteSubscriber;
use App\Enums\AuditAction;
use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Newsletter\ListSubscribersRequest;
use App\Models\NewsletterSubscriber;
use App\Models\User;
use App\Support\Csv\CsvCell;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Subscriber list of the panel. Every route checks NewsletterSubscriberPolicy.
 */
class SubscriberController extends Controller
{
    public function index(ListSubscribersRequest $request): Response
    {
        $listQuery = $request->listQuery();
        $validated = $request->validated();

        /** @var User $user */
        $user = $request->user();

        return Inertia::render('admin/newsletter/index', [
            ...$listQuery->payload(
                $listQuery->paginate(NewsletterSubscriber::query(), $validated),
                fn (NewsletterSubscriber $subscriber): array => [
                    'id' => $subscriber->id,
                    'email' => $subscriber->email,
                    'locale' => $subscriber->locale,
                    'status' => $subscriber->status->value,
                    'source' => $subscriber->source,
                    'createdAt' => $subscriber->created_at?->toIso8601String(),
                ],
                $validated,
            ),
            'can' => [
                'export' => $user->can('export', NewsletterSubscriber::class),
                'updateSettings' => $user->can('updateSettings', NewsletterSubscriber::class),
                'delete' => $user->hasPermission(Permission::NewsletterDelete),
            ],
        ]);
    }

    public function export(ListSubscribersRequest $request, RecordAuditEvent $audit): StreamedResponse
    {
        $query = $request->listQuery()->apply(NewsletterSubscriber::query(), $request->validated());

        $audit->handle(AuditAction::ResourceExported, new NewsletterSubscriber, $request->user(), [
            'module' => RecordAuditEvent::change(null, 'newsletter'),
            'rows' => RecordAuditEvent::change(null, (clone $query)->reorder()->count()),
        ]);

        return response()->streamDownload(function () use ($query): void {
            $output = fopen('php://output', 'w');

            if ($output === false) {
                return;
            }

            fwrite($output, "\u{FEFF}");
            fputcsv($output, ['email', 'locale', 'status', 'source', 'consented_at', 'confirmed_at', 'unsubscribed_at'], escape: '');

            foreach ($query->lazy(500) as $subscriber) {
                /** @var NewsletterSubscriber $subscriber */
                fputcsv($output, array_map(CsvCell::safe(...), [
                    $subscriber->email,
                    $subscriber->locale,
                    $subscriber->status->value,
                    $subscriber->source,
                    $subscriber->consented_at->toIso8601String(),
                    $subscriber->confirmed_at?->toIso8601String(),
                    $subscriber->unsubscribed_at?->toIso8601String(),
                ]), escape: '');
            }

            fclose($output);
        }, 'newsletter-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function destroy(Request $request, NewsletterSubscriber $subscriber, DeleteSubscriber $delete): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $delete->handle($subscriber, $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.newsletter.deleted')]);

        return back();
    }
}
