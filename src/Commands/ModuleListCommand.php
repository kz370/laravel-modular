<?php

namespace Kz370\LaravelModular\Commands;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Kz370\LaravelModular\LaravelModularServiceProvider;

class ModuleListCommand extends Command
{
    protected $signature = 'modular:list
        {--status= : Filter by status (enabled, disabled)}';

    protected $description = 'List all modules with their status and features';

    protected Filesystem $files;

    public function __construct(Filesystem $files)
    {
        parent::__construct();
        $this->files = $files;
    }

    public function handle(): int
    {
        $modulesPath = config('modules.paths.modules', base_path('Modules'));

        if (!$this->files->exists($modulesPath)) {
            $this->info('No Modules directory found.');
            $this->line('Create a module with: <fg=yellow>php artisan modular:make {name}</>');
            return self::SUCCESS;
        }

        $moduleDirs = $this->files->directories($modulesPath);

        if (empty($moduleDirs)) {
            $this->info('No modules found.');
            $this->line('Create a module with: <fg=yellow>php artisan modular:make {name}</>');
            return self::SUCCESS;
        }

        $statusFilter = $this->option('status');
        $hasFilament = LaravelModularServiceProvider::hasFilament();
        $rows = [];

        foreach ($moduleDirs as $modulePath) {
            $name = basename($modulePath);
            $status = $this->getModuleStatus($name);
            
            if ($statusFilter) {
                $match = strtolower($statusFilter) === 'enabled' ? $status : !$status;
                if (!$match) continue;
            }

            $row = [
                $name,
                $status ? '<fg=green>Enabled</>' : '<fg=yellow>Disabled</>',
                $this->hasModels($modulePath) ? '<fg=green>✔</>' : '<fg=gray>-</>',
                $this->hasMigrations($modulePath) ? '<fg=green>✔</>' : '<fg=gray>-</>',
                $this->hasTranslations($modulePath) ? '<fg=green>✔</>' : '<fg=gray>-</>',
            ];

            if ($hasFilament) {
                $resources = $this->getFilamentResources($modulePath);
                $row[] = !empty($resources) 
                    ? '<fg=green>✔</> (' . count($resources) . ')' 
                    : '<fg=gray>-</>';
            }

            $rows[] = $row;
        }

        if (empty($rows)) {
            $this->info("No modules match the filter.");
            return self::SUCCESS;
        }

        $headers = ['Module', 'Status', 'Models', 'Migrations', 'Translations'];
        if ($hasFilament) {
            $headers[] = 'Filament';
        }

        $this->table($headers, $rows);

        $enabled = count(array_filter($rows, fn($r) => strpos($r[1], 'Enabled') !== false));
        $total = count($rows);

        $this->newLine();
        $this->info("Total: {$total} modules ({$enabled} enabled)");

        return self::SUCCESS;
    }

    protected function getModuleStatus(string $name): bool
    {
        $statusFile = base_path('modules_statuses.json');
        
        if (!$this->files->exists($statusFile)) {
            return false;
        }

        $statuses = json_decode($this->files->get($statusFile), true);
        return $statuses[$name] ?? false;
    }

    protected function hasModels(string $modulePath): bool
    {
        $path = "{$modulePath}/app/Models";
        if (!$this->files->exists($path)) {
            return false;
        }
        return count($this->files->files($path)) > 0;
    }

    protected function hasMigrations(string $modulePath): bool
    {
        $path = "{$modulePath}/database/migrations";
        if (!$this->files->exists($path)) {
            return false;
        }
        return count($this->files->glob("{$path}/*.php")) > 0;
    }

    protected function hasTranslations(string $modulePath): bool
    {
        $path = "{$modulePath}/lang";
        if (!$this->files->exists($path)) {
            return false;
        }
        return count($this->files->directories($path)) > 0;
    }

    protected function getFilamentResources(string $modulePath): array
    {
        $path = "{$modulePath}/app/Filament/Resources";
        if (!$this->files->exists($path)) {
            return [];
        }
        return array_map('basename', $this->files->directories($path));
    }
}
