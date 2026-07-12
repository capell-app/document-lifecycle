<?php

declare(strict_types=1);

namespace Capell\DocumentLifecycle\Data;

use ArrayAccess;
use ArrayIterator;
use Countable;
use Illuminate\Contracts\Support\Arrayable;
use IteratorAggregate;
use Override;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Support\Transformation\TransformationContext;
use Spatie\LaravelData\Support\Transformation\TransformationContextFactory;
use Traversable;

/**
 * @implements ArrayAccess<string, mixed>
 * @implements IteratorAggregate<string, mixed>
 */
final class DocumentPublicationMetadataData extends Data implements ArrayAccess, Countable, IteratorAggregate
{
    /**
     * @param  array<string, mixed>  $values
     */
    public function __construct(private array $values = []) {}

    #[Override]
    public static function from(mixed ...$payloads): static
    {
        $payload = $payloads[0] ?? [];

        if ($payload instanceof self) {
            return $payload;
        }

        if ($payload instanceof Arrayable) {
            $payload = $payload->toArray();
        }

        if (! is_array($payload)) {
            $payload = [];
        }

        return new self($payload);
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    public static function withContentSnapshot(array $metadata, string $snapshot, string $format): self
    {
        return new self([
            ...$metadata,
            'content_snapshot' => $snapshot,
            'content_snapshot_format' => $format,
        ]);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->values[$key] ?? $default;
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->values);
    }

    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function all(): array
    {
        return $this->values;
    }

    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function toArray(): array
    {
        return $this->values;
    }

    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function transform(null|TransformationContextFactory|TransformationContext $transformationContext = null): array
    {
        return $this->values;
    }

    #[Override]
    public function toJson($options = 0): string
    {
        return json_encode($this->values, JSON_THROW_ON_ERROR | (int) $options);
    }

    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function jsonSerialize(): array
    {
        return $this->values;
    }

    #[Override]
    public function offsetExists(mixed $offset): bool
    {
        return is_string($offset) && $this->has($offset);
    }

    #[Override]
    public function offsetGet(mixed $offset): mixed
    {
        return is_string($offset) ? $this->get($offset) : null;
    }

    #[Override]
    public function offsetSet(mixed $offset, mixed $value): void
    {
        if (! is_string($offset)) {
            return;
        }

        $this->values[$offset] = $value;
    }

    #[Override]
    public function offsetUnset(mixed $offset): void
    {
        if (is_string($offset)) {
            unset($this->values[$offset]);
        }
    }

    #[Override]
    public function count(): int
    {
        return count($this->values);
    }

    /**
     * @return Traversable<string, mixed>
     */
    #[Override]
    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->values);
    }
}
