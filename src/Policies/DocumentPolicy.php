<?php

declare(strict_types=1);

namespace Capell\DocumentLifecycle\Policies;

use Capell\Admin\Policies\Concerns\ResolvesShieldPermission;
use Capell\Admin\Support\SiteScope;
use Capell\DocumentLifecycle\Models\Document;
use Illuminate\Foundation\Auth\User;
use Throwable;

final class DocumentPolicy
{
    use ResolvesShieldPermission;

    private const string SUBJECT = 'Document';

    public function viewAny(User $user): bool
    {
        return $this->hasAnyPermission($user, ['view_any', 'view']);
    }

    public function view(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->hasPermission($user, 'create');
    }

    public function update(User $user): bool
    {
        return $this->hasPermission($user, 'update');
    }

    public function delete(User $user, ?Document $document = null): bool
    {
        // A document with published versions is evidence for its acceptances; it
        // can be archived but not deleted.
        if ($document instanceof Document && $document->publications()->exists()) {
            return false;
        }

        return $this->hasPermission($user, 'delete');
    }

    public function deleteAny(User $user): bool
    {
        return $this->hasPermission($user, 'delete_any');
    }

    /**
     * @param  list<string>  $abilities
     */
    private function hasAnyPermission(User $user, array $abilities): bool
    {
        if ($this->isSuperAdmin($user)) {
            return true;
        }

        return array_any($abilities, fn (string $ability): bool => $this->hasPermission($user, $ability));
    }

    private function hasPermission(User $user, string $ability): bool
    {
        if ($this->isSuperAdmin($user)) {
            return true;
        }

        try {
            return $user->checkPermissionTo(self::permission($ability, self::SUBJECT));
        } catch (Throwable) {
            return false;
        }
    }

    private function isSuperAdmin(User $user): bool
    {
        try {
            return SiteScope::isGlobalActor($user);
        } catch (Throwable) {
            return false;
        }
    }
}
