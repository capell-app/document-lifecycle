<?php

declare(strict_types=1);

namespace Capell\DocumentLifecycle\Providers;

use Capell\Admin\Data\AdminSurfaceContributionData;
use Capell\Admin\Facades\CapellAdmin;
use Capell\Core\Contracts\Privacy\PrivacySubjectExporter;
use Capell\Core\Facades\CapellCore;
use Capell\Core\Support\Packages\AbstractPackageServiceProvider;
use Capell\Core\Support\Packages\RouteGroupIsolation;
use Capell\Core\Support\Privacy\PrivacySubjectRegistry;
use Capell\Core\Support\TableName;
use Capell\CustomerPortal\Contracts\PortalSelfServiceItemProvider;
use Capell\CustomerPortal\Support\PortalSelfServiceItemRegistry;
use Capell\DocumentLifecycle\Actions\PublishDocumentFromPublishingRevisionAction;
use Capell\DocumentLifecycle\Console\Commands\ArchiveExpiredDocumentsCommand;
use Capell\DocumentLifecycle\Enums\ResourceEnum;
use Capell\DocumentLifecycle\Http\Middleware\RequireDocumentAcceptance;
use Capell\DocumentLifecycle\Models\Document;
use Capell\DocumentLifecycle\Models\DocumentAcceptance;
use Capell\DocumentLifecycle\Models\DocumentPublication;
use Capell\DocumentLifecycle\Policies\DocumentAcceptancePolicy;
use Capell\DocumentLifecycle\Policies\DocumentPolicy;
use Capell\DocumentLifecycle\Policies\DocumentPublicationPolicy;
use Capell\DocumentLifecycle\Support\CustomerPortal\DocumentLifecyclePortalSelfServiceItemProvider;
use Capell\DocumentLifecycle\Support\Privacy\DocumentAcceptancePrivacyContributor;
use Capell\PublishingStudio\Models\PublishingRevision;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Override;
use Spatie\LaravelPackageTools\Package;

final class DocumentLifecycleServiceProvider extends AbstractPackageServiceProvider
{
    public static string $name = 'capell-document-lifecycle';

    public static string $packageName = 'capell-app/document-lifecycle';

    #[Override]
    public function configurePackage(Package $package): void
    {
        $package
            ->name(self::$name)
            ->hasConfigFile('capell-document-lifecycle')
            ->hasTranslations()
            ->hasViews()
            ->hasMigrations([
                '2026_05_10_190868_01_create_document_lifecycle_documents_table',
                '2026_05_10_190868_02_create_document_lifecycle_publications_table',
                '2026_05_10_190868_03_extend_legal_acceptances_for_document_lifecycle',
                '2026_06_06_000001_add_review_dates_to_document_lifecycle_documents_table',
                '2026_07_23_150000_expand_legal_acceptance_subject_ids',
                '2026_09_29_120000_remove_implicit_timestamp_updates_from_document_lifecycle',
                '2026_11_03_130000_restrict_document_deletion_with_publications',
                '2026_11_12_190000_add_acceptance_key_to_legal_acceptances',
            ])
            ->hasCommand(ArchiveExpiredDocumentsCommand::class);
    }

    #[Override]
    protected function isPackageInstalled(): bool
    {
        return CapellCore::isPackageInstalled(self::$packageName);
    }

    #[Override]
    protected function bootInstalledRuntime(): void
    {
        $this
            ->registerAdminResources()
            ->registerPolicies()
            ->registerModels()
            ->registerMorphMap()
            ->registerProtectedTables()
            ->registerCustomerPortalIntegrations()
            ->registerPublishingRevisionListener()
            ->registerAcceptanceRoutes();

        if (interface_exists(PrivacySubjectExporter::class)) {
            $this->app->singleton(DocumentAcceptancePrivacyContributor::class);
            $this->app->tag([DocumentAcceptancePrivacyContributor::class], [PrivacySubjectRegistry::EXPORTER_TAG, PrivacySubjectRegistry::ERASER_TAG]);
        }

        $this->registerSchedule(static function (Schedule $schedule): void {
            $schedule->command('capell:document-lifecycle:archive-expired')
                ->daily()
                ->withoutOverlapping()
                ->onOneServer();
        });
    }

    private function registerPolicies(): self
    {
        Gate::policy(Document::class, DocumentPolicy::class);
        Gate::policy(DocumentAcceptance::class, DocumentAcceptancePolicy::class);
        Gate::policy(DocumentPublication::class, DocumentPublicationPolicy::class);

        return $this;
    }

    private function registerAdminResources(): self
    {
        if (! class_exists(CapellAdmin::class) || ! class_exists(AdminSurfaceContributionData::class)) {
            return $this;
        }

        foreach (ResourceEnum::cases() as $resource) {
            CapellAdmin::contributeToAdminSurface(AdminSurfaceContributionData::resource(
                class: $resource->value,
                group: $resource->name,
            ));
        }

        return $this;
    }

    private function registerModels(): self
    {
        $this->surface()->models([
            Document::class,
            DocumentAcceptance::class,
            DocumentPublication::class,
        ]);

        return $this;
    }

    private function registerMorphMap(): self
    {
        Relation::morphMap([
            'document_lifecycle_document' => Document::class,
            'document_lifecycle_publication' => DocumentPublication::class,
            'document_acceptance' => DocumentAcceptance::class,
        ]);

        return $this;
    }

    private function registerProtectedTables(): self
    {
        CapellCore::registerProtectedTable(TableName::resolve('document_lifecycle_documents'));
        CapellCore::registerProtectedTable(TableName::resolve('document_lifecycle_publications'));
        CapellCore::registerProtectedTable(TableName::resolve('legal_acceptances'));

        return $this;
    }

    private function registerCustomerPortalIntegrations(): self
    {
        if (! class_exists(PortalSelfServiceItemRegistry::class)
            || ! interface_exists(PortalSelfServiceItemProvider::class)) {
            return $this;
        }

        /** @var object $registry */
        $registry = $this->app->make(PortalSelfServiceItemRegistry::class);

        if (! method_exists($registry, 'register')) {
            return $this;
        }

        $registry->register('document-lifecycle.acceptances', DocumentLifecyclePortalSelfServiceItemProvider::class);

        return $this;
    }

    private function registerAcceptanceRoutes(): self
    {
        $this->app->make(Router::class)->aliasMiddleware('document.acceptance', RequireDocumentAcceptance::class);

        // Submissions are tighter than reads; both are keyed by link and client so one
        // leaked link cannot be hammered and one client cannot cycle many links fast.
        RateLimiter::for('capell-document-lifecycle-acceptance', static function (Request $request): array {
            $link = hash('sha256', $request->query->getString('link'));
            $ip = $request->ip() ?? 'unknown';

            return $request->isMethod('POST')
                ? [
                    Limit::perMinute(10)->by('document-acceptance:post:' . $link . '|' . $ip),
                    Limit::perMinute(30)->by('document-acceptance:post-ip:' . $ip),
                ]
                : [Limit::perMinute(60)->by('document-acceptance:get:' . $link . '|' . $ip)];
        });

        RouteGroupIsolation::run($this->app->make(Router::class), function (): void {
            $this->loadRoutesFrom(__DIR__ . '/../../routes/web.php');
        });

        return $this;
    }

    private function registerPublishingRevisionListener(): self
    {
        PublishingRevision::created(static function (PublishingRevision $revision): void {
            PublishDocumentFromPublishingRevisionAction::run($revision);
        });

        return $this;
    }
}
