<?php

declare(strict_types=1);

namespace Capell\DocumentLifecycle\Data;

use Spatie\LaravelData\Data;

final class DocumentReAcceptanceSettingsData extends Data
{
    /**
     * @param  list<string>  $documents
     * @param  list<string>  $routes
     * @param  list<string>  $paths
     */
    public function __construct(
        public bool $enabled,
        public ?string $guard,
        public array $documents,
        public array $routes,
        public array $paths,
    ) {}

    public static function configured(): self
    {
        $guard = config('capell-document-lifecycle.reacceptance.guard');

        return new self(
            enabled: config('capell-document-lifecycle.reacceptance.enabled', false) === true,
            guard: is_string($guard) && $guard !== '' ? $guard : null,
            documents: self::strings(config('capell-document-lifecycle.reacceptance.documents', [])),
            routes: self::strings(config('capell-document-lifecycle.reacceptance.routes', [])),
            paths: self::strings(config('capell-document-lifecycle.reacceptance.paths', [])),
        );
    }

    /** @return list<string> */
    private static function strings(mixed $value): array
    {
        return is_array($value)
            ? array_values(array_filter($value, static fn (mixed $item): bool => is_string($item) && $item !== ''))
            : [];
    }
}
