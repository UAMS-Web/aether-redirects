<?php

declare(strict_types=1);

/**
 * Structural rules for the add-on's own code (UAMS-Web/aether-redirects#215).
 *
 * Pest's `arch()` reads the classes a file imports and the functions it names, statically: a class
 * built from a string or called through a variable is not seen. Each rule here passes on the code
 * as it stands and was shown failing on a deliberate violation before it was kept.
 *
 * No rule against the host's `App` namespace is kept: the tests run without a host, no `App` class
 * exists, and every form of `not->toUse('App...')` stayed green on a file importing one.
 *
 * @command  vendor/bin/pest tests/Unit/ArchitectureTest.php
 */
arch('the add-on leaves no debugging call behind')
    ->expect('UAMSWeb\Aether\Redirects')
    ->not->toUse(['dd', 'dump', 'var_dump', 'print_r', 'ray']);

arch('every file in the add-on declares strict types')
    ->expect('UAMSWeb\Aether\Redirects')
    ->toUseStrictTypes();
