<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Redirects\Support;

/**
 * One parameter a tagged URL carries, and where its value comes from
 * (UAMS-Web/aether-redirects#26).
 *
 * The Google Analytics standard parameters have fixed sources, decided on #26:
 * `utm_source` and the parameters named after a cascade step take that step's
 * choice, and `utm_id`, `utm_campaign` and `utm_marketing_tactic` take the request
 * field of the same name, except that `utm_campaign` may instead take a lookup list
 * (UAMS-Web/aether-redirects#242). The `tagged_url_parameters` global holds one ordered
 * list of sets, one per parameter: it chooses which standard parameters a URL carries
 * and in what order, and each custom set names its own source.
 */
final readonly class TaggedUrlParameter
{
    /**
     * The value is the choice made at a cascade step.
     */
    public const string FROM_STEP = 'step';

    /**
     * The value is a request field.
     */
    public const string FROM_REQUEST_FIELD = 'request_field';

    /**
     * The value is the choice made from a lookup list.
     */
    public const string FROM_LIST = 'list';

    /**
     * The value is fixed text.
     */
    public const string FROM_FIXED_VALUE = 'fixed_value';

    /**
     * The set type of a parameter the site names itself.
     */
    public const string CUSTOM_SET = 'custom';

    /**
     * The source choice a custom set stores to read a cascade step's answer,
     * which becomes {@see FROM_STEP}.
     */
    public const string CASCADE_STEP_SOURCE = 'cascade_step';

    /**
     * The input choice a custom set stores to have its request field filled with a date
     * (UAMS-Web/aether-redirects#243).
     */
    public const string DATE_INPUT = 'date';

    /**
     * The request field handles the system fills on a vanity request, which a requester never types
     * (UAMS-Web/aether-redirects#125).
     *
     * A parameter that reads `vanity_url` gets the redirect's own vanity domain and back-half, and one
     * that reads `qr_code` gets `true` on the `-QR` redirect and `false` on any other. A method rather
     * than constants, since PCOV attributes no coverage to a constant's initializer.
     *
     * @return array{vanity: string, qr: string} The handle of each
     */
    public static function reservedFields(): array
    {
        return ['vanity' => 'vanity_url', 'qr' => 'qr_code'];
    }

    /**
     * Whether a request field handle is one the system fills.
     *
     * @param  string  $handle  The handle
     */
    public static function isReserved(string $handle): bool
    {
        $reserved = self::reservedFields();

        return $handle === $reserved['vanity'] || $handle === $reserved['qr'];
    }

    /**
     * The standard parameters, in the order Google lists them, each with its source.
     *
     * A method rather than a constant, so a mutation run sees each entry covered by
     * the tests that read it.
     *
     * @return array<string, array{0: string, 1: string}> The source type and source, by name
     */
    public static function standard(): array
    {
        return [
            'utm_id' => [self::FROM_REQUEST_FIELD, 'utm_id'],
            'utm_source' => [self::FROM_STEP, 'source'],
            'utm_medium' => [self::FROM_STEP, 'medium'],
            'utm_campaign' => [self::FROM_REQUEST_FIELD, 'utm_campaign'],
            'utm_source_platform' => [self::FROM_STEP, 'source_platform'],
            'utm_term' => [self::FROM_STEP, 'term'],
            'utm_content' => [self::FROM_STEP, 'content'],
            'utm_creative_format' => [self::FROM_STEP, 'creative_format'],
            'utm_marketing_tactic' => [self::FROM_REQUEST_FIELD, 'utm_marketing_tactic'],
        ];
    }

    /**
     * @param  string  $name  The parameter's name in the URL
     * @param  string  $from  Where its value comes from, one of the `FROM_*` constants
     * @param  string  $source  The step, request field handle, list id or fixed text it reads
     * @param  string|null  $input  {@see DATE_INPUT} when its request field is filled with a date, else null
     */
    public function __construct(
        public string $name,
        public string $from,
        public string $source,
        public ?string $input = null,
    ) {}

    /**
     * The parameters a tagged URL carries, from the `tagged_url_parameters` global's values.
     *
     * The parameters are in the order of their sets. A set that is switched off, of no
     * known type, or with no source for its source choice is left out, as is a custom
     * set with no usable name.
     *
     * @param  mixed  $sets  The `parameters` value: the Replicator's sets
     * @return list<self> The parameters, in URL order
     */
    public static function fromGlobal(mixed $sets): array
    {
        $parameters = [];

        foreach (\is_array($sets) ? $sets : [] as $set) {
            $parameter = \is_array($set) ? self::fromSet($set) : null;

            if ($parameter instanceof self) {
                $parameters[] = $parameter;
            }
        }

        return $parameters;
    }

    /**
     * The parameter one set defines, or null when the set is off or unusable.
     *
     * @param  array<mixed>  $set  The set
     * @return self|null The parameter
     */
    private static function fromSet(array $set): ?self
    {
        // A set switched off is left out of every new URL.
        if (($set['enabled'] ?? true) === false) {
            return null;
        }

        $type = $set['type'] ?? null;

        if ($type === self::CUSTOM_SET) {
            return self::fromCustomSet($set);
        }

        $standard = \is_string($type) ? self::standard()[$type] ?? null : null;

        if ($standard === null) {
            return null;
        }

        // Only the campaign may be chosen from a list instead of its fixed source.
        if ($type === 'utm_campaign' && ($set['source_type'] ?? null) === self::FROM_LIST) {
            $list = self::firstId($set['list'] ?? null);

            return $list === null ? null : new self($type, self::FROM_LIST, $list);
        }

        return new self($type, ...$standard);
    }

    /**
     * The parameter a custom set defines, or null when it is unusable.
     *
     * @param  array<mixed>  $set  The set
     * @return self|null The parameter
     */
    private static function fromCustomSet(array $set): ?self
    {
        $name = $set['name'] ?? null;

        if (! \is_string($name) || preg_match('/\A[A-Za-z0-9_]+\z/', $name) !== 1) {
            return null;
        }

        // The source field that matches the set's source choice.
        $from = $set['source_type'] ?? self::FROM_LIST;
        $source = match ($from) {
            self::FROM_REQUEST_FIELD => $set['request_field'] ?? null,
            self::FROM_LIST => self::firstId($set['list'] ?? null),
            self::FROM_FIXED_VALUE => $set['fixed_value'] ?? null,
            self::CASCADE_STEP_SOURCE => array_find(TaggedUrlLookup::steps(), static fn (string $step): bool => $step === ($set['cascade_step'] ?? null)),
            default => null,
        };

        if (! \is_string($source) || $source === '') {
            return null;
        }

        // Only a request field has an input to choose.
        $input = $from === self::FROM_REQUEST_FIELD && ($set['input_type'] ?? null) === self::DATE_INPUT ? self::DATE_INPUT : null;

        return new self($name, $from === self::CASCADE_STEP_SOURCE ? self::FROM_STEP : $from, $source, $input);
    }

    /**
     * The first entry id of an entries field value, stored as an id or a list of ids.
     *
     * @param  mixed  $value  The stored value
     * @return string|null The id, or null when none is stored
     */
    public static function firstId(mixed $value): ?string
    {
        if (\is_array($value)) {
            $value = reset($value);
        }

        return \is_string($value) && $value !== '' ? $value : null;
    }
}
