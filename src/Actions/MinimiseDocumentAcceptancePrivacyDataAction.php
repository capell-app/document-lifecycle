<?php

declare(strict_types=1);

namespace Capell\DocumentLifecycle\Actions;

use Capell\DocumentLifecycle\Models\Builders\DocumentAcceptanceBuilder;
use Capell\DocumentLifecycle\Models\DocumentAcceptance;
use Capell\DocumentLifecycle\Support\Privacy\DocumentAcceptanceSubjectQuery;
use Illuminate\Database\Eloquent\Model;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use RuntimeException;

/** @method static int run(Model $subject) */
final class MinimiseDocumentAcceptancePrivacyDataAction
{
    use AsFake;
    use AsObject;

    public function handle(Model $subject): int
    {
        $affected = 0;
        DocumentAcceptanceSubjectQuery::for($subject)->eachById(static function (DocumentAcceptance $acceptance) use (&$affected): void {
            $acceptance->forceFill(array_fill_keys(DocumentAcceptanceBuilder::MINIMISABLE_ATTRIBUTES, null));
            if ($acceptance->isDirty()) {
                throw_unless($acceptance->save(), RuntimeException::class, 'Document acceptance privacy minimisation was refused.');
                $affected++;
            }
        });

        return $affected;
    }
}
