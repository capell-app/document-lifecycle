<?php

declare(strict_types=1);

namespace Capell\DocumentLifecycle\Actions;

use Capell\DocumentLifecycle\Enums\DocumentStatusEnum;
use Capell\DocumentLifecycle\Models\Document;
use Illuminate\Database\Eloquent\Model;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/** @method static ?Document run(Model $user, list<string> $documentKeys) */
final class ResolveRequiredDocumentAcceptanceAction
{
    use AsFake;
    use AsObject;

    /** @param list<string> $documentKeys */
    public function handle(Model $user, array $documentKeys): ?Document
    {
        foreach ($documentKeys as $key) {
            $document = Document::query()->where('key', $key)->where('status', DocumentStatusEnum::Active)->first();

            if ($document instanceof Document && RequiresDocumentReAcceptanceAction::run($document, $user)) {
                return $document;
            }
        }

        return null;
    }
}
