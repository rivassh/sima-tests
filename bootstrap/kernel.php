<?php

/**
 * Laravel Kernel Bootstrap
 * Minimal kernel bootstrap for SIMA platform.
 */

use Illuminate\Console\Application;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Output\ConsoleOutput;

try {
    $input = new ArgvInput();
    $output = new ConsoleOutput();

    $application = new Application(env('APP_ENV', 'production'));
    
    // Register Laravel core commands
    $application->add(new \Illuminate\Console\Commands\InstallCommand());
    $application->add(new \Illuminate\Console\Commands\ServeCommand());
    $application->add(new \Illuminate\Console\Commands\UpCommand());
    $application->add(new \Illuminate\Console\Commands\DownCommand());
    $application->add(new \Illuminate\Console\Commands\EnvEncryptCommand());
    $application->add(new \Illuminate\Console\Commands\EnvDecryptCommand());
    $application->add(new \Illuminate\Console\Commands\KeyGenerateCommand());
    $application->add(new \Illuminate\Console\Commands\CacheForgetCommand());
    $application->add(new \Illuminate\Console\Commands\CacheTableCommand());
    $application->add(new \Illuminate\Console\Commands\ClearCompiledCommand());
    $application->add(new \Illuminate\Console\Commands\OptimizeClearCommand());
    $application->add(new \Illuminate\Console\Commands\PackageDiscoverCommand());
    $application->add(new \Illuminate\Console\Commands\PresetCommand());
    $application->add(new \Illuminate\Console\Commands\RouteCacheCommand());
    $application->add(new \Illuminate\Console\Commands\RouteClearCommand());
    $application->add(new \Illuminate\Console\Commands\RouteListCommand());
    $application->add(new \Illuminate\Console\Commands\ServeCommand());
    $application->add(new \Illuminate\Console\Commands\VendorPublishCommand());
    $application->add(new \Illuminate\Console\Commands\ViewClearCommand());
    $application->add(new \Illuminate\Console\Commands\ViewCacheCommand());
    $application->add(new \Illuminate\Console\Commands\ConfigCacheCommand());
    $application->add(new \Illuminate\Console\Commands\ConfigClearCommand());
    $application->add(new \Illuminate\Console\Commands\EventGenerateCommand());
    $application->add(new \Illuminate\Console\Commands\MakeCommand());
    $application->add(new \Illuminate\Console\Commands\MiddlewareCommand());
    $application->add(new \Illuminate\Console\Commands\PolicyCommand());
    $application->add(new \Illuminate\Console\Commands\ProviderCommand());
    $application->add(new \Illuminate\Console\Commands\RequestCommand());
    $application->add(new \Illuminate\Console\Commands\RuleCommand());
    $application->add(new \Illuminate\Console\Commands\SessionTableCommand());
    $application->add(new \Illuminate\Console\Commands\StorageLinkCommand());
    $application->add(new \Illuminate\Console\Commands\StubPublishCommand());
    $application->add(new \Illuminate\Console\Commands\TestCommand());
    $application->add(new \Illuminate\Console\Commands\TestEnvironmentCommand());
    $application->add(new \Illuminate\Console\Commands\TinkerCommand());
    $application->add(new \Illuminate\Console\Commands\QueueFailedCommand());
    $application->add(new \Illuminate\Console\Commands\QueueFlushCommand());
    $application->add(new \Illuminate\Console\Commands\QueueForgetCommand());
    $application->add(new \Illuminate\Console\Commands\QueueListenCommand());
    $application->add(new \Illuminate\Console\Commands\QueueMonitorCommand());
    $application->add(new \Illuminate\Console\Commands\QueueRestartCommand());
    $application->add(new \Illuminate\Console\Commands\QueueRetryCommand());
    $application->add(new \Illuminate\Console\Commands\QueueTableCommand());
    $application->add(new \Illuminate\Console\Commands\QueueWorkCommand());
    $application->add(new \Illuminate\Console\Commands\RouteCacheCommand());
    $application->add(new \Illuminate\Console\Commands\RouteClearCommand());
    $application->add(new \Illuminate\Console\Commands\RouteListCommand());
    $application->add(new \Illuminate\Console\Commands\ServeCommand());
    
    // Register SIMA specific commands if needed
    
    $exitCode = $application->run($input, $output);
    
    exit($exitCode);
} catch (\Throwable $e) {
    $output = new ConsoleOutput();
    $output->writeln('<error>Artisan Error: </error><fg=white>' . $e->getMessage() . '</fg=white>');
    exit(1);
}
