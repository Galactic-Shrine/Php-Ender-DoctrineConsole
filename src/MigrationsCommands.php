<?php
declare(strict_types=1);
namespace GalacticShrine\Ender\DoctrineConsole;

use Doctrine\Migrations\DependencyFactory;
use GalacticShrine\Ender\Console\Application;

final class MigrationsCommands
{
    /** @param \Closure(): DependencyFactory $CreateFactory A fresh factory for every invocation. */
    public static function Register(Application $Application, \Closure $CreateFactory): void
    {
        foreach (['status', 'plan', 'migrate'] as $Action) {
            $Application->Add(new MigrationCommand($Action, $CreateFactory));
        }
    }
}
