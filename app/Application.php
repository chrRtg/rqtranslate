<?php

namespace App;

use Dotenv\Dotenv;
use Illuminate\Container\Container;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Migrations\DatabaseMigrationRepository;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Facade;
use Monolog\Formatter\LineFormatter;
use Monolog\Handler\StreamHandler;
use Monolog\Logger;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Bootstraps everything the bot needs besides Discord itself:
 * environment (.env), logging (Monolog) and the database (Eloquent on SQLite).
 *
 * It also is the tiny CLI behind the `rqtranslate` entry script.
 */
final class Application
{
    /** Environment variables the bot cannot run without. */
    public const REQUIRED_ENV = ['DISCORD_TOKEN', 'DEEPL_API_KEY', 'REGISTER_TOKEN'];

    private readonly LoggerInterface $logger;

    private ?Capsule $database = null;

    public function __construct(private readonly string $basePath)
    {
        Dotenv::createImmutable($basePath)->safeLoad();

        $this->logger = $this->createLogger();
    }

    /**
     * Run a CLI command and return the process exit code.
     *
     * @param  list<string>  $argv
     */
    public function run(array $argv): int
    {
        $command = $argv[1] ?? 'bot:boot';

        try {
            return match ($command) {
                'bot:boot', 'boot' => $this->boot(),
                'migrate' => $this->migrateCommand(),
                'help', '--help', '-h' => $this->help(),
                default => $this->unknownCommand($command),
            };
        } catch (Throwable $exception) {
            $this->logger->critical($exception->getMessage(), ['exception' => $exception]);

            return 1;
        }
    }

    public function logger(): LoggerInterface
    {
        return $this->logger;
    }

    /**
     * Run all pending migrations from database/migrations.
     *
     * The standard Laravel `migrations` table is used, so databases created by
     * the former Laracord based version are picked up without changes.
     *
     * @return list<string> names of the migrations that ran
     */
    public function migrate(): array
    {
        $this->database ??= $this->createDatabase();
        $resolver = $this->database->getDatabaseManager();

        $repository = new DatabaseMigrationRepository($resolver, 'migrations');
        if (! $repository->repositoryExists()) {
            $repository->createRepository();
        }

        $migrator = new Migrator($repository, $resolver, new Filesystem);
        $files = $migrator->run([$this->basePath.'/database/migrations']);

        return array_map(fn (string $file) => $migrator->getMigrationName($file), $files);
    }

    private function boot(): int
    {
        $missing = array_filter(self::REQUIRED_ENV, fn (string $key) => blank(env($key)));
        if ($missing !== []) {
            throw new RuntimeException('Missing required environment variables: '.implode(', ', $missing));
        }

        // Keep the schema current on every start: on cron-based hosts there is
        // nobody around to run "migrate" after a deployment.
        foreach ($this->migrate() as $migration) {
            $this->logger->info("Migrated: {$migration}");
        }

        $this->logger->info('Starting RQTranslate '.Version::current($this->basePath));

        (new Bot($this->logger, env('DISCORD_TOKEN')))->run();

        return 0;
    }

    private function migrateCommand(): int
    {
        $migrations = $this->migrate();

        $this->line($migrations === []
            ? 'Nothing to migrate.'
            : 'Migrated: '.implode(', ', $migrations));

        return 0;
    }

    private function help(): int
    {
        $this->line('RQTranslate '.Version::current($this->basePath).' - Discord translation bot');
        $this->line(<<<'TXT'

            Usage: php rqtranslate [command]

              bot:boot   Start the bot (default, also runs pending migrations)
              migrate    Run pending database migrations
              help       Show this help
            TXT);

        return 0;
    }

    private function unknownCommand(string $command): int
    {
        $this->line("Unknown command \"{$command}\".");
        $this->help();

        return 1;
    }

    private function line(string $text): void
    {
        fwrite(STDOUT, $text.PHP_EOL);
    }

    private function createLogger(): LoggerInterface
    {
        $handler = new StreamHandler('php://stdout', Logger::toMonologLevel(env('LOG_LEVEL', 'info')));
        $handler->setFormatter(new LineFormatter(
            "[%datetime%] %level_name%: %message% %context%\n",
            'Y-m-d H:i:s',
            allowInlineLineBreaks: true,
            ignoreEmptyContextAndExtra: true,
        ));

        return new Logger('rqtranslate', [$handler]);
    }

    /**
     * Set up Eloquent outside of a Laravel application ("Capsule").
     */
    private function createDatabase(): Capsule
    {
        $path = $this->databasePath();
        if (! file_exists($path)) {
            @mkdir(dirname($path), 0775, true);
            if (! @touch($path)) {
                throw new RuntimeException("Cannot create the SQLite database at {$path}.");
            }
        }

        $capsule = new Capsule(new Container);
        $capsule->addConnection([
            'driver' => 'sqlite',
            'database' => $path,
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]);
        $capsule->setAsGlobal();
        $capsule->bootEloquent();

        // The schema builder used by migrations resolves itself through the
        // container and the Schema facade, so register both.
        $container = $capsule->getContainer();
        Container::setInstance($container);
        $container->instance('db', $capsule->getDatabaseManager());
        $container->bind('db.schema', fn () => $capsule->getConnection()->getSchemaBuilder());
        Facade::setFacadeApplication($container);

        return $capsule;
    }

    /**
     * Location of the SQLite file. DB_DATABASE wins; otherwise the same
     * defaults as the former Laracord setup apply, so existing data is kept.
     */
    private function databasePath(): string
    {
        $configured = env('DB_DATABASE');
        if (filled($configured)) {
            return preg_match('#^(/|[A-Za-z]:[\\\\/])#', $configured)
                ? $configured
                : $this->basePath.'/'.$configured;
        }

        return env('APP_ENV') === 'production'
            ? $this->basePath.'/database.sqlite'
            : $this->basePath.'/database/database.sqlite';
    }
}
