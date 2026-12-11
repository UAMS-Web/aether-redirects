<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Redirects\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use UAMSWeb\Aether\Redirects\Support\TaggedUrlParameter;

/**
 * Refuses a custom parameter whose name another set of the `parameters` list already
 * writes to the URL (UAMS-Web/aether-redirects#242). A set that is switched off counts.
 * Two sets of one standard parameter are {@see UniqueStandardParameters}'s to report.
 */
final class UniqueParameterNames implements ValidationRule
{
    /**
     * Fail once for each custom name that is not the only use of that name.
     *
     * @param  string  $attribute  The field being validated
     * @param  mixed  $value  The field's whole value: its sets
     * @param  Closure(string): mixed  $fail  Records a failure
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        // Every name written to the URL, and those a custom set typed
        $names = [];
        $custom = [];

        foreach (\is_array($value) ? $value : [] as $set) {
            $type = \is_array($set) ? $set['type'] ?? null : null;

            if ($type === TaggedUrlParameter::CUSTOM_SET) {
                $name = $set['name'] ?? null;

                if (\is_string($name) && $name !== '') {
                    $names[] = $name;
                    $custom[$name] = $name;
                }
            } elseif (\is_string($type) && isset(TaggedUrlParameter::standard()[$type])) {
                $names[] = $type;
            }
        }

        $counts = array_count_values($names);

        foreach ($custom as $name) {
            if ($counts[$name] > 1) {
                $fail(__('The parameter name :name is used more than once.', ['name' => $name]));
            }
        }
    }
}
