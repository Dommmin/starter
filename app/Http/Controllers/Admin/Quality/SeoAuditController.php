<?php

namespace App\Http\Controllers\Admin\Quality;

use App\Http\Controllers\Controller;
use App\Jobs\RunSeoAudit;
use App\Services\Seo\SeoAuditStore;
use Illuminate\Http\RedirectResponse;

class SeoAuditController extends Controller
{
    public function __invoke(SeoAuditStore $store): RedirectResponse
    {
        $store->markRunning();
        RunSeoAudit::dispatch();

        return to_route('admin.quality.index');
    }
}
