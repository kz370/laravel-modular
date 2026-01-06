<?php

namespace Kz370\LaravelModular\Support;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;

class ModuleAnalyzer
{
    protected Filesystem $files;
    protected array $config;
    protected array $analysis = [];

    public function __construct(Filesystem $files, array $config)
    {
        $this->files = $files;
        $this->config = $config;
    }

    /**
     * Analyze the current project structure to infer patterns.
     */
    public function analyze(): array
    {
        if (!$this->config['auto_detect_patterns']) {
            return $this->getConfiguredPatterns();
        }

        $this->analyzeFilament();
        $this->analyzeModels();
        $this->analyzePolicies();
        $this->analyzeControllers();
        $this->analyzeLocales();
        $this->analyzeServiceProviders();
        $this->analyzeRoutes();
        $this->analyzeMigrations();

        return $this->analysis;
    }

    /**
     * Get patterns from config instead of auto-detecting.
     */
    protected function getConfiguredPatterns(): array
    {
        $filamentConfig = $this->config['filament'] ?? [];
        
        return [
            'filament' => [
                'exists' => $this->hasFilament() && ($filamentConfig['enabled'] ?? true),
                'layout' => $filamentConfig['layout'] ?? 'nested',
                'subdirectories' => $filamentConfig['subdirectories'] ?? ['Pages', 'Schemas', 'Tables'],
                'hasFormSchemas' => $filamentConfig['generate_form_schemas'] ?? true,
                'hasTableClasses' => $filamentConfig['generate_table_classes'] ?? true,
                'hasPages' => true,
            ],
            'models' => [
                'exists' => true,
                'namespace' => 'App\\Models',
                'usesTranslatable' => $this->config['models']['use_translatable'] ?? false,
                'usesSoftDeletes' => $this->config['models']['use_soft_deletes'] ?? false,
            ],
            'policies' => [
                'exists' => true,
                'pattern' => $this->config['policies']['base_class'] ? 'BasePolicy' : 'standalone',
                'hasBasePolicy' => !empty($this->config['policies']['base_class']),
                'baseClass' => $this->config['policies']['base_class'] ?? null,
            ],
            'locales' => $this->config['locales'] ?? $this->detectLocales(),
            'serviceProviders' => [
                'hasFilamentPanels' => $this->hasFilament(),
                'panels' => [],
            ],
        ];
    }

    /**
     * Check if Filament is installed.
     */
    protected function hasFilament(): bool
    {
        return class_exists(\Filament\Panel::class);
    }

    /**
     * Analyze Filament resource structure.
     */
    protected function analyzeFilament(): void
    {
        if (!$this->hasFilament()) {
            $this->analysis['filament'] = [
                'exists' => false,
                'layout' => 'flat',
                'subdirectories' => [],
                'hasFormSchemas' => false,
                'hasTableClasses' => false,
                'hasPages' => false,
                'namespace' => 'App\\Filament\\Resources',
            ];
            return;
        }

        $resourcePath = app_path('Filament/Resources');
        
        if (!$this->files->exists($resourcePath)) {
            $this->analysis['filament'] = [
                'exists' => true,
                'layout' => $this->config['filament']['layout'] ?? 'nested',
                'subdirectories' => $this->config['filament']['subdirectories'] ?? ['Pages', 'Schemas', 'Tables'],
                'hasFormSchemas' => $this->config['filament']['generate_form_schemas'] ?? true,
                'hasTableClasses' => $this->config['filament']['generate_table_classes'] ?? true,
                'hasPages' => true,
                'namespace' => 'App\\Filament\\Resources',
            ];
            return;
        }

        $subdirectories = [];
        $hasFormSchemas = false;
        $hasTableClasses = false;
        $hasPages = false;
        $layout = 'flat';
        $sampleResource = null;

        $resourceDirs = $this->files->directories($resourcePath);
        
        foreach ($resourceDirs as $dir) {
            $dirName = basename($dir);
            
            if (Str::endsWith($dirName, 'Resource')) {
                $layout = 'nested';
                $sampleResource = $dir;
                
                $subDirs = $this->files->directories($dir);
                foreach ($subDirs as $subDir) {
                    $subDirName = basename($subDir);
                    if (!in_array($subDirName, $subdirectories)) {
                        $subdirectories[] = $subDirName;
                    }
                    
                    if ($subDirName === 'Schemas') {
                        $schemaFiles = $this->files->glob("{$subDir}/*Form.php");
                        if (!empty($schemaFiles)) {
                            $hasFormSchemas = true;
                        }
                    }
                    
                    if ($subDirName === 'Tables') {
                        $tableFiles = $this->files->glob("{$subDir}/*Table.php");
                        if (!empty($tableFiles)) {
                            $hasTableClasses = true;
                        }
                    }
                    
                    if ($subDirName === 'Pages') {
                        $hasPages = true;
                    }
                }
            }
        }

        $resourcePatterns = [];
        if ($sampleResource) {
            $resourcePatterns = $this->analyzeResourceFile($sampleResource);
        }

        $this->analysis['filament'] = [
            'exists' => true,
            'layout' => $layout,
            'subdirectories' => $subdirectories,
            'hasFormSchemas' => $hasFormSchemas,
            'hasTableClasses' => $hasTableClasses,
            'hasPages' => $hasPages,
            'namespace' => 'App\\Filament\\Resources',
            'patterns' => $resourcePatterns,
        ];
    }

    /**
     * Analyze a specific resource file for patterns.
     */
    protected function analyzeResourceFile(string $resourceDir): array
    {
        $patterns = [
            'usesNavigationGroups' => false,
            'usesTranslations' => false,
            'hasCustomQueries' => false,
            'hasRelations' => false,
            'pageTypes' => [],
        ];

        $resourceFiles = $this->files->glob("{$resourceDir}/*.php");
        foreach ($resourceFiles as $file) {
            if (Str::endsWith($file, 'Resource.php')) {
                $content = $this->files->get($file);
                
                if (strpos($content, 'navigationGroup') !== false) {
                    $patterns['usesNavigationGroups'] = true;
                }
                
                if (strpos($content, '__(\'') !== false || strpos($content, '__("') !== false) {
                    $patterns['usesTranslations'] = true;
                }
                
                if (strpos($content, 'getEloquentQuery') !== false || 
                    strpos($content, 'modifyQueryUsing') !== false) {
                    $patterns['hasCustomQueries'] = true;
                }
                
                if (strpos($content, 'getRelations') !== false) {
                    $patterns['hasRelations'] = true;
                }
            }
        }

        $pagesDir = "{$resourceDir}/Pages";
        if ($this->files->exists($pagesDir)) {
            $pageFiles = $this->files->files($pagesDir);
            foreach ($pageFiles as $file) {
                $filename = basename($file);
                if (Str::startsWith($filename, 'List')) {
                    $patterns['pageTypes'][] = 'List';
                } elseif (Str::startsWith($filename, 'Create')) {
                    $patterns['pageTypes'][] = 'Create';
                } elseif (Str::startsWith($filename, 'Edit')) {
                    $patterns['pageTypes'][] = 'Edit';
                } elseif (Str::startsWith($filename, 'View')) {
                    $patterns['pageTypes'][] = 'View';
                }
            }
            $patterns['pageTypes'] = array_unique($patterns['pageTypes']);
        }

        return $patterns;
    }

    /**
     * Analyze model patterns.
     */
    protected function analyzeModels(): void
    {
        $modelPath = app_path('Models');
        
        if (!$this->files->exists($modelPath)) {
            $this->analysis['models'] = [
                'exists' => false,
                'namespace' => 'App\\Models',
                'usesTranslatable' => $this->config['models']['use_translatable'] ?? false,
                'usesSoftDeletes' => $this->config['models']['use_soft_deletes'] ?? false,
                'traits' => [],
            ];
            return;
        }

        $usesTranslatable = false;
        $usesSoftDeletes = false;
        $traits = [];

        $modelFiles = $this->files->files($modelPath);
        foreach ($modelFiles as $file) {
            $content = $this->files->get($file);
            
            if (strpos($content, 'HasTranslations') !== false || 
                strpos($content, 'Translatable') !== false) {
                $usesTranslatable = true;
            }
            
            if (strpos($content, 'SoftDeletes') !== false) {
                $usesSoftDeletes = true;
            }
        }

        $this->analysis['models'] = [
            'exists' => true,
            'namespace' => 'App\\Models',
            'usesTranslatable' => $usesTranslatable,
            'usesSoftDeletes' => $usesSoftDeletes,
            'traits' => $traits,
        ];
    }

    /**
     * Analyze policy patterns.
     */
    protected function analyzePolicies(): void
    {
        $policyPath = app_path('Policies');
        
        if (!$this->files->exists($policyPath)) {
            $this->analysis['policies'] = [
                'exists' => false,
                'pattern' => 'standalone',
                'hasBasePolicy' => false,
                'namespace' => 'App\\Policies',
            ];
            return;
        }

        $hasBasePolicy = $this->files->exists("{$policyPath}/BasePolicy.php");
        $pattern = $hasBasePolicy ? 'BasePolicy' : 'standalone';

        $this->analysis['policies'] = [
            'exists' => true,
            'pattern' => $pattern,
            'hasBasePolicy' => $hasBasePolicy,
            'namespace' => 'App\\Policies',
        ];
    }

    /**
     * Analyze controller patterns.
     */
    protected function analyzeControllers(): void
    {
        $controllerPath = app_path('Http/Controllers');
        
        $this->analysis['controllers'] = [
            'exists' => $this->files->exists($controllerPath),
            'namespace' => 'App\\Http\\Controllers',
        ];
    }

    /**
     * Analyze available locales.
     */
    protected function analyzeLocales(): void
    {
        $this->analysis['locales'] = $this->detectLocales();
    }

    /**
     * Detect available locales.
     */
    protected function detectLocales(): array
    {
        // Check config first
        if (!empty($this->config['locales'])) {
            return $this->config['locales'];
        }

        $locales = config('localization.locales', []);
        
        if (empty($locales)) {
            $langPath = resource_path('lang');
            if ($this->files->exists($langPath)) {
                $locales = array_map('basename', $this->files->directories($langPath));
            }
        }

        if (empty($locales)) {
            $locales = ['en'];
        }

        return $locales;
    }

    /**
     * Analyze service provider patterns.
     */
    protected function analyzeServiceProviders(): void
    {
        $providersPath = app_path('Providers');
        
        $patterns = [
            'namespace' => 'App\\Providers',
            'hasFilamentPanels' => false,
            'panels' => [],
        ];

        $filamentPath = "{$providersPath}/Filament";
        if ($this->files->exists($filamentPath) && $this->hasFilament()) {
            $patterns['hasFilamentPanels'] = true;
            
            $panelFiles = $this->files->files($filamentPath);
            foreach ($panelFiles as $file) {
                $content = $this->files->get($file);
                
                if (preg_match("/->id\s*\(\s*['\"]([^'\"]+)['\"]\s*\)/", $content, $matches)) {
                    $patterns['panels'][] = [
                        'id' => $matches[1],
                        'file' => basename($file),
                        'usesDiscovery' => strpos($content, 'discoverResources') !== false,
                    ];
                }
            }
        }

        $this->analysis['serviceProviders'] = $patterns;
    }

    /**
     * Analyze route patterns.
     */
    protected function analyzeRoutes(): void
    {
        $routesPath = base_path('routes');
        
        $this->analysis['routes'] = [
            'hasWebRoutes' => $this->files->exists("{$routesPath}/web.php"),
            'hasApiRoutes' => $this->files->exists("{$routesPath}/api.php"),
            'hasConsoleRoutes' => $this->files->exists("{$routesPath}/console.php"),
        ];
    }

    /**
     * Analyze migration patterns.
     */
    protected function analyzeMigrations(): void
    {
        $migrationsPath = database_path('migrations');
        
        $this->analysis['migrations'] = [
            'exists' => $this->files->exists($migrationsPath),
            'usesTimestampPrefix' => true,
        ];
    }

    /**
     * Get the analysis results.
     */
    public function getAnalysis(): array
    {
        return $this->analysis;
    }
}
