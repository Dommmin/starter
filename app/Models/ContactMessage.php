<?php

namespace App\Models;

use App\Enums\ContactFieldType;
use App\Enums\ContactMessageCategory;
use App\Enums\ContactMessageStatus;
use App\Enums\ContactWebhookStatus;
use App\Enums\LeadChannel;
use App\Enums\LeadStatus;
use Carbon\CarbonImmutable;
use Database\Factories\ContactMessageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Message submitted through the public contact form (Contact module). The
 * record is the source of truth for delivery; the mail is sent by the
 * `SendContactMessage` job.
 *
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string $message
 * @property string $locale
 * @property ContactMessageStatus $status
 * @property LeadStatus $lead_status
 * @property string|null $internal_notes
 * @property int $attempts
 * @property string|null $last_error
 * @property CarbonImmutable|null $sent_at
 * @property ContactWebhookStatus|null $webhook_status Null when no webhook is configured.
 * @property int $webhook_attempts
 * @property CarbonImmutable|null $webhook_delivered_at
 * @property int|null $contact_form_id Null for messages from before configurable forms.
 * @property array<string, string|bool>|null $fields Extra field values keyed by field key.
 * @property-read ContactForm|null $form
 * @property ContactMessageCategory|null $category AI category; null until classified (stage 6).
 * @property CarbonImmutable|null $classified_at
 * @property string|null $source_page Path of the page with the form; null when the source is unknown.
 * @property string|null $source_landing Path of the first page of the visit.
 * @property string|null $source_referrer Host of the site the visitor came from.
 * @property string|null $source_utm_source
 * @property string|null $source_utm_medium
 * @property string|null $source_utm_campaign
 * @property CarbonImmutable|null $reminded_at When the owner was reminded that nobody had replied.
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['name', 'email', 'message', 'locale', 'status', 'lead_status', 'internal_notes', 'attempts', 'last_error', 'sent_at', 'webhook_status', 'contact_form_id', 'fields', 'source_page', 'source_landing', 'source_referrer', 'source_utm_source', 'source_utm_medium', 'source_utm_campaign', 'reminded_at'])]
class ContactMessage extends Model
{
    /** @use HasFactory<ContactMessageFactory> */
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'pending',
        'lead_status' => 'new',
        'attempts' => 0,
        'webhook_attempts' => 0,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ContactMessageStatus::class,
            'lead_status' => LeadStatus::class,
            'attempts' => 'integer',
            'sent_at' => 'datetime',
            'webhook_status' => ContactWebhookStatus::class,
            'webhook_attempts' => 'integer',
            'webhook_delivered_at' => 'datetime',
            'contact_form_id' => 'integer',
            'fields' => 'array',
            'category' => ContactMessageCategory::class,
            'classified_at' => 'datetime',
            'reminded_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<ContactForm, $this>
     */
    public function form(): BelongsTo
    {
        return $this->belongsTo(ContactForm::class, 'contact_form_id');
    }

    /** Null for messages stored without any information about their source. */
    public function sourceChannel(): ?LeadChannel
    {
        $hasCampaign = $this->source_utm_source !== null
            || $this->source_utm_medium !== null
            || $this->source_utm_campaign !== null;

        if (! $hasCampaign && $this->source_page === null && $this->source_referrer === null) {
            return null;
        }

        return LeadChannel::fromSource($this->source_referrer, $hasCampaign);
    }

    /** The campaign as `source / medium / name`, leaving out what is unknown. */
    public function sourceCampaign(): ?string
    {
        $parts = array_filter(
            [$this->source_utm_source, $this->source_utm_medium, $this->source_utm_campaign],
            fn (?string $part): bool => $part !== null,
        );

        return $parts === [] ? null : implode(' / ', $parts);
    }

    /**
     * Extra values as display rows in the locale: the field label (the key
     * when the field was removed since), the option label of a select and
     * yes/no for a checkbox. Requires `form.fields` to be loaded.
     *
     * @return list<array{label: string, value: string}>
     */
    public function extraFieldRows(string $locale, string $fallback): array
    {
        $fields = $this->form?->fields->keyBy('key');
        $rows = [];

        foreach ($this->fields ?? [] as $key => $value) {
            /** @var ContactFormField|null $field */
            $field = $fields?->get($key);
            $display = match (true) {
                is_bool($value) => __($value ? 'common.answers.yes' : 'common.answers.no', [], $locale),
                $field?->type === ContactFieldType::Select => self::optionLabel($field, $value, $locale, $fallback),
                default => (string) $value,
            };

            $rows[] = ['label' => $field?->labelIn($locale, $fallback) ?? (string) $key, 'value' => $display];
        }

        return $rows;
    }

    private static function optionLabel(ContactFormField $field, string $value, string $locale, string $fallback): string
    {
        foreach ($field->options ?? [] as $option) {
            if ($option['value'] === $value) {
                return $option['label'][$locale] ?? $option['label'][$fallback] ?? $value;
            }
        }

        return $value;
    }
}
