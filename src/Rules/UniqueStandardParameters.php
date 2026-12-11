<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Redirects\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use UAMSWeb\Aether\Redirects\Support\TaggedUrlParameter;

/**
 * Refuses a second set of the same standard parameter in the `parameters` list
 * (UAMS-Web/aether-redirects#242). A set that is switched off counts.
 */
final class UniqueStandardParameters implements ValidationRule
{
    /**
     * Fail once for each standard parameter that has more than one set.
     *
     * @param  string  $attribute  The field being validated
     * @param  mixed  $value  The field's whole value: its sets
     * @param  Closure(string): mixed  $fail  Records a failure
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $types = [];

        foreach (\is_array($value) ? $value : [] as $set) {
            $type = \is_array($set) ? $set['type'] ?? null : null;

            if (\is_string($type) && isset(TaggedUrlParameter::standard()[$type])) {
                $types[] = $type;
            }
        }

        foreach (array_count_values($types) as $type => $count) {
            if ($count > 1) {
                $fail(__('The :name parameter is in the list more than once.', ['name' => $type]));
            }
        }
    }
}
