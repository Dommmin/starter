<?php

namespace App\Data\Contact;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
class ContactFormConfiguration extends Data
{
    /** @param list<string> $order
     * @param  list<array{source: string, value: string, target: string, selection: string}>  $rules
     */
    public function __construct(
        #[LiteralTypeScriptType("Array<'name' | 'email' | 'questions' | 'message'>")]
        public array $order = ['name', 'email', 'questions', 'message'],
        public array $rules = [],
    ) {}
}
