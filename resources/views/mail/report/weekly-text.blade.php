{{-- Plain-text weekly report; counts and public paths only. --}}
{!! __('admin.weekly_report.title', ['site' => config('app.name')]) !!}
{{ $report['since']->toDateString() }} – {{ $report['until']->toDateString() }}

{!! __('admin.weekly_report.contact.heading') !!}
- {!! __('admin.weekly_report.contact.received', ['count' => $report['contact']['received']]) !!}
@foreach ($report['contact']['channels'] as $channel => $count)
  {!! __('admin.contact.source.channels.'.$channel) !!}: {{ $count }}
@endforeach
@if ($report['contact']['pages'] !== [])
- {!! __('admin.weekly_report.contact.pages') !!}
@foreach ($report['contact']['pages'] as $row)
  {{ $row['path'] }} ({{ $row['count'] }})
@endforeach
@endif
@if ($report['contact']['failed'] > 0)
- {!! __('admin.weekly_report.contact.failed', ['count' => $report['contact']['failed']]) !!}
@endif
@if ($report['newsletter'] !== null)

{!! __('admin.weekly_report.newsletter.heading') !!}
- {!! __('admin.weekly_report.newsletter.new', ['count' => $report['newsletter']['new']]) !!}
- {!! __('admin.weekly_report.newsletter.active', ['count' => $report['newsletter']['active']]) !!}
@endif
@if ($report['comments'] !== null)

{!! __('admin.weekly_report.comments.heading') !!}
- {!! __('admin.weekly_report.comments.pending', ['count' => $report['comments']['pending']]) !!}
@endif

{!! __('admin.weekly_report.not_found.heading') !!}
@if ($report['not_found']['paths'] === 0)
- {!! __('admin.weekly_report.not_found.none') !!}
@else
- {!! __('admin.weekly_report.not_found.paths', ['count' => $report['not_found']['paths']]) !!}
@foreach ($report['not_found']['top'] as $row)
  {{ $row['path'] }} ({{ $row['hits'] }})
@endforeach
@endif

{!! __('admin.weekly_report.backup.heading') !!}
- {!! __('admin.weekly_report.backup.'.$report['backup']['state'], ['hours' => $report['backup']['age_hours']]) !!}

{!! __('admin.weekly_report.operations.heading') !!}
- {!! __('admin.weekly_report.operations.release', ['release' => $report['operations']['release'] ?? __('admin.weekly_report.operations.no_data')]) !!}
- {!! __('admin.weekly_report.operations.starter_version', ['version' => $report['operations']['starter_version'] ?? __('admin.weekly_report.operations.no_data')]) !!}
- {!! __('admin.weekly_report.operations.failed_jobs', ['count' => $report['operations']['failed_jobs'] ?? __('admin.weekly_report.operations.no_data')]) !!}
@if ($report['seo'] !== null)

{!! __('admin.weekly_report.seo.heading') !!}
- {!! __('admin.weekly_report.seo.summary', ['pages' => $report['seo']['pages'], 'blockers' => $report['seo']['blockers'], 'warnings' => $report['seo']['warnings']]) !!}
@foreach ($report['seo']['top'] as $row)
  {{ $row['url'] }}: {{ $row['detail'] }}
@endforeach
@endif
@if ($report['pagespeed'] !== [])

{!! __('admin.weekly_report.pagespeed.heading') !!}
@foreach ($report['pagespeed'] as $row)
- {!! __('admin.weekly_report.pagespeed.line', ['strategy' => $row['strategy'], 'url' => $row['url'], 'score' => $row['score'] ?? '-', 'lcp' => $row['lcp'] ?? '-', 'cls' => $row['cls'] ?? '-']) !!}
@endforeach
@endif
