<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Redirects\Tests\Support;

use Statamic\Fieldtypes\Text;

/**
 * A stand-in for the `url` fieldtype the site provides.
 *
 * The shared `uamsweb_common` fieldset's `url` field has `type: url`, a fieldtype this package
 * does not have. A text fieldtype stores the same string, which is all this package reads
 * (UAMS-Web/aether-redirects#202).
 */
final class UrlFieldtype extends Text
{
    /**
     * The fieldtype handle the shared fieldset names.
     *
     * @var string
     */
    protected static $handle = 'url';
}
