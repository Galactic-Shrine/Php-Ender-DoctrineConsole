<?php
declare(strict_types=1);
namespace GalacticShrine\Ender\DoctrineConsole;

use GalacticShrine\Translation\Contracts\ExceptionMessages;
use Doctrine\Migrations\DependencyFactory;
use Doctrine\Migrations\MigratorConfiguration;
use GalacticShrine\Ender\Console\Command\InputCommandInterface;
use GalacticShrine\Ender\Console\Input\Input;
use GalacticShrine\Ender\Console\Output\OutputInterface;

final readonly class MigrationCommand implements InputCommandInterface
{
    /** @param \Closure(): DependencyFactory $CreateFactory Must return a fresh factory each time. */
    public function __construct(private string $Action, private \Closure $CreateFactory)
    {
        if (!in_array($Action, ['status', 'plan', 'migrate'], true)) {
            throw ExceptionMessages::Attach(
                new \InvalidArgumentException('Unknown migration command action.'),
                'ender.doctrine.migration_action_invalid',
            );
        }
    }

    public function GetName(): string { return 'migrations:' . $this->Action; }

    public function GetDescription(): string
    {
        return match ($this->Action) {
            'status' => 'List available, executed, pending and unavailable migrations.',
            'plan' => 'List migration steps without running them. Options: --target=latest|0|version',
            'migrate' => 'Apply migrations. Requires --execute. Options: --target=latest|0|version',
        };
    }

    public function ExecuteInput(Input $Input, OutputInterface $Output): int
    {
        $Allowed = match ($this->Action) {
            'status' => [],
            'plan' => ['target'],
            'migrate' => ['target', 'execute'],
        };
        if ($Input->Arguments !== [] || array_diff(array_keys($Input->Options), $Allowed) !== []) {
            $Output->Writeln('Unexpected arguments or options. ' . $this->GetDescription(), true);
            return 2;
        }
        $Target = $Input->Option('target', 'latest');
        if (!is_string($Target) || $Target === '' || trim($Target) !== $Target) {
            $Output->Writeln('Use --target=latest, --target=0 or --target=FullyQualifiedVersion.', true);
            return 2;
        }
        if ($this->Action === 'migrate' && $Input->Option('execute') !== true) {
            $Output->Writeln('Use migrations:plan first, then migrations:migrate --execute to apply changes.', true);
            return 2;
        }

        $Factory = ($this->CreateFactory)();
        if (!$Factory instanceof DependencyFactory) {
            throw ExceptionMessages::Attach(
                new \UnexpectedValueException('The migration factory callback must return a DependencyFactory.'),
                'ender.doctrine.migration_service_invalid',
            );
        }
        $Available = $Factory->getMigrationPlanCalculator()->getMigrations();
        $Executed = $Factory->getMetadataStorage()->getExecutedMigrations();
        $Unavailable = array_filter($Executed->getItems(),
            static fn ($Migration): bool => !$Available->hasMigration($Migration->getVersion()));
        $Pending = $Available->newSubset($Executed);
        if ($this->Action === 'status') {
            $Output->Writeln(sprintf('Available: %d; executed: %d; pending: %d; unavailable: %d.',
                count($Available), count($Executed), count($Pending), count($Unavailable)));
            foreach ($Available->getItems() as $Migration) {
                $Output->Writeln(($Executed->hasMigration($Migration->getVersion()) ? '[executed] ' : '[pending] ')
                    . $Migration->getVersion());
            }
            foreach ($Unavailable as $Migration) {
                $Output->Writeln('[unavailable] ' . $Migration->getVersion());
            }
            return 0;
        }
        if ($Unavailable !== []) {
            $Output->Writeln('Executed migrations are missing from the configured directories. Restore them before planning or applying.', true);
            return 2;
        }

        $Version = $Factory->getVersionAliasResolver()->resolveVersionAlias($Target);
        $Plan = $Factory->getMigrationPlanCalculator()->getPlanUntilVersion($Version);
        $Output->Writeln('Target: ' . $Version . '; steps: ' . count($Plan) . '.');
        foreach ($Plan->getItems() as $Step) {
            $Output->Writeln($Step->getDirection() . ' ' . $Step->getVersion());
        }
        if ($this->Action === 'plan' || count($Plan) === 0) {
            return 0;
        }

        $Connection = $Factory->getConnection();
        if (!$Connection->isAutoCommit() || $Connection->isTransactionActive()) {
            throw ExceptionMessages::Attach(
                new \LogicException('Use a dedicated autocommit connection without an active transaction.'),
                'ender.doctrine.migration_connection_invalid',
            );
        }
        $Native = $Connection->getNativeConnection();
        if ($Native instanceof \PDO && ($Native->inTransaction()
            || ($Native->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql' && !$Native->getAttribute(\PDO::ATTR_AUTOCOMMIT)))) {
            throw ExceptionMessages::Attach(
                new \LogicException('Use a dedicated autocommit PDO connection without an active transaction.'),
                'ender.doctrine.migration_connection_invalid',
            );
        }
        $Factory->getMetadataStorage()->ensureInitialized();
        $Configuration = (new MigratorConfiguration())
            ->setAllOrNothing($Factory->getConfiguration()->isAllOrNothing());
        $Factory->getMigrator()->migrate($Plan, $Configuration);
        $Output->Writeln('Applied: ' . count($Plan) . ' migration(s).');
        return 0;
    }
}
