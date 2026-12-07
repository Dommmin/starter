<?php

namespace App\Data\Admin\Projects;

use App\Data\Content\ContentLocalesData;
use App\Data\Listing\RecordOptionData;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Props of the `admin/projects/create` and `admin/projects/edit` screens.
 */
#[TypeScript]
class ProjectEditorData extends Data
{
    /**
     * @param  list<RecordOptionData>  $servicesOptions  Choices of the services field (at most RecordOptionData::LIMIT).
     * @param  bool  $servicesOptionsTruncated  Whether more services records exist than were sent.
     */
    public function __construct(
        public ProjectFormData $project,
        public ContentLocalesData $locales,
        public ProjectAbilitiesData $can,
        public array $servicesOptions,
        public bool $servicesOptionsTruncated,
    ) {}
}
