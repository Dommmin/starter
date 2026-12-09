<?php

namespace App\Enums;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum SeoAuditStatus: string
{
    case Running = 'running';
    case Finished = 'finished';
    case Failed = 'failed';
}
