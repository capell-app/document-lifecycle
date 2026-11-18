<?php

declare(strict_types=1);

use Capell\Admin\Enums\NavigationGroupEnum;
use Capell\DocumentLifecycle\Filament\Resources\Documents\DocumentResource;

it('keeps controlled documents under workspace navigation', function (): void {
    expect(DocumentResource::getNavigationGroup())->toBe(NavigationGroupEnum::Business)
        ->and(DocumentResource::getNavigationSort())->toBe(50);
});
