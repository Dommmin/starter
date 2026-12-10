<?php

namespace App\Data\Admin\Contact;

use App\Enums\LeadChannel;
use App\Models\ContactMessage;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Where the sender of a contact message came from.
 */
#[TypeScript]
class ContactMessageSourceData extends Data
{
    public function __construct(
        public LeadChannel $channel,
        public ?string $referrer,
        public ?string $landing,
        public ?string $page,
        public ?string $campaign,
    ) {}

    public static function fromModel(ContactMessage $contactMessage): ?self
    {
        $channel = $contactMessage->sourceChannel();

        return $channel === null ? null : new self(
            channel: $channel,
            referrer: $contactMessage->source_referrer,
            landing: $contactMessage->source_landing,
            page: $contactMessage->source_page,
            campaign: $contactMessage->sourceCampaign(),
        );
    }
}
