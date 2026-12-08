<?php

namespace App\Http\Controllers\Admin\Quality;

use App\Http\Controllers\Controller;
use App\Models\Page;
use App\Services\Content\ContentQualityReport;
use App\Services\Seo\SeoAuditStore;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Read-only content checklist for every panel user; fixing happens in the
 * editors, which check their own abilities.
 */
class ContentQualityController extends Controller
{
    public function __invoke(Request $request, ContentQualityReport $report, SeoAuditStore $audits): Response
    {
        $data = $report->build();
        $data->audit = $audits->latest();
        $data->canRunAudit = $request->user()?->can('create', Page::class) ?? false;

        return Inertia::render('admin/quality/index', $data);
    }
}
