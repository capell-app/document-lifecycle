<?php

declare(strict_types=1);

namespace Capell\DocumentLifecycle\Actions;

use Capell\DocumentLifecycle\Data\DocumentPublicationChangeData;
use Capell\DocumentLifecycle\Data\DocumentPublicationComparisonData;
use Capell\DocumentLifecycle\Models\DocumentPublication;
use Capell\DocumentLifecycle\Support\DocumentPublicationSnapshots;
use Generator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/** @method static DocumentPublicationComparisonData run(DocumentPublication $publication) */
final class BuildDocumentPublicationComparisonAction
{
    use AsFake;
    use AsObject;

    public function handle(DocumentPublication $publication): DocumentPublicationComparisonData
    {
        $publication->loadMissing('document');
        Gate::authorize('view', $publication->document);
        $snapshots = new DocumentPublicationSnapshots;
        $previous = $snapshots->previous($publication);
        $before = $snapshots->content($previous);
        $after = $snapshots->content($publication);
        $first = $previous === null;
        $available = $after !== null && ($first || $before !== null);
        [$changes, $truncated] = $available ? $this->preview($before, $after) : [[], false];

        return new DocumentPublicationComparisonData(
            title: $publication->document->title,
            fromVersion: $previous?->version_label,
            fromDate: $previous?->published_at?->toISOString(),
            toVersion: $publication->version_label,
            toDate: $publication->published_at?->toISOString(),
            available: $available,
            firstPublication: $first,
            truncated: $truncated,
            changes: $changes,
        );
    }

    /** @return array{list<DocumentPublicationChangeData>, bool} */
    private function preview(?string $before, ?string $after): array
    {
        $beforeLines = $this->lines($before);
        $afterLines = $this->lines($after);
        $changes = [];
        $truncated = false;
        $line = 0;

        while ($beforeLines->valid() || $afterLines->valid()) {
            $line++;
            $beforeLine = $beforeLines->valid() ? $beforeLines->current() : null;
            $afterLine = $afterLines->valid() ? $afterLines->current() : null;
            if ($beforeLine !== $afterLine) {
                // Inspect one further change, but never collect an unbounded diff.
                if (count($changes) === 200) {
                    return [$changes, true];
                }

                $truncated = $truncated || strlen($beforeLine ?? '') > 2000 || strlen($afterLine ?? '') > 2000;
                $changes[] = new DocumentPublicationChangeData(
                    line: $line,
                    before: $beforeLine === null ? null : Str::limit($beforeLine, 2000),
                    after: $afterLine === null ? null : Str::limit($afterLine, 2000),
                );
            }

            $beforeLines->next();
            $afterLines->next();
        }

        return [$changes, $truncated];
    }

    /** @return Generator<int, string> */
    private function lines(?string $snapshot): Generator
    {
        if ($snapshot === null) {
            return;
        }

        $offset = 0;
        while (($end = strpos($snapshot, "\n", $offset)) !== false) {
            yield substr($snapshot, $offset, $end - $offset);
            $offset = $end + 1;
        }

        yield substr($snapshot, $offset);
    }
}
