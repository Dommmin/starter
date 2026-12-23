<?php

namespace App\Ai\Tools\Chat\Concerns;

use App\Models\User;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator as ValidatorContract;

/**
 * Validation of the arguments a model sends to a chat write tool, with the
 * rule sets the panel forms use, so the model can never store a value a
 * human editor could not store.
 */
trait ValidatesChatInput
{
    /**
     * The rules of the panel forms read their input from a request; this is
     * the request of the message author holding the arguments of the tool.
     *
     * @param  array<string, mixed>  $input
     */
    protected function ruleRequest(array $input): FormRequest
    {
        $request = FormRequest::create('/', 'POST', $input);
        $request->setUserResolver(fn (): User => $this->context->user);

        return $request;
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  array<string, list<mixed>>  $rules
     */
    protected function validator(array $input, array $rules): ValidatorContract
    {
        return Validator::make($input, $rules);
    }

    /**
     * The first validation message, or null when the input is valid.
     *
     * @param  array<string, mixed>  $input
     * @param  array<string, list<mixed>>  $rules
     */
    protected function firstError(array $input, array $rules): ?string
    {
        $validator = $this->validator($input, $rules);

        return $validator->fails() ? (string) $validator->errors()->first() : null;
    }

    /**
     * The slug to store: the requested one when it is free, otherwise one
     * derived from the title, with a number added while it is taken.
     *
     * @param  array<string, mixed>  $arguments
     * @param  Closure(string): bool  $isFree
     */
    protected function freeSlug(array $arguments, string $title, ?string $stored, Closure $isFree, string $fallback): ?string
    {
        $requested = trim((string) ($arguments['slug'] ?? ''));

        if ($requested !== '') {
            return $isFree($requested) ? $requested : null;
        }

        $base = $stored ?? (Str::slug($title) ?: $fallback);

        if ($isFree($base)) {
            return $base;
        }

        foreach (range(2, 50) as $number) {
            if ($isFree("{$base}-{$number}")) {
                return "{$base}-{$number}";
            }
        }

        return null;
    }
}
