<?php

declare(strict_types=1);

namespace AmjadIqbal\FilamentMergeDuplicates\Tests;

use AmjadIqbal\FilamentMergeDuplicates\FilamentMergeDuplicatesServiceProvider;
use AmjadIqbal\FilamentMergeDuplicates\Matching\Normalizer;
use AmjadIqbal\FilamentMergeDuplicates\Tests\Fixtures\AdminPanelProvider;
use AmjadIqbal\FilamentMergeDuplicates\Tests\Fixtures\Customer;
use AmjadIqbal\FilamentMergeDuplicates\Tests\Fixtures\CustomerPolicy;
use AmjadIqbal\FilamentMergeDuplicates\Tests\Fixtures\User;
use BladeUI\Heroicons\BladeHeroiconsServiceProvider;
use BladeUI\Icons\BladeIconsServiceProvider;
use Filament\Actions\ActionsServiceProvider;
use Filament\FilamentServiceProvider;
use Filament\Forms\FormsServiceProvider;
use Filament\Infolists\InfolistsServiceProvider;
use Filament\Notifications\NotificationsServiceProvider;
use Filament\Schemas\SchemasServiceProvider;
use Filament\Support\SupportServiceProvider;
use Filament\Tables\TablesServiceProvider;
use Filament\Widgets\WidgetsServiceProvider;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Kirschbaum\PowerJoins\PowerJoinsServiceProvider;
use Livewire\LivewireServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;
use RyanChandler\BladeCaptureDirective\BladeCaptureDirectiveServiceProvider;

abstract class TestCase extends Orchestra
{
    protected function setUp(): void
    {
        parent::setUp();

        Normalizer::flush();
        CustomerPolicy::$canDelete = true;
        CustomerPolicy::$canMerge = true;
        Gate::policy(Customer::class, CustomerPolicy::class);
    }

    protected function getPackageProviders($app): array
    {
        $providers = [
            BladeIconsServiceProvider::class,
            BladeHeroiconsServiceProvider::class,
            BladeCaptureDirectiveServiceProvider::class,
            PowerJoinsServiceProvider::class,
            LivewireServiceProvider::class,
            SupportServiceProvider::class,
            ActionsServiceProvider::class,
            FormsServiceProvider::class,
            InfolistsServiceProvider::class,
            NotificationsServiceProvider::class,
            'Filament\\QueryBuilder\\QueryBuilderServiceProvider',
            SchemasServiceProvider::class,
            TablesServiceProvider::class,
            WidgetsServiceProvider::class,
            FilamentServiceProvider::class,
            FilamentMergeDuplicatesServiceProvider::class,
            AdminPanelProvider::class,
        ];

        return array_values(array_filter($providers, 'class_exists'));
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('a', 32)));
        $app['config']->set('database.default', 'testing');
        $app['config']->set('merge-duplicates.scan.cache_seconds', 0);

        // DB_TEST_DRIVER=mysql|pgsql (with DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME, DB_PASSWORD) runs the suite on a real server.
        if ($driver = env('DB_TEST_DRIVER')) {
            $app['config']->set('database.default', $driver);
            $app['config']->set("database.connections.{$driver}", array_merge($app['config']->get("database.connections.{$driver}"), [
                'host' => env('DB_HOST', '127.0.0.1'),
                'port' => env('DB_PORT'),
                'database' => env('DB_DATABASE', 'md_test'),
                'username' => env('DB_USERNAME', 'root'),
                'password' => env('DB_PASSWORD', ''),
            ]));
        }

        $app['config']->set('auth.providers.users.model', User::class);
    }

    protected function defineDatabaseMigrations(): void
    {
        Schema::dropAllTables();

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('countries', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
        });

        Schema::create('customers', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('city')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('vip')->default(false);
            $table->foreignId('country_id')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customer_id')->nullable();
            $table->string('number');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('profiles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customer_id')->nullable();
            $table->string('bio')->nullable();
            $table->timestamps();
        });

        Schema::create('comments', function (Blueprint $table): void {
            $table->id();
            $table->morphs('commentable');
            $table->string('body');
            $table->timestamps();
        });

        Schema::create('groups', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('customer_group', function (Blueprint $table): void {
            $table->foreignId('customer_id');
            $table->foreignId('group_id');
            $table->string('role')->nullable();
            $table->primary(['customer_id', 'group_id']);
        });

        Schema::create('tags', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('taggables', function (Blueprint $table): void {
            $table->foreignId('tag_id');
            $table->morphs('taggable');
            $table->unique(['tag_id', 'taggable_id', 'taggable_type']);
        });

        (include __DIR__.'/../database/migrations/create_merge_logs_table.php.stub')->up();
    }

    protected function makeUser(string $name = 'Admin'): User
    {
        return User::query()->create([
            'name' => $name,
            'email' => strtolower($name).'@example.test',
            'password' => 'secret-password',
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function makeCustomer(array $attributes = []): Customer
    {
        return Customer::query()->create([
            'name' => 'Jane Doe',
            'email' => null,
            'phone' => null,
            ...$attributes,
        ]);
    }
}
