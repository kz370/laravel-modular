<?php

namespace Kz370\LaravelModular\Commands;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;
use Kz370\LaravelModular\LaravelModularServiceProvider;
use Kz370\LaravelModular\Support\ModuleAnalyzer;
use Kz370\LaravelModular\Support\ModuleGenerator;
use Nwidart\Modules\Contracts\ActivatorInterface;
use Nwidart\Modules\Generators\ModuleGenerator as NwidartModuleGenerator;

class ModuleMakeCommand extends Command
{
    protected $signature = 'modular:make 
        {name : The name of the module (StudlyCased, e.g., "StudentManagement")}
        {--dry-run : Preview what would be created without actually creating files}
        {--with-filament : Generate Filament resources (only if Filament is installed)}
        {--plain : Generate a basic module without additional scaffolding}
        {--force : Force overwriting existing module}';

    protected $description = 'Create a new module with pattern inference and optional Filament support';

    protected Filesystem $files;
    protected ModuleAnalyzer $analyzer;
    protected ModuleGenerator $generator;
    protected array $config;

    public function __construct(
        Filesystem $files, 
        ModuleAnalyzer $analyzer, 
        ModuleGenerator $generator
    ) {
        parent::__construct();
        $this->files = $files;
        $this->analyzer = $analyzer;
        $this->generator = $generator;
    }

    public function handle(): int
    {
        $this->config = config('laravel-modular');
        
        $name = $this->argument('name');
        $dryRun = $this->option('dry-run');
        $withFilament = $this->option('with-filament');
        $plain = $this->option('plain');
        $force = $this->option('force');

        // Validate module name
        if (!$this->validateModuleName($name)) {
            return self::FAILURE;
        }

        // Check if module already exists
        $modulePath = base_path("Modules/{$name}");
        if ($this->files->exists($modulePath) && !$force) {
            $this->error("Module '{$name}' already exists at: {$modulePath}");
            $this->line("Use <fg=yellow>--force</> to overwrite.");
            return self::FAILURE;
        }

        // Analyze project structure
        $this->info("Analyzing project structure...");
        $analysis = $this->analyzer->analyze();

        if ($dryRun) {
            $this->warn('DRY RUN - No files will be created');
            $this->newLine();
            $this->displayAnalysis($analysis);
            $this->displayPlannedStructure($name, $withFilament);
            return self::SUCCESS;
        }

        // Create module
        $this->info("Creating module: <fg=cyan>{$name}</>");
        $this->newLine();

        try {
            $this->createBaseModule($name, $plain, $force);
            $this->line("  <fg=green>✔</> Base module structure created");
        } catch (\Exception $e) {
            $this->error("Failed to create module: " . $e->getMessage());
            return self::FAILURE;
        }

        // Generate additional structure from config
        $this->generateCustomStructure($name);

        // Generate translations
        $this->generateTranslations($name, $analysis);

        // Generate Filament resources if requested and available
        if ($withFilament && !$plain) {
            if ($this->hasFilament()) {
                $this->generateFilamentResources($name, $analysis);
            } else {
                $this->warn("  <fg=yellow>⚠</> Filament not installed - skipping resource generation");
            }
        }

        $this->newLine();
        $this->info("✨ Module <fg=cyan>{$name}</> created successfully!");
        $this->newLine();
        
        $this->displayNextSteps($name, $withFilament && $this->hasFilament());

        return self::SUCCESS;
    }

    protected function validateModuleName(string $name): bool
    {
        if (!preg_match('/^[A-Z][a-zA-Z0-9]*$/', $name)) {
            $this->error("Invalid module name: '{$name}'");
            $this->line("Module names must be StudlyCase (e.g., 'StudentManagement')");
            return false;
        }

        $reserved = ['App', 'Module', 'Modules', 'Core', 'System', 'Laravel'];
        if (in_array($name, $reserved)) {
            $this->error("Module name '{$name}' is reserved.");
            return false;
        }

        return true;
    }

    protected function createBaseModule(string $name, bool $plain, bool $force): void
    {
        $moduleType = $plain ? 'plain' : 'web';
        
        // Get author config from modules config
        $authorName = config('modules.composer.author.name', 'Developer');
        $authorEmail = config('modules.composer.author.email', 'dev@example.com');
        $vendor = config('modules.composer.vendor', 'app');
        
        $generator = new NwidartModuleGenerator($name);
        $generator
            ->setFilesystem($this->laravel['files'])
            ->setModule($this->laravel['modules'])
            ->setConfig($this->laravel['config'])
            ->setActivator($this->laravel[ActivatorInterface::class])
            ->setConsole($this)
            ->setComponent($this->components)
            ->setForce($force)
            ->setType($moduleType)
            ->setActive(true)
            ->setAuthor($authorName, $authorEmail)
            ->setVendor($vendor);
        
        $generator->generate();
    }

    protected function generateCustomStructure(string $name): void
    {
        $modulePath = base_path("Modules/{$name}");
        
        // Merge default structure with custom directories
        $structure = array_merge(
            $this->config['structure'] ?? [],
            $this->config['custom_directories'] ?? []
        );

        $created = 0;
        foreach ($structure as $dir => $enabled) {
            if ($enabled) {
                $path = "{$modulePath}/{$dir}";
                if (!$this->files->exists($path)) {
                    $this->files->ensureDirectoryExists($path);
                    $created++;
                }
            }
        }

        if ($created > 0) {
            $this->line("  <fg=green>✔</> Created {$created} additional directories");
        }
    }

    protected function generateTranslations(string $name, array $analysis): void
    {
        $locales = $this->config['locales'] ?? $analysis['locales'] ?? ['en'];
        
        $files = $this->generator->generateTranslations($name, $locales);
        
        if (!empty($files)) {
            $this->line("  <fg=green>✔</> Generated translations for: " . implode(', ', $locales));
        }
    }

    protected function generateFilamentResources(string $name, array $analysis): void
    {
        $this->info("Generating Filament resources...");
        
        $files = $this->generator->generateFilamentResources($name, $analysis);
        
        if (!empty($files)) {
            $modelName = Str::singular($name);
            $this->line("  <fg=green>✔</> Generated resource: {$modelName}Resource");
            
            // Update service provider
            if ($this->generator->updateServiceProviderWithFilament($name)) {
                $this->line("  <fg=green>✔</> Added Filament helper to service provider");
            }
        }
    }

    protected function hasFilament(): bool
    {
        return LaravelModularServiceProvider::hasFilament();
    }

    protected function displayAnalysis(array $analysis): void
    {
        $this->info('Detected Project Patterns:');
        
        $rows = [
            ['Model Namespace', $analysis['models']['namespace'] ?? 'App\\Models'],
            ['Uses Translatable', ($analysis['models']['usesTranslatable'] ?? false) ? 'Yes' : 'No'],
            ['Available Locales', implode(', ', $analysis['locales'] ?? ['en'])],
        ];

        if ($this->hasFilament()) {
            $rows = array_merge([
                ['Filament Available', 'Yes'],
                ['Filament Layout', $analysis['filament']['layout'] ?? 'nested'],
                ['Has Form Schemas', ($analysis['filament']['hasFormSchemas'] ?? false) ? 'Yes' : 'No'],
                ['Has Table Classes', ($analysis['filament']['hasTableClasses'] ?? false) ? 'Yes' : 'No'],
            ], $rows);
        } else {
            array_unshift($rows, ['Filament Available', 'No']);
        }

        $this->table(['Pattern', 'Value'], $rows);
    }

    protected function displayPlannedStructure(string $name, bool $withFilament): void
    {
        $this->newLine();
        $this->info("Planned module structure for '{$name}':");
        
        $structure = array_merge(
            $this->config['structure'] ?? [],
            $this->config['custom_directories'] ?? []
        );

        foreach ($structure as $dir => $enabled) {
            if ($enabled) {
                $this->line("  <fg=cyan>Modules/{$name}/{$dir}</>");
            }
        }

        if ($withFilament && $this->hasFilament()) {
            $this->newLine();
            $this->info("Filament resources will also be generated.");
        }
    }

    protected function displayNextSteps(string $name, bool $withFilament): void
    {
        $this->info('Next steps:');
        $this->line("  1. The module is already enabled. Verify with:");
        $this->line("     <fg=yellow>php artisan modular:list</>");
        
        if ($withFilament) {
            $this->newLine();
            $this->line("  2. Register Filament resources in your panel provider:");
            $this->line("     <fg=cyan>\\Modules\\{$name}\\Providers\\{$name}ServiceProvider::registerFilament(\$panel);</>");
        }
        
        $this->newLine();
        $this->line("  " . ($withFilament ? '3' : '2') . ". Run migrations:");
        $this->line("     <fg=yellow>php artisan module:migrate {$name}</>");
        
        $this->newLine();
        $this->info("📁 Module location: <fg=cyan>Modules/{$name}/</>");
    }
}
