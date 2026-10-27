<?php

declare(strict_types=1);

namespace Capell\DocumentLifecycle\Policies;

use Illuminate\Foundation\Auth\User;

/** Acceptance evidence is read-only in the admin. */
final class DocumentAcceptancePolicy
{
    public function __construct(private readonly DocumentPolicy $documents) {}

    public function viewAny(User $user): bool
    {
        return $this->documents->viewAny($user);
    }

    public function view(User $user): bool
    {
        return $this->documents->view($user);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user): bool
    {
        return false;
    }

    public function delete(User $user): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
