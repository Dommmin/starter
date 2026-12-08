<?php

use App\Models\MediaAsset;
use App\Repositories\Media\MediaAssetRepository;
use App\Rules\MarkdownDocument;
use App\Services\Content\MarkdownText;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

beforeEach(function () {
    Storage::fake('public');
});

function markdownValidator(string $markdown): ValidatorContract
{
    return Validator::make(
        ['body_markdown' => $markdown],
        ['body_markdown' => [new MarkdownDocument(app(MarkdownText::class), app(MediaAssetRepository::class))]],
    );
}

test('markdown with an image of a clean dam asset passes', function () {
    $asset = MediaAsset::factory()->withVariants()->create();

    expect(markdownValidator("![A photo](media:{$asset->id})")->passes())->toBeTrue();
});

test('markdown with an image of a quarantined asset fails', function () {
    $clean = MediaAsset::factory()->withVariants()->create();
    $quarantined = MediaAsset::factory()->create(['variants' => $clean->variants]);

    $validator = markdownValidator("![alt](media:{$quarantined->id})");

    expect($validator->fails())->toBeTrue()
        ->and($validator->errors()->get('body_markdown'))->toBe([__('admin.richText.imageInvalid')]);
});

test('markdown with an image of a rejected asset fails', function () {
    $clean = MediaAsset::factory()->withVariants()->create();
    $rejected = MediaAsset::factory()->rejected()->create(['variants' => $clean->variants]);

    $validator = markdownValidator("![alt](media:{$rejected->id})");

    expect($validator->fails())->toBeTrue()
        ->and($validator->errors()->get('body_markdown'))->toBe([__('admin.richText.imageInvalid')]);
});

test('markdown with an image that has no variants fails', function () {
    $asset = MediaAsset::factory()->create(['variants' => null]);

    $validator = markdownValidator("![alt](media:{$asset->id})");

    expect($validator->fails())->toBeTrue()
        ->and($validator->errors()->get('body_markdown'))->toBe([__('admin.richText.imageInvalid')]);
});

test('markdown with an image of a missing asset fails', function () {
    $validator = markdownValidator('![alt](media:999999)');

    expect($validator->fails())->toBeTrue()
        ->and($validator->errors()->get('body_markdown'))->toBe([__('admin.richText.imageInvalid')]);
});

test('markdown with an image address fails', function () {
    $validator = markdownValidator('![alt](https://cdn.example.com/x.png)');

    expect($validator->fails())->toBeTrue()
        ->and($validator->errors()->get('body_markdown'))->toBe([__('admin.richText.imageInvalid')]);
});

test('markdown over the size limit fails', function () {
    $validator = markdownValidator(str_repeat('a', MarkdownDocument::MAX_BYTES + 1));

    expect($validator->fails())->toBeTrue()
        ->and($validator->errors()->get('body_markdown'))->toBe([__('admin.pages.validation.bodyTooLarge')]);
});

test('markdown without images passes', function () {
    expect(markdownValidator("# Title\n\nText with a [link](https://example.com).")->passes())->toBeTrue();
});
