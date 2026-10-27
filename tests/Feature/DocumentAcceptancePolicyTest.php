<?php

declare(strict_types=1);

use Capell\DocumentLifecycle\Models\DocumentAcceptance;
use Capell\DocumentLifecycle\Policies\DocumentAcceptancePolicy;
use Capell\Tests\Fixtures\Models\User;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Permission;

it('resolves acceptance viewing through the existing document permission', function (): void {
    $user = User::factory()->create();
    $record = new DocumentAcceptance;

    expect(Gate::getPolicyFor(DocumentAcceptance::class))->toBeInstanceOf(DocumentAcceptancePolicy::class)
        ->and(Gate::forUser($user)->allows('viewAny', DocumentAcceptance::class))->toBeFalse()
        ->and(Gate::forUser($user)->allows('view', $record))->toBeFalse();

    Permission::findOrCreate('View:Document');
    $user->givePermissionTo('View:Document');

    expect(Gate::forUser($user)->allows('viewAny', DocumentAcceptance::class))->toBeTrue()
        ->and(Gate::forUser($user)->allows('view', $record))->toBeTrue()
        ->and(Gate::forUser($user)->allows('update', $record))->toBeFalse()
        ->and(Gate::forUser($user)->allows('delete', $record))->toBeFalse();
});
