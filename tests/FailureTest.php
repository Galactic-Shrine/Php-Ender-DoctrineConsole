<?php
declare(strict_types=1);
namespace GalacticShrine\Ender\DoctrineConsole\Tests;

use GalacticShrine\Ender\Console\Application;
use GalacticShrine\Ender\Console\Output\BufferedOutput;
use GalacticShrine\Ender\DoctrineConsole\MigrationsCommands;
use GalacticShrine\Ender\DoctrineDbal\ConnectionFactory;
use GalacticShrine\Ender\DoctrineMigrations\MigrationsFactory;
use PHPUnit\Framework\TestCase;

final class FailureTest extends TestCase
{
    public function testFailedMigrationRollsBackSqliteAndReportsFailure(): void
    {
        $Connection = ConnectionFactory::Create(['driver' => 'pdo_sqlite', 'memory' => true]);
        $Application = new Application();
        MigrationsCommands::Register($Application, fn () => MigrationsFactory::FromConnection($Connection,
            [__NAMESPACE__ . '\FailureFixtures' => __DIR__ . '/FailureFixtures']));
        $Output = new BufferedOutput();
        self::assertSame(1, $Application->Run(['migrations:migrate', '--execute'], $Output));
        self::assertStringNotContainsString('Applied:', $Output->GetStdout());
        self::assertFalse($Connection->createSchemaManager()->tablesExist(['ender_console_failed']));
        self::assertFalse($Connection->isTransactionActive());
        self::assertSame(0, (int) $Connection->fetchOne('SELECT COUNT(*) FROM ender_migration_versions'));
    }

    public function testEmptyMigrationDirectoryIsANoOpWithoutMetadataCreation(): void
    {
        $Connection = ConnectionFactory::Create(['driver' => 'pdo_sqlite', 'memory' => true]);
        $Application = new Application();
        MigrationsCommands::Register($Application, fn () => MigrationsFactory::FromConnection($Connection, []));
        foreach (['migrations:status', 'migrations:plan', 'migrations:migrate'] as $Name) {
            $Arguments = $Name === 'migrations:migrate' ? [$Name, '--execute'] : [$Name];
            self::assertSame(0, $Application->Run($Arguments, new BufferedOutput()));
        }
        self::assertSame([], $Connection->createSchemaManager()->listTableNames());
    }
}
