<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Redirects\Support;

/**
 * Walks the tagged URL cascade and composes a request's tagged URL
 * (UAMS-Web/aether-redirects#26).
 *
 * The cascade starts at the channel list. Each later step offers the list named by
 * the deepest choice so far, the channel included, then a list parameter's choice, or
 * the step's generic list when no choice names one ({@see LookupCatalog::listForStep()}).
 *
 * Pure: the host's lists, generic lists and parameters are read into it elsewhere.
 */
final readonly class TaggedUrlComposer
{
    /**
     * @param  LookupCatalog  $catalog  The lookup lists and options
     * @param  string|null  $channelList  The channel list's id, or null when the site names none
     * @param  array<string, string>  $genericLists  Each step's generic list id, by step
     * @param  list<TaggedUrlParameter>  $parameters  The parameters a URL carries, in URL order
     */
    public function __construct(
        private LookupCatalog $catalog,
        private ?string $channelList,
        private array $genericLists,
        private array $parameters,
    ) {}

    /**
     * The options the channel step offers.
     *
     * @return list<LookupOption> The channel list's active options, or none when no list is named
     */
    public function channelOptions(): array
    {
        return $this->channelList === null ? [] : $this->catalog->options($this->channelList);
    }

    /**
     * The list a cascade step offers, given the request's earlier choices.
     *
     * @param  string  $step  A cascade step, one of {@see TaggedUrlLookup::steps()}
     * @param  TaggedUrlRequest  $request  The request so far; choices at this step and later are ignored
     * @return string|null The list id, or null when no choice and no generic list names one
     */
    public function listFor(string $step, TaggedUrlRequest $request): ?string
    {
        return LookupCatalog::listForStep($step, $this->choicesBefore($step, $request), $this->genericLists[$step] ?? null, $this->parameterChoices($request));
    }

    /**
     * The options a cascade step offers, given the request's earlier choices.
     *
     * @param  string  $step  A cascade step, one of {@see TaggedUrlLookup::steps()}
     * @param  TaggedUrlRequest  $request  The request so far
     * @return list<LookupOption> The step's active options, or none when it has no list
     */
    public function optionsFor(string $step, TaggedUrlRequest $request): array
    {
        $list = $this->listFor($step, $request);

        return $list === null ? [] : $this->catalog->options($list);
    }

    /**
     * The cascade steps an enabled parameter reads, in cascade order.
     *
     * A step no parameter reads is never asked for, since its choice would not reach the URL.
     *
     * @return list<string> The step handles
     */
    public function stepsInUse(): array
    {
        $read = [];
        foreach ($this->parameters as $parameter) {
            if ($parameter->from === TaggedUrlParameter::FROM_STEP) {
                $read[$parameter->source] = $parameter->source;
            }
        }

        return array_values(array_filter(TaggedUrlLookup::steps(), static fn (string $step): bool => isset($read[$step])));
    }

    /**
     * The parameters that take their value from a choice in a lookup list outside the cascade.
     *
     * @return list<TaggedUrlParameter> The list-sourced parameters, in URL order
     */
    public function listParameters(): array
    {
        return array_values(array_filter($this->parameters, static fn (TaggedUrlParameter $parameter): bool => $parameter->from === TaggedUrlParameter::FROM_LIST));
    }

    /**
     * The request field handles the enabled parameters read that a requester types.
     *
     * The handles the system fills are left out ({@see TaggedUrlParameter::reservedFields()}).
     *
     * @return list<string> The handles, each once, in URL order
     */
    public function requestFields(): array
    {
        $fields = [];
        foreach ($this->parameters as $parameter) {
            if ($parameter->from === TaggedUrlParameter::FROM_REQUEST_FIELD && ! TaggedUrlParameter::isReserved($parameter->source)) {
                $fields[$parameter->source] = $parameter->source;
            }
        }

        return array_values($fields);
    }

    /**
     * The request fields a requester fills with a date, by handle (UAMS-Web/aether-redirects#243).
     *
     * A field is a date field when any parameter that reads it asks for a date. The handles the
     * system fills are left out, since nobody types them.
     *
     * @return array<string, string> The name of the first parameter that asks for a date, by handle, in URL order
     */
    public function dateFields(): array
    {
        $fields = [];
        foreach ($this->parameters as $parameter) {
            if ($parameter->input === TaggedUrlParameter::DATE_INPUT && ! TaggedUrlParameter::isReserved($parameter->source)) {
                $fields[$parameter->source] ??= $parameter->name;
            }
        }

        return $fields;
    }

    /**
     * The options a lookup list offers, outside the cascade.
     *
     * @param  string  $listId  The list entry's id
     * @return list<LookupOption> The list's active options, in the order a requester sees them
     */
    public function optionsOfList(string $listId): array
    {
        return $this->catalog->options($listId);
    }

    /**
     * The tagged URL for a request.
     *
     * @param  TaggedUrlRequest  $request  The request's choices
     * @return string The destination with every defined parameter that has a value
     */
    public function compose(TaggedUrlRequest $request): string
    {
        $pairs = [];

        foreach ($this->parameters as $parameter) {
            $pairs[] = [$parameter->name, $this->value($parameter, $request)];
        }

        return TaggedUrl::build($request->destination, $pairs, $request->suppressUtm);
    }

    /**
     * A parameter's value for a request.
     *
     * @param  TaggedUrlParameter  $parameter  The parameter
     * @param  TaggedUrlRequest  $request  The request's choices
     * @return string The value, or an empty string when the request gives none
     */
    private function value(TaggedUrlParameter $parameter, TaggedUrlRequest $request): string
    {
        $source = $parameter->source;

        return match ($parameter->from) {
            TaggedUrlParameter::FROM_STEP => $this->optionValue($request->steps[$source] ?? null, $request->custom[$source] ?? null),
            TaggedUrlParameter::FROM_LIST => $this->optionValue($request->lists[$source] ?? null, $request->custom[$source] ?? null),
            TaggedUrlParameter::FROM_REQUEST_FIELD => $this->fieldValue($source, $request),
            default => $source,
        };
    }

    /**
     * A request field's value: what the requester typed, or what the system fills.
     *
     * @param  string  $handle  The request field handle
     * @param  TaggedUrlRequest  $request  The request's choices
     * @return string The value, or an empty string when the request gives none
     */
    private function fieldValue(string $handle, TaggedUrlRequest $request): string
    {
        $reserved = TaggedUrlParameter::reservedFields();

        if ($handle === $reserved['vanity']) {
            return mb_strtolower($request->vanity ?? '');
        }

        if ($handle === $reserved['qr']) {
            return $request->qr === null ? '' : ($request->qr ? 'true' : 'false');
        }

        return trim($request->fields[$handle] ?? '');
    }

    /**
     * The value of a chosen option with any custom value appended, or the custom value alone when
     * no option is chosen (UAMS-Web/aether-redirects#300).
     *
     * @param  string|null  $optionId  The chosen option's id
     * @param  string|null  $custom  The free-text custom value beside it
     * @return string The value, or an empty string when there is nothing chosen or typed, or the chosen option is gone
     */
    private function optionValue(?string $optionId, ?string $custom): string
    {
        if ($optionId === null) {
            return mb_strtolower(trim($custom ?? ''));
        }

        $option = $this->catalog->option($optionId);

        return $option instanceof LookupOption ? TaggedUrl::value($option->value, $custom) : '';
    }

    /**
     * The options chosen from list parameters, in URL order, that still exist.
     *
     * @param  TaggedUrlRequest  $request  The request so far
     * @return list<LookupOption> The chosen options
     */
    private function parameterChoices(TaggedUrlRequest $request): array
    {
        $choices = [];

        foreach ($this->listParameters() as $parameter) {
            $id = $request->lists[$parameter->source] ?? null;
            $option = $id === null ? null : $this->catalog->option($id);

            if ($option instanceof LookupOption) {
                $choices[] = $option;
            }
        }

        return $choices;
    }

    /**
     * The options chosen before a step, the channel first, in cascade order.
     *
     * @param  string  $step  The step being offered
     * @param  TaggedUrlRequest  $request  The request so far
     * @return list<LookupOption> The earlier choices that still exist
     */
    private function choicesBefore(string $step, TaggedUrlRequest $request): array
    {
        $ids = $request->channel === null ? [] : [$request->channel];

        foreach (TaggedUrlLookup::steps() as $earlier) {
            if ($earlier === $step) {
                break;
            }

            if (isset($request->steps[$earlier])) {
                $ids[] = $request->steps[$earlier];
            }
        }

        $choices = [];

        foreach ($ids as $id) {
            $option = $this->catalog->option($id);

            if ($option instanceof LookupOption) {
                $choices[] = $option;
            }
        }

        return $choices;
    }
}
