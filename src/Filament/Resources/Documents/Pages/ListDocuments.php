<?php

declare(strict_types=1);

namespace Capell\DocumentLifecycle\Filament\Resources\Documents\Pages;

use Capell\DocumentLifecycle\Enums\DocumentStatusEnum;
use Capell\DocumentLifecycle\Filament\Resources\Documents\DocumentResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use Override;

final class ListDocuments extends ListRecords
{
    protected static string $resource = DocumentResource::class;

    /** @return array<string, Tab> */
    #[Override]
    public function getTabs(): array
    {
        $reviewDue = static fn (Builder $query): Builder => $query
            ->where('status', DocumentStatusEnum::Active)
            ->whereNotNull('review_due_at')
            ->where('review_due_at', '<=', now());
        $expired = static fn (Builder $query): Builder => $query
            ->where('status', '!=', DocumentStatusEnum::Archived)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now());

        $reviewDueCount = $reviewDue(self::getResource()::getEloquentQuery()->reorder())->count();
        $expiredCount = $expired(self::getResource()::getEloquentQuery()->reorder())->count();

        return [
            'all' => Tab::make(__('capell-document-lifecycle::navigation.tabs.all')),
            'review_due' => Tab::make(__('capell-document-lifecycle::navigation.tabs.review_due'))
                ->badge($reviewDueCount ?: null)
                ->badgeColor('warning')
                ->modifyQueryUsing($reviewDue),
            'expired' => Tab::make(__('capell-document-lifecycle::navigation.tabs.expired'))
                ->badge($expiredCount ?: null)
                ->badgeColor('danger')
                ->modifyQueryUsing($expired),
            'draft' => Tab::make(__('capell-document-lifecycle::navigation.status.draft'))
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', DocumentStatusEnum::Draft)),
        ];
    }

    #[Override]
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label(__('capell-document-lifecycle::navigation.actions.register_document')),
        ];
    }
}
