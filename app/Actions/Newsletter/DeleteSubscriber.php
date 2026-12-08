<?php

namespace App\Actions\Newsletter;

use App\Actions\Audit\RecordAuditEvent;
use App\Enums\AuditAction;
use App\Jobs\SyncNewsletterSubscriber;
use App\Models\NewsletterSubscriber;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class DeleteSubscriber
{
    public function __construct(private readonly RecordAuditEvent $audit) {}

    /** The audit entry names the record, never the address. */
    public function handle(NewsletterSubscriber $subscriber, User $actor): void
    {
        DB::transaction(function () use ($subscriber, $actor): void {
            SyncNewsletterSubscriber::dispatch($subscriber->email, false);
            $subscriber->delete();
            $this->audit->handle(AuditAction::NewsletterSubscriberDeleted, $subscriber, $actor, []);
        });
    }
}
