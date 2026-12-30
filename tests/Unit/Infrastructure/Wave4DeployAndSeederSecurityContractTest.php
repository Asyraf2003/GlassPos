<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure;

use App\Application\IdentityAccess\UseCases\CreateUserWithAccessHandler;
use Database\Seeders\DefaultSeed\DefaultIdentitySeeder;
use RuntimeException;
use Tests\TestCase;

final class Wave4DeployAndSeederSecurityContractTest extends TestCase
{
    public function test_default_identity_seeder_refuses_production_environment(): void
    {
        $this->app->detectEnvironment(static fn (): string => 'production');

        $this->expectException(RuntimeException::class);
        (new DefaultIdentitySeeder())->run($this->app->make(CreateUserWithAccessHandler::class));
    }

    public function test_gitignore_and_deploy_scripts_exclude_wrangler_and_enforce_prod_session_flags(): void
    {
        $gitignore = (string) file_get_contents(base_path('.gitignore'));
        $builder = (string) file_get_contents(base_path('scripts/build-cpanel-package.sh'));
        $verifier = (string) file_get_contents(base_path('scripts/verify-cpanel-package.sh'));

        self::assertStringContainsString('/.wrangler', $gitignore);
        self::assertStringContainsString('--exclude "/.wrangler/"', $builder);
        self::assertStringContainsString('SESSION_SECURE_COOKIE', $builder);
        self::assertStringContainsString('SESSION_ENCRYPT', $builder);
        self::assertStringContainsString('TRUSTED_PROXIES', $builder);
        self::assertStringContainsString('SESSION_SECURE_COOKIE=true', $verifier);
        self::assertStringContainsString('SESSION_ENCRYPT=true', $verifier);
    }
}
