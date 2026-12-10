<?php

namespace App\Actions\Contact;

use App\Actions\Notifications\NotifyPanel;
use App\Enums\LeadReminderDelay;
use App\Enums\LeadStatus;
use App\Enums\PanelNotificationKind;
use App\Mail\ContactReminderMail;
use App\Models\ContactMessage;
use App\Repositories\Settings\SiteSettingsRepository;
use App\Services\Localization\LocalizationConfig;
use Illuminate\Support\Facades\Mail;

/**
 * Remind the contact recipients, in one mail, about messages nobody has taken
 * up, and put each under the bell. Every message is reminded about once; it is
 * marked only after the mail was accepted, so a failed run is repeated.
 */
class RemindAboutUnansweredMessages
{
    /** Longer lists are cut in the mail; the rest follows on the next run. */
    private const int PER_RUN = 20;

    public function __construct(
        private readonly SiteSettingsRepository $siteSettings,
        private readonly LocalizationConfig $localization,
        private readonly NotifyPanel $notifyPanel,
    ) {}

    /**
     * @return int Number of messages reminded about.
     */
    public function handle(): int
    {
        $delay = $this->siteSettings->leadReminderDelay();

        if ($delay === LeadReminderDelay::Off) {
            return 0;
        }

        $messages = ContactMessage::query()
            ->where('lead_status', LeadStatus::New)
            ->whereNull('reminded_at')
            ->where('created_at', '<=', now()->subHours($delay->value))
            ->oldest()
            ->limit(self::PER_RUN)
            ->get(['id', 'created_at']);

        if ($messages->isEmpty()) {
            return 0;
        }

        Mail::to($this->siteSettings->contactRecipients())
            ->locale($this->localization->getAdminDefault())
            ->send(new ContactReminderMail(array_values($messages->all())));

        ContactMessage::query()->whereKey($messages->modelKeys())->update(['reminded_at' => now()]);

        foreach ($messages as $message) {
            $this->notifyPanel->handle(PanelNotificationKind::ContactUnanswered, $message->id);
        }

        return $messages->count();
    }
}
