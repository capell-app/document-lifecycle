<?php

declare(strict_types=1);

use Capell\Tests\Support\InstalledRuntimeParity;

it('preserves the installed runtime lifecycle contract', function (): void {
    InstalledRuntimeParity::assertPackage('document-lifecycle');
});
