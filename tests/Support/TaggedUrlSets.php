<?php

declare(strict_types=1);

/**
 * The `parameters` value of the tagged URL parameters global (UAMS-Web/aether-redirects#242):
 * one set for each named standard parameter, then one for each custom parameter.
 *
 * @param  list<string>  $standard  The standard parameters, in URL order.
 * @param  list<array<string, mixed>>  $custom  Each custom set's fields.
 * @return list<array<string, mixed>>
 */
function taggedSets(array $standard, array $custom = []): array
{
    return [
        ...array_map(static fn (string $type): array => ['type' => $type, 'enabled' => true], $standard),
        ...array_map(static fn (array $fields): array => ['type' => 'custom', 'enabled' => true, ...$fields], $custom),
    ];
}
