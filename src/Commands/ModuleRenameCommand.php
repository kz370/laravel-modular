<?php

namespace Kz370\LaravelModular\Commands;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;
use Kz370\LaravelModular\LaravelModularServiceProvider;
use Symfony\Component\Finder\Finder;

class ModuleRenameCommand extends Command
{
    protected $signature = 'modular:rename 
        {oldName : The current name of the module}
        {newName : The new name for the module}
        {--dry-run : Preview changes without applying them}
        {--force : Skip confirmation prompts}
        {--no-backup : Skip creating backup}';

    protected $description = 'Rename a module, updating all namespaces, references, and registrations';

    protected Filesystem $files;
    protected array $config;
    protected array $changes = [];
    protected array $errors = [];

    public function __construct(Filesystem $files)
    {
        parent::__construct();
        $this->files = $files;
    }

    public function handle(): int
    {
        $this->config = config('laravel-modular');
        
        $oldName = $this->argument('oldName');
        $newName = $this->argument('newName');
        $dryRun = $this->option('dry-run');
        $force = $this->option('force');
        $noBackup = $this->option('no-backup');

        // Validate
        if (!$this->validateNames($oldName, $newName)) {
            return self::FAILURE;
        }

        $oldPath = base_path("Modules/{$oldName}");
        $newPath = base_path("Modules/{$newName}");

        if (!$this->files->exists($oldPath)) {
            $this->error("Source module '{$oldName}' does not exist.");
            return self::FAILURE;
        }

        if ($this->files->exists($newPath)) {
            $this->error("Target module '{$newName}' already exists.");
            return self::FAILURE;
        }

        $this->info("Renaming module: <fg=cyan>{$oldName}</> → <fg=green>{$newName}</>");
        $this->newLine();

        if ($dryRun) {
            $this->warn('DRY RUN - No changes will be made');
            $this->newLine();
        }

        // Analyze changes
        $this->info('Analyzing changes...');
        $this->analyzeChanges($oldName, $newName);
        $this->findAppReferences($oldName, $newName);

        // Display changes
        $this->displayChanges();

        if (!empty($this->errors)) {
            $this->displayErrors();
            return self::FAILURE;
        }

        if ($dryRun) {
            return self::SUCCESS;
        }

        if (!$force && !$this->confirm('Proceed with rename?', true)) {
            $this->info('Rename cancelled.');
            return self::SUCCESS;
        }

        // Create backup
        if (!$noBackup && ($this->config['rename']['create_backup'] ?? true)) {
            $this->createBackup($oldName, $oldPath);
        }

        // Execute
        $this->info('Applying changes...');
        $this->executeChanges($oldName, $newName, $oldPath, $newPath);
        $this->updateModuleStatus($oldName, $newName);

        $this->newLine();
        $this->info("✨ Module renamed successfully: <fg=cyan>{$oldName}</> → <fg=green>{$newName}</>");
        $this->newLine();
        
        $this->displayNextSteps($newName);

        return self::SUCCESS;
    }

    protected function validateNames(string $oldName, string $newName): bool
    {
        foreach (['old' => $oldName, 'new' => $newName] as $type => $name) {
            if (!preg_match('/^[A-Z][a-zA-Z0-9]*$/', $name)) {
                $this->error("Invalid {$type} module name: '{$name}'");
                return false;
            }
        }

        if (strtolower($oldName) === strtolower($newName)) {
            $this->error("Names are identical (case-insensitive).");
            return false;
        }

        return true;
    }

    protected function analyzeChanges(string $oldName, string $newName): void
    {
        $oldPath = base_path("Modules/{$oldName}");

        // PHP files
        $finder = new Finder();
        $finder->files()->in($oldPath)->name('*.php');

        $phpFiles = 0;
        foreach ($finder as $file) {
            $content = $file->getContents();
            if (strpos($content, "Modules\\{$oldName}") !== false || 
                strpos($content, "'{$oldName}'") !== false) {
                $phpFiles++;
            }
        }
        
        if ($phpFiles > 0) {
            $this->changes['php_files'] = $phpFiles;
        }

        // JSON files
        foreach (['composer.json', 'module.json'] as $jsonFile) {
            if ($this->files->exists("{$oldPath}/{$jsonFile}")) {
                $this->changes['json_files'][] = $jsonFile;
            }
        }

        // Translations
        $langPath = "{$oldPath}/lang";
        if ($this->files->exists($langPath)) {
            $locales = array_map('basename', $this->files->directories($langPath));
            if (!empty($locales)) {
                $this->changes['translations'] = $locales;
            }
        }

        // Filament resources
        if (LaravelModularServiceProvider::hasFilament()) {
            $filamentPath = "{$oldPath}/app/Filament/Resources";
            if ($this->files->exists($filamentPath)) {
                $resources = array_map('basename', $this->files->directories($filamentPath));
                if (!empty($resources)) {
                    $this->changes['filament_resources'] = $resources;
                }
            }
        }
    }

    protected function findAppReferences(string $oldName, string $newName): void
    {
        if (!($this->config['rename']['scan_app_references'] ?? true)) {
            return;
        }

        $searchPaths = [app_path()];
        
        if ($this->config['rename']['scan_config_references'] ?? true) {
            $searchPaths[] = config_path();
        }

        $searchPaths[] = base_path('bootstrap');

        $appRefs = [];
        foreach ($searchPaths as $path) {
            if (!$this->files->exists($path)) {
                continue;
            }

            $finder = new Finder();
            $finder->files()->in($path)->name('*.php');

            foreach ($finder as $file) {
                $content = $file->getContents();
                if (strpos($content, "Modules\\{$oldName}") !== false) {
                    $appRefs[] = str_replace(base_path() . '/', '', $file->getRealPath());
                }
            }
        }

        if (!empty($appRefs)) {
            $this->changes['app_references'] = $appRefs;
        }

        // Module status file
        $statusFile = base_path('modules_statuses.json');
        if ($this->files->exists($statusFile)) {
            $content = $this->files->get($statusFile);
            if (strpos($content, "\"{$oldName}\"") !== false) {
                $this->changes['status_file'] = true;
            }
        }
    }

    protected function displayChanges(): void
    {
        if (isset($this->changes['php_files'])) {
            $this->line("  • <fg=cyan>{$this->changes['php_files']}</> PHP files to update");
        }

        if (isset($this->changes['json_files'])) {
            $this->line("  • JSON files: " . implode(', ', $this->changes['json_files']));
        }

        if (isset($this->changes['translations'])) {
            $this->line("  • Translations: " . implode(', ', $this->changes['translations']));
        }

        if (isset($this->changes['filament_resources'])) {
            $this->line("  • Filament resources: " . implode(', ', $this->changes['filament_resources']));
        }

        if (isset($this->changes['app_references'])) {
            $this->line("  • App references: " . count($this->changes['app_references']) . " files");
        }

        if (isset($this->changes['status_file'])) {
            $this->line("  • modules_statuses.json");
        }

        $this->newLine();
    }

    protected function displayErrors(): void
    {
        $this->newLine();
        $this->error('Errors detected:');
        foreach ($this->errors as $error) {
            $this->line("  <fg=red>✖</> {$error}");
        }
    }

    protected function createBackup(string $name, string $path): void
    {
        $backupPath = $this->config['rename']['backup_path'] ?? storage_path('module-backups');
        $this->files->ensureDirectoryExists($backupPath);

        $backupName = "{$name}_" . date('Y-m-d_His');
        $backupFullPath = "{$backupPath}/{$backupName}";

        $this->files->copyDirectory($path, $backupFullPath);
        $this->line("  <fg=green>✔</> Backup created: {$backupFullPath}");
    }

    protected function executeChanges(string $oldName, string $newName, string $oldPath, string $newPath): void
    {
        $oldNamespace = "Modules\\{$oldName}";
        $newNamespace = "Modules\\{$newName}";
        $oldLower = Str::lower($oldName);
        $newLower = Str::lower($newName);

        // Update PHP files
        $finder = new Finder();
        $finder->files()->in($oldPath)->name('*.php');

        $updated = 0;
        foreach ($finder as $file) {
            $content = $file->getContents();
            $original = $content;
            
            $content = str_replace($oldNamespace, $newNamespace, $content);
            $content = $this->replaceModuleReferences($content, $oldName, $newName);
            $content = str_replace($oldLower, $newLower, $content);
            
            if ($content !== $original) {
                $this->files->put($file->getRealPath(), $content);
                $updated++;
            }
        }
        $this->line("  <fg=green>✔</> Updated {$updated} PHP files");

        // Update JSON files
        foreach (['composer.json', 'module.json'] as $jsonFile) {
            $jsonPath = "{$oldPath}/{$jsonFile}";
            if ($this->files->exists($jsonPath)) {
                $this->updateJsonFile($jsonPath, $oldName, $newName);
            }
        }

        // Rename translation files
        $this->renameTranslationFiles($oldPath, $oldName, $newName);

        // Rename module-named files
        $this->renameModuleFiles($oldPath, $oldName, $newName);

        // Rename directory
        $this->files->moveDirectory($oldPath, $newPath);
        $this->line("  <fg=green>✔</> Renamed module directory");

        // Update app references
        $this->updateAppReferences($oldName, $newName);
    }

    protected function replaceModuleReferences(string $content, string $oldName, string $newName): string
    {
        $replacements = [
            "{$oldName}ServiceProvider" => "{$newName}ServiceProvider",
            "{$oldName}Resource" => "{$newName}Resource",
            "{$oldName}Controller" => "{$newName}Controller",
            "{$oldName}Policy" => "{$newName}Policy",
            "module_path('{$oldName}'" => "module_path('{$newName}'",
            "'{$oldName}'" => "'{$newName}'",
        ];

        return str_replace(array_keys($replacements), array_values($replacements), $content);
    }

    protected function updateJsonFile(string $path, string $oldName, string $newName): void
    {
        $content = $this->files->get($path);
        $data = json_decode($content, true);

        if (!$data) {
            return;
        }

        if (isset($data['name'])) {
            $data['name'] = str_replace(strtolower($oldName), strtolower($newName), $data['name']);
        }

        if (isset($data['autoload']['psr-4'])) {
            $newAutoload = [];
            foreach ($data['autoload']['psr-4'] as $namespace => $path) {
                $newNamespace = str_replace("Modules\\{$oldName}\\", "Modules\\{$newName}\\", $namespace);
                $newAutoload[$newNamespace] = $path;
            }
            $data['autoload']['psr-4'] = $newAutoload;
        }

        if (isset($data['extra']['laravel']['providers'])) {
            $data['extra']['laravel']['providers'] = array_map(
                fn($p) => str_replace("Modules\\{$oldName}\\", "Modules\\{$newName}\\", $p),
                $data['extra']['laravel']['providers']
            );
        }

        $this->files->put($path, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
        $this->line("  <fg=green>✔</> Updated " . basename($path));
    }

    protected function renameTranslationFiles(string $modulePath, string $oldName, string $newName): void
    {
        $langPath = "{$modulePath}/lang";
        if (!$this->files->exists($langPath)) {
            return;
        }

        $oldLower = Str::lower($oldName);
        $newLower = Str::lower($newName);

        foreach ($this->files->directories($langPath) as $localeDir) {
            $oldFile = "{$localeDir}/{$oldLower}.php";
            $newFile = "{$localeDir}/{$newLower}.php";
            
            if ($this->files->exists($oldFile)) {
                $this->files->move($oldFile, $newFile);
            }
        }
    }

    protected function renameModuleFiles(string $modulePath, string $oldName, string $newName): void
    {
        // Service provider
        $oldProvider = "{$modulePath}/app/Providers/{$oldName}ServiceProvider.php";
        $newProvider = "{$modulePath}/app/Providers/{$newName}ServiceProvider.php";
        if ($this->files->exists($oldProvider)) {
            $this->files->move($oldProvider, $newProvider);
        }

        // Model
        $oldModel = "{$modulePath}/app/Models/{$oldName}.php";
        $newModel = "{$modulePath}/app/Models/{$newName}.php";
        if ($this->files->exists($oldModel)) {
            $content = $this->files->get($oldModel);
            $content = str_replace("class {$oldName}", "class {$newName}", $content);
            $this->files->put($newModel, $content);
            $this->files->delete($oldModel);
        }

        // Filament resource
        if (LaravelModularServiceProvider::hasFilament()) {
            $oldResource = "{$modulePath}/app/Filament/Resources/{$oldName}Resource";
            $newResource = "{$modulePath}/app/Filament/Resources/{$newName}Resource";
            if ($this->files->exists($oldResource)) {
                $this->files->moveDirectory($oldResource, $newResource);
                
                $oldResourceFile = "{$newResource}/{$oldName}Resource.php";
                $newResourceFile = "{$newResource}/{$newName}Resource.php";
                if ($this->files->exists($oldResourceFile)) {
                    $this->files->move($oldResourceFile, $newResourceFile);
                }
            }
        }
    }

    protected function updateAppReferences(string $oldName, string $newName): void
    {
        if (empty($this->changes['app_references'])) {
            return;
        }

        $oldNamespace = "Modules\\{$oldName}";
        $newNamespace = "Modules\\{$newName}";

        foreach ($this->changes['app_references'] as $file) {
            $filePath = base_path($file);
            $content = $this->files->get($filePath);
            
            $content = str_replace($oldNamespace, $newNamespace, $content);
            $content = $this->replaceModuleReferences($content, $oldName, $newName);
            
            $this->files->put($filePath, $content);
        }

        $this->line("  <fg=green>✔</> Updated " . count($this->changes['app_references']) . " app files");
    }

    protected function updateModuleStatus(string $oldName, string $newName): void
    {
        $statusFile = base_path('modules_statuses.json');
        
        if (!$this->files->exists($statusFile)) {
            return;
        }

        $statuses = json_decode($this->files->get($statusFile), true);

        if (isset($statuses[$oldName])) {
            $statuses[$newName] = $statuses[$oldName];
            unset($statuses[$oldName]);
            
            $this->files->put($statusFile, json_encode($statuses, JSON_PRETTY_PRINT) . "\n");
            $this->line("  <fg=green>✔</> Updated modules_statuses.json");
        }
    }

    protected function displayNextSteps(string $newName): void
    {
        $this->info('Next steps:');
        $this->line("  1. Clear caches: <fg=yellow>php artisan optimize:clear</>");
        $this->line("  2. Verify the module: <fg=yellow>php artisan modular:list</>");
        
        if (LaravelModularServiceProvider::hasFilament()) {
            $this->line("  3. Update panel provider if using Filament");
        }
        
        $this->newLine();
        $this->info("📁 Module location: <fg=cyan>Modules/{$newName}/</>");
    }
}
