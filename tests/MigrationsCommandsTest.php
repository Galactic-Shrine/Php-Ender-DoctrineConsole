<?php
declare(strict_types=1);
namespace GalacticShrine\Ender\DoctrineConsole\Tests;

use Doctrine\DBAL\Connection;
use GalacticShrine\Ender\Console\Application;
use GalacticShrine\Ender\Console\Output\BufferedOutput;
use GalacticShrine\Ender\DoctrineConsole\MigrationsCommands;
use GalacticShrine\Ender\DoctrineDbal\ConnectionFactory;
use GalacticShrine\Ender\DoctrineMigrations\MigrationsFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MigrationsCommandsTest extends TestCase
{
    private function Application(Connection $Connection, ?\Closure $Logger = null): Application
    {
        $Application = new Application($Logger);
        MigrationsCommands::Register($Application, fn () => MigrationsFactory::FromConnection(
            $Connection, [__NAMESPACE__ . '\Fixtures' => __DIR__ . '/Fixtures']));
        return $Application;
    }

    public function testStatusAndPlanDoNotCreateSchemaOrExecuteMigrationCode(): void
    {
        $Connection = ConnectionFactory::Create(['driver' => 'pdo_sqlite', 'memory' => true]);
        $Application = $this->Application($Connection);
        $Output = new BufferedOutput();
        self::assertSame(0, $Application->Run(['migrations:status'], $Output));
        self::assertStringContainsString('executed: 0; pending: 1; unavailable: 0', $Output->GetStdout());
        self::assertSame(0, $Application->Run(['migrations:plan'], $Output));
        self::assertStringContainsString('up ' . __NAMESPACE__ . '\Fixtures\Version202611160001', $Output->GetStdout());
        self::assertSame([], $Connection->createSchemaManager()->listTableNames());
    }

    public static function InvalidInvocations(): iterable
    {
        foreach ([
            ['migrations:migrate'], ['migrations:migrate', '--execute=false'],
            ['migrations:migrate', '--execute', '--typo'], ['migrations:plan', '--execute'],
            ['migrations:plan', '--target'], ['migrations:plan', '--target='],
            ['migrations:plan', '--target', '0'], ['migrations:status', 'extra'],
        ] as $Arguments) { yield [$Arguments]; }
    }

    #[DataProvider('InvalidInvocations')]
    public function testInvalidInputDoesNotCreateAFactory(array $Arguments): void
    {
        $Application = new Application();
        MigrationsCommands::Register($Application, function (): never { self::fail('Factory was invoked'); });
        $Output = new BufferedOutput();
        self::assertSame(2, $Application->Run($Arguments, $Output));
        self::assertNotSame('', $Output->GetStderr());
    }

    public function testHelpNeverExecutesEvenWithExecuteFlag(): void
    {
        $Application = new Application();
        MigrationsCommands::Register($Application, function (): never { self::fail('Help invoked migration factory'); });
        foreach ([['help', 'migrations:migrate', '--execute'], ['migrations:migrate', '--help', '--execute']] as $Arguments) {
            self::assertSame(0, $Application->Run($Arguments, new BufferedOutput()));
        }
    }

    public function testUpgradeRepeatStatusAndDowngradeWithinOneApplication(): void
    {
        $Connection = ConnectionFactory::Create(['driver' => 'pdo_sqlite', 'memory' => true]);
        $Application = $this->Application($Connection);
        self::assertSame(0, $Application->Run(['migrations:migrate', '--execute'], new BufferedOutput()));
        self::assertSame('Luna', $Connection->fetchOne('SELECT label FROM ender_console_items WHERE id = 1'));
        $Output = new BufferedOutput();
        self::assertSame(0, $Application->Run(['migrations:status'], $Output));
        self::assertStringContainsString('executed: 1; pending: 0', $Output->GetStdout());
        self::assertSame(0, $Application->Run(['migrations:migrate', '--execute'], $Output));
        self::assertStringContainsString('steps: 0.', $Output->GetStdout());
        self::assertSame(0, $Application->Run(['migrations:plan', '--target=0'], $Output));
        self::assertStringContainsString('down ' . __NAMESPACE__, $Output->GetStdout());
        self::assertTrue($Connection->createSchemaManager()->tablesExist(['ender_console_items']));
        self::assertSame(0, $Application->Run(['migrations:migrate', '--target=0', '--execute'], $Output));
        self::assertFalse($Connection->createSchemaManager()->tablesExist(['ender_console_items']));
        self::assertSame(0, (int) $Connection->fetchOne('SELECT COUNT(*) FROM ender_migration_versions'));
    }

    public function testUnknownTargetFailsWithoutInitializingMetadataAndIsLogged(): void
    {
        $Connection = ConnectionFactory::Create(['driver' => 'pdo_sqlite', 'memory' => true]);
        $Logged = [];
        $Application = $this->Application($Connection, function (\Throwable $Error) use (&$Logged): void { $Logged[] = $Error; });
        $Output = new BufferedOutput();
        self::assertSame(1, $Application->Run(['migrations:migrate', '--target=not-a-version', '--execute'], $Output));
        self::assertCount(1, $Logged);
        self::assertSame("Command failed.\n", $Output->GetStderr());
        self::assertSame([], $Connection->createSchemaManager()->listTableNames());
    }

    public function testActiveTransactionsAreRejectedWithoutSchemaChanges(): void
    {
        $Connection = ConnectionFactory::Create(['driver' => 'pdo_sqlite', 'memory' => true]);
        $Application = $this->Application($Connection);
        $Connection->beginTransaction();
        try {
            self::assertSame(1, $Application->Run(['migrations:migrate', '--execute'], new BufferedOutput()));
            self::assertTrue($Connection->isTransactionActive());
            self::assertSame([], $Connection->createSchemaManager()->listTableNames());
        } finally { $Connection->rollBack(); }
        $Connection->getNativeConnection()->beginTransaction();
        try {
            self::assertSame(1, $Application->Run(['migrations:migrate', '--execute'], new BufferedOutput()));
            self::assertTrue($Connection->getNativeConnection()->inTransaction());
            self::assertSame([], $Connection->createSchemaManager()->listTableNames());
        } finally { $Connection->getNativeConnection()->rollBack(); }
    }

    public function testUnavailableExecutedMigrationIsReportedAndPreventsChanges(): void
    {
        $Connection = ConnectionFactory::Create(['driver' => 'pdo_sqlite', 'memory' => true]);
        $Factory = MigrationsFactory::FromConnection($Connection, []);
        $Factory->getMetadataStorage()->ensureInitialized();
        $Connection->insert('ender_migration_versions', ['version' => 'Missing\Version1']);
        $Application = $this->Application($Connection);
        $Output = new BufferedOutput();
        self::assertSame(0, $Application->Run(['migrations:status'], $Output));
        self::assertStringContainsString('[unavailable] Missing\Version1', $Output->GetStdout());
        self::assertSame(2, $Application->Run(['migrations:plan'], new BufferedOutput()));
        self::assertSame(2, $Application->Run(['migrations:migrate', '--execute'], new BufferedOutput()));
        self::assertFalse($Connection->createSchemaManager()->tablesExist(['ender_console_items']));
        self::assertSame(1, (int) $Connection->fetchOne('SELECT COUNT(*) FROM ender_migration_versions'));
    }
}
