<?php

declare(strict_types=1);

namespace Capell\DocumentLifecycle\Actions;

use Illuminate\Database\Eloquent\Model;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/** @method static string run(?Model $identity, ?string $type, int|string|null $id) */
final class ResolveDocumentAcceptanceIdentityAction
{
    use AsFake;
    use AsObject;

    public function handle(?Model $identity, ?string $type, int|string|null $id): string
    {
        if ($type === null || $id === null) {
            return __('capell-document-lifecycle::navigation.identities.unrecorded');
        }

        $reference = class_basename($type) . ' #' . $id;

        if ($identity === null) {
            return __('capell-document-lifecycle::navigation.identities.missing', ['reference' => $reference]);
        }

        foreach (['name', 'title', 'email'] as $attribute) {
            if (! $identity->hasAttribute($attribute)) {
                continue;
            }

            $label = $identity->getAttribute($attribute);

            if (is_string($label) && trim($label) !== '') {
                return trim($label) . ' (' . $reference . ')';
            }
        }

        return $reference;
    }
}
