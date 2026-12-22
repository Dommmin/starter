<?php

namespace App\Http\Controllers\Admin\Quality;

use App\Http\Controllers\Controller;
use App\Models\Page;
use App\Models\User;
use App\Services\Content\ContentQualityReport;
use App\Services\Seo\SeoAuditStore;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Read-only content checklist of the sections the user may list; fixing
 * happens in the editors, which check their own abilities.
 */
class ContentQualityController extends Controller
{
    public function __invoke(Request $request, ContentQualityReport $report, SeoAuditStore $audits): Response
    {
        /** @var User $user */
        $user = $request->user();

        $data = $report->build($user);
        $data->audit = $audits->latest();
        $data->canRunAudit = $user->can('create', Page::class);

        return Inertia::render('admin/quality/index', $data);
    }
}
