# Ender Doctrine Console — alpha.14

Package optionnel **ender/doctrine-console**, séparé de la console native et des services Doctrine Migrations. Il nécessite ender/console et ender/doctrine-migrations. L'ORM reste optionnel.

## Enregistrement

    use GalacticShrine\Ender\Console\Application;
    use GalacticShrine\Ender\DoctrineConsole\MigrationsCommands;
    use GalacticShrine\Ender\DoctrineMigrations\MigrationsFactory;

    $Application = new Application();
    MigrationsCommands::Register($Application, static fn () =>
        MigrationsFactory::FromConnection($Connection, ['App\Migrations' => $Directory])
    );

Le callback doit retourner une **nouvelle DependencyFactory à chaque invocation**, même si la connexion est réutilisée. Les plans et migrations Doctrine ne se réutilisent pas après exécution. L'enregistrement des commandes et l'aide n'appellent pas ce callback.

## Commandes

- **migrations:status** : migrations disponibles, exécutées, en attente et exécutées devenues introuvables.
- **migrations:plan --target=latest** : ordre et sens des migrations jusqu'à la cible, sans appeler up/down.
- **migrations:migrate --target=latest --execute** : initialise explicitement les métadonnées si nécessaire, puis exécute le plan.
- **migrations:plan --target=0** : inspecte les étapes de descente.
- **migrations:migrate --target=0 --execute** : exécute les descentes ; les éventuelles suppressions de données dépendent du code des migrations.

La cible peut aussi être une version pleinement qualifiée ou un alias Doctrine. Utiliser la syntaxe **--target=valeur**. Les arguments positionnels et options inconnues sont refusés. Le drapeau d'exécution doit être exactement **--execute** ; **--execute=false** est refusé.

Codes retour : **0** succès ou rien à exécuter, **2** usage invalide ou migrations exécutées introuvables, **1** exception capturée par Application. Configurer ErrorLogger sur Application pour les diagnostics privés ; la sortie publique conserve le message générique de la console.

## Comportement et limites

Status et plan ne créent pas la table de suivi et n'exécutent pas les méthodes up/down. Le callback, la connexion et les constructeurs de migrations sont du code applicatif de confiance ; ouvrir une base SQLite fichier peut créer son fichier. Plan affiche des étapes, pas un aperçu SQL. Le dry-run SQL et la synchronisation d'anciennes métadonnées restent disponibles dans la CLI Doctrine native.

Utiliser une connexion dédiée en autocommit, sans transaction DBAL ou PDO active. Le pont refuse une exécution qui pourrait valider une transaction externe. Si des migrations déjà exécutées sont absentes des dossiers configurés, restaurer leurs fichiers avant de planifier ou exécuter.

Les migrations de schéma Ender héritent de SchemaMigration : rollback transactionnel SQLite testé ; les DDL MySQL valident implicitement et peuvent laisser un état partiel en cas d'échec. Aucun verrou distribué n'est fourni : sérialiser les migrations dans le processus de déploiement.

[Démo console](<../『Aide』 Demo/Php-Ender-DemoSQLite/README.md>). Les tests couvrent aide sans exécution, validation des arguments, status/plan sans DDL, montées/descentes répétées, échec SQLite, transactions externes et MySQL réel.
