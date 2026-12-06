<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Tags;

use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Pharaonic\Laravel\Tags\Console\PruneTagsCommand;
use Pharaonic\Laravel\Tags\Support\Transactions;

final class TagsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/tags.php', 'pharaonic.tags');

        $this->app->singleton(Transactions::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadTranslationsFrom(__DIR__.'/../resources/lang', 'tags');

        // Laravel's own after-commit dispatch starts at 8.19 (ShouldDispatchAfterCommit
        // at 10.30), so the package follows the transactions itself.
        Event::listen(TransactionBeginning::class, function (TransactionBeginning $event): void {
            Transactions::current()->began($event);
        });
        Event::listen(TransactionCommitted::class, function (TransactionCommitted $event): void {
            Transactions::current()->committed($event);
        });
        Event::listen(TransactionRolledBack::class, function (TransactionRolledBack $event): void {
            Transactions::current()->rolledBack($event);
        });

        if ($this->app->runningInConsole()) {
            $this->commands([PruneTagsCommand::class]);

            $this->publishes([
                __DIR__.'/../config/tags.php' => $this->app->configPath('pharaonic/tags.php'),
            ], ['pharaonic', 'laravel-tags', 'pharaonic-config', 'tags-config']);

            $this->publishes([
                __DIR__.'/../database/migrations' => $this->app->databasePath('migrations'),
            ], ['pharaonic', 'laravel-tags', 'pharaonic-migrations', 'tags-migrations']);

            $this->publishes([
                __DIR__.'/../resources/lang' => $this->app->resourcePath('lang/vendor/tags'),
            ], ['pharaonic', 'laravel-tags', 'pharaonic-translations', 'tags-translations']);
        }
    }
}
