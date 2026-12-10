{{-- Plain-text reminder; no personal data. --}}
{!! __('admin.contact_reminder.intro') !!}

@foreach ($messages as $message)
- {{ $message->created_at?->toDateString() }}: {{ route('admin.contact.show', $message->id) }}
@endforeach

{!! __('admin.contact_reminder.outro') !!}
