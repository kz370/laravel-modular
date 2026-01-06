<?php

namespace Kz370\LaravelModular\Support;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;

class ModuleGenerator
{
    protected Filesystem $files;
    protected array $config;
    protected ModuleAnalyzer $analyzer;
    protected array $createdFiles = [];
    protected string $moduleName;
    protected string $modulePath;
    protected array $analysis;

    public function __construct(Filesystem $files, array $config, ModuleAnalyzer $analyzer)
    {
        $this->files = $files;
        $this->config = $config;
        $this->analyzer = $analyzer;
    }

    /**
     * Check if Filament is available.
     */
    protected function hasFilament(): bool
    {
        return class_exists(\Filament\Panel::class) && ($this->config['filament']['enabled'] ?? true);
    }

    /**
     * Generate Filament resources for a module.
     */
    public function generateFilamentResources(string $moduleName, array $analysis): array
    {
        if (!$this->hasFilament()) {
            return [];
        }

        $this->moduleName = $moduleName;
        $this->modulePath = base_path("Modules/{$moduleName}");
        $this->analysis = $analysis;
        $this->createdFiles = [];

        $modelName = Str::singular($moduleName);
        $resourceName = "{$modelName}Resource";
        $filamentAnalysis = $analysis['filament'] ?? [];

        $layout = $filamentAnalysis['layout'] ?? $this->config['filament']['layout'] ?? 'nested';
        $hasFormSchemas = $filamentAnalysis['hasFormSchemas'] ?? $this->config['filament']['generate_form_schemas'] ?? true;
        $hasTableClasses = $filamentAnalysis['hasTableClasses'] ?? $this->config['filament']['generate_table_classes'] ?? true;

        if ($layout === 'nested') {
            $this->generateNestedFilamentResource(
                $modelName, 
                $resourceName,
                $hasFormSchemas,
                $hasTableClasses
            );
        } else {
            $this->generateFlatFilamentResource($modelName, $resourceName);
        }

        return $this->createdFiles;
    }

    /**
     * Generate nested Filament resource structure.
     */
    protected function generateNestedFilamentResource(
        string $modelName, 
        string $resourceName,
        bool $hasFormSchemas,
        bool $hasTableClasses
    ): void {
        $resourceDir = "{$this->modulePath}/app/Filament/Resources/{$resourceName}";
        $this->files->ensureDirectoryExists($resourceDir);

        // Main resource file
        $this->generateResourceClass($resourceDir, $modelName, $resourceName, $hasFormSchemas, $hasTableClasses);

        // Pages
        $pagesDir = "{$resourceDir}/Pages";
        $this->files->ensureDirectoryExists($pagesDir);
        $this->generateResourcePages($pagesDir, $modelName, $resourceName);

        // Schemas
        if ($hasFormSchemas) {
            $schemasDir = "{$resourceDir}/Schemas";
            $this->files->ensureDirectoryExists($schemasDir);
            $this->generateFormSchema($schemasDir, $modelName);
        }

        // Tables
        if ($hasTableClasses) {
            $tablesDir = "{$resourceDir}/Tables";
            $this->files->ensureDirectoryExists($tablesDir);
            $this->generateTableClass($tablesDir, $modelName);
        }
    }

    /**
     * Generate flat Filament resource structure.
     */
    protected function generateFlatFilamentResource(string $modelName, string $resourceName): void
    {
        $resourcePath = "{$this->modulePath}/app/Filament/Resources";
        $this->files->ensureDirectoryExists($resourcePath);

        $content = $this->getFlatResourceContent($modelName, $resourceName);
        $filePath = "{$resourcePath}/{$resourceName}.php";
        $this->files->put($filePath, $content);
        $this->createdFiles[] = $filePath;
    }

    /**
     * Generate the main resource class.
     */
    protected function generateResourceClass(
        string $resourceDir,
        string $modelName,
        string $resourceName,
        bool $hasFormSchemas,
        bool $hasTableClasses
    ): void {
        $namespace = "Modules\\{$this->moduleName}\\Filament\\Resources\\{$resourceName}";
        $modelNamespace = "Modules\\{$this->moduleName}\\Models\\{$modelName}";
        $lowerName = Str::lower($this->moduleName);
        $modelPlural = Str::plural($modelName);
        $slug = Str::kebab($modelPlural);
        $icon = $this->config['filament']['default_icon'] ?? 'heroicon-o-rectangle-stack';
        
        $schemaImport = $hasFormSchemas 
            ? "use {$namespace}\\Schemas\\{$modelName}Form;\n" 
            : '';
        $tableImport = $hasTableClasses 
            ? "use {$namespace}\\Tables\\{$modelName}Table;\n" 
            : '';
        
        $formMethod = $hasFormSchemas
            ? "return \$form->schema({$modelName}Form::schema());"
            : $this->getInlineFormSchema($modelName);
            
        $tableMethod = $hasTableClasses
            ? "return \$table\n            ->columns({$modelName}Table::columns())\n            ->filters({$modelName}Table::filters())"
            : $this->getInlineTableSchema($modelName);

        $content = <<<PHP
<?php

namespace {$namespace};

use {$namespace}\\Pages;
{$schemaImport}{$tableImport}use {$modelNamespace};
use Filament\\Forms\\Form;
use Filament\\Resources\\Resource;
use Filament\\Tables\\Table;
use Filament\\Tables\\Actions\\DeleteAction;
use Filament\\Tables\\Actions\\DeleteBulkAction;
use Filament\\Tables\\Actions\\EditAction;
use Filament\\Tables\\Actions\\ViewAction;

class {$resourceName} extends Resource
{
    protected static ?string \$model = {$modelName}::class;

    protected static ?string \$navigationIcon = '{$icon}';

    protected static ?string \$navigationGroup = '{$this->moduleName}';

    protected static ?int \$navigationSort = 1;

    protected static ?string \$slug = '{$slug}';

    public static function getNavigationLabel(): string
    {
        return __('{$lowerName}::{$lowerName}.{$modelPlural}');
    }

    public static function getModelLabel(): string
    {
        return __('{$lowerName}::{$lowerName}.{$modelName}');
    }

    public static function getPluralModelLabel(): string
    {
        return __('{$lowerName}::{$lowerName}.{$modelPlural}');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('{$lowerName}::{$lowerName}.navigation_group');
    }

    public static function form(Form \$form): Form
    {
        {$formMethod}
    }

    public static function table(Table \$table): Table
    {
        {$tableMethod}
            ->actions([
                ViewAction::make(),
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->bulkActions([
                DeleteBulkAction::make(),
            ]);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\\List{$modelPlural}::route('/'),
            'create' => Pages\\Create{$modelName}::route('/create'),
            'edit' => Pages\\Edit{$modelName}::route('/{record}/edit'),
        ];
    }
}
PHP;

        $filePath = "{$resourceDir}/{$resourceName}.php";
        $this->files->put($filePath, $content);
        $this->createdFiles[] = $filePath;
    }

    /**
     * Get inline form schema.
     */
    protected function getInlineFormSchema(string $modelName): string
    {
        $lowerName = Str::lower($this->moduleName);
        return <<<PHP
return \$form
            ->schema([
                \\Filament\\Forms\\Components\\Section::make()
                    ->schema([
                        \\Filament\\Forms\\Components\\TextInput::make('name')
                            ->label(__('{$lowerName}::{$lowerName}.name'))
                            ->required()
                            ->maxLength(255),
                    ]),
            ])
PHP;
    }

    /**
     * Get inline table schema.
     */
    protected function getInlineTableSchema(string $modelName): string
    {
        $lowerName = Str::lower($this->moduleName);
        return <<<PHP
return \$table
            ->columns([
                \\Filament\\Tables\\Columns\\TextColumn::make('name')
                    ->label(__('{$lowerName}::{$lowerName}.name'))
                    ->searchable()
                    ->sortable(),
                \\Filament\\Tables\\Columns\\TextColumn::make('created_at')
                    ->label(__('{$lowerName}::{$lowerName}.created_at'))
                    ->dateTime('M d, Y')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([])
PHP;
    }

    /**
     * Get flat resource content.
     */
    protected function getFlatResourceContent(string $modelName, string $resourceName): string
    {
        $namespace = "Modules\\{$this->moduleName}\\Filament\\Resources";
        $modelNamespace = "Modules\\{$this->moduleName}\\Models\\{$modelName}";
        $lowerName = Str::lower($this->moduleName);
        $modelPlural = Str::plural($modelName);
        $slug = Str::kebab($modelPlural);
        $icon = $this->config['filament']['default_icon'] ?? 'heroicon-o-rectangle-stack';

        return <<<PHP
<?php

namespace {$namespace};

use {$modelNamespace};
use Filament\\Forms;
use Filament\\Forms\\Form;
use Filament\\Resources\\Resource;
use Filament\\Tables;
use Filament\\Tables\\Table;

class {$resourceName} extends Resource
{
    protected static ?string \$model = {$modelName}::class;

    protected static ?string \$navigationIcon = '{$icon}';

    protected static ?string \$navigationGroup = '{$this->moduleName}';

    protected static ?string \$slug = '{$slug}';

    public static function getNavigationLabel(): string
    {
        return __('{$lowerName}::{$lowerName}.{$modelPlural}');
    }

    public static function form(Form \$form): Form
    {
        return \$form
            ->schema([
                Forms\\Components\\Section::make()
                    ->schema([
                        Forms\\Components\\TextInput::make('name')
                            ->label(__('{$lowerName}::{$lowerName}.name'))
                            ->required()
                            ->maxLength(255),
                    ]),
            ]);
    }

    public static function table(Table \$table): Table
    {
        return \$table
            ->columns([
                Tables\\Columns\\TextColumn::make('name')
                    ->label(__('{$lowerName}::{$lowerName}.name'))
                    ->searchable()
                    ->sortable(),
                Tables\\Columns\\TextColumn::make('created_at')
                    ->dateTime('M d, Y')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([])
            ->actions([
                Tables\\Actions\\ViewAction::make(),
                Tables\\Actions\\EditAction::make(),
                Tables\\Actions\\DeleteAction::make(),
            ])
            ->bulkActions([
                Tables\\Actions\\DeleteBulkAction::make(),
            ]);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\\List{$modelPlural}::route('/'),
            'create' => Pages\\Create{$modelName}::route('/create'),
            'edit' => Pages\\Edit{$modelName}::route('/{record}/edit'),
        ];
    }
}
PHP;
    }

    /**
     * Generate resource page files.
     */
    protected function generateResourcePages(string $pagesDir, string $modelName, string $resourceName): void
    {
        $namespace = "Modules\\{$this->moduleName}\\Filament\\Resources\\{$resourceName}\\Pages";
        $modelPlural = Str::plural($modelName);

        // List page
        $listContent = <<<PHP
<?php

namespace {$namespace};

use Modules\\{$this->moduleName}\\Filament\\Resources\\{$resourceName}\\{$resourceName};
use Filament\\Actions;
use Filament\\Resources\\Pages\\ListRecords;

class List{$modelPlural} extends ListRecords
{
    protected static string \$resource = {$resourceName}::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\\CreateAction::make(),
        ];
    }
}
PHP;
        $filePath = "{$pagesDir}/List{$modelPlural}.php";
        $this->files->put($filePath, $listContent);
        $this->createdFiles[] = $filePath;

        // Create page
        $createContent = <<<PHP
<?php

namespace {$namespace};

use Modules\\{$this->moduleName}\\Filament\\Resources\\{$resourceName}\\{$resourceName};
use Filament\\Resources\\Pages\\CreateRecord;

class Create{$modelName} extends CreateRecord
{
    protected static string \$resource = {$resourceName}::class;
}
PHP;
        $filePath = "{$pagesDir}/Create{$modelName}.php";
        $this->files->put($filePath, $createContent);
        $this->createdFiles[] = $filePath;

        // Edit page
        $editContent = <<<PHP
<?php

namespace {$namespace};

use Modules\\{$this->moduleName}\\Filament\\Resources\\{$resourceName}\\{$resourceName};
use Filament\\Actions;
use Filament\\Resources\\Pages\\EditRecord;

class Edit{$modelName} extends EditRecord
{
    protected static string \$resource = {$resourceName}::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\\DeleteAction::make(),
        ];
    }
}
PHP;
        $filePath = "{$pagesDir}/Edit{$modelName}.php";
        $this->files->put($filePath, $editContent);
        $this->createdFiles[] = $filePath;
    }

    /**
     * Generate form schema class.
     */
    protected function generateFormSchema(string $schemasDir, string $modelName): void
    {
        $namespace = "Modules\\{$this->moduleName}\\Filament\\Resources\\{$modelName}Resource\\Schemas";
        $lowerName = Str::lower($this->moduleName);

        $content = <<<PHP
<?php

namespace {$namespace};

use Filament\\Forms\\Components\\Section;
use Filament\\Forms\\Components\\TextInput;

class {$modelName}Form
{
    public static function schema(): array
    {
        return [
            Section::make(__('{$lowerName}::{$lowerName}.{$modelName} Details'))
                ->schema([
                    TextInput::make('name')
                        ->label(__('{$lowerName}::{$lowerName}.name'))
                        ->required()
                        ->maxLength(255),
                ])
                ->columns(2),
        ];
    }
}
PHP;
        $filePath = "{$schemasDir}/{$modelName}Form.php";
        $this->files->put($filePath, $content);
        $this->createdFiles[] = $filePath;
    }

    /**
     * Generate table class.
     */
    protected function generateTableClass(string $tablesDir, string $modelName): void
    {
        $namespace = "Modules\\{$this->moduleName}\\Filament\\Resources\\{$modelName}Resource\\Tables";
        $lowerName = Str::lower($this->moduleName);

        $content = <<<PHP
<?php

namespace {$namespace};

use Filament\\Tables\\Columns\\TextColumn;

class {$modelName}Table
{
    public static function columns(): array
    {
        return [
            TextColumn::make('name')
                ->label(__('{$lowerName}::{$lowerName}.name'))
                ->sortable()
                ->searchable(),

            TextColumn::make('created_at')
                ->label(__('{$lowerName}::{$lowerName}.created_at'))
                ->dateTime('M d, Y')
                ->sortable()
                ->toggleable(isToggledHiddenByDefault: true),
        ];
    }

    public static function filters(): array
    {
        return [];
    }
}
PHP;
        $filePath = "{$tablesDir}/{$modelName}Table.php";
        $this->files->put($filePath, $content);
        $this->createdFiles[] = $filePath;
    }

    /**
     * Generate translations for a module.
     */
    public function generateTranslations(string $moduleName, array $locales): array
    {
        $this->moduleName = $moduleName;
        $this->modulePath = base_path("Modules/{$moduleName}");
        $this->createdFiles = [];

        $langPath = "{$this->modulePath}/lang";
        $lowerName = Str::lower($moduleName);
        $modelName = Str::singular($moduleName);
        $modelPlural = Str::plural($modelName);

        foreach ($locales as $locale) {
            $localePath = "{$langPath}/{$locale}";
            $this->files->ensureDirectoryExists($localePath);

            $content = $this->getTranslationContent($locale, $modelName, $modelPlural);
            $filePath = "{$localePath}/{$lowerName}.php";
            $this->files->put($filePath, $content);
            $this->createdFiles[] = $filePath;
        }

        return $this->createdFiles;
    }

    /**
     * Get translation content for a locale.
     */
    protected function getTranslationContent(string $locale, string $modelName, string $modelPlural): string
    {
        if ($locale === 'ar') {
            return <<<PHP
<?php

return [
    'navigation_group' => '{$this->moduleName}',
    
    '{$modelName}' => '{$modelName}',
    '{$modelPlural}' => '{$modelPlural}',
    
    'name' => 'الاسم',
    'created_at' => 'تاريخ الإنشاء',
    
    'created' => 'تم الإنشاء بنجاح.',
    'updated' => 'تم التحديث بنجاح.',
    'deleted' => 'تم الحذف بنجاح.',
];
PHP;
        }

        return <<<PHP
<?php

return [
    'navigation_group' => '{$this->moduleName}',
    
    '{$modelName}' => '{$modelName}',
    '{$modelPlural}' => '{$modelPlural}',
    
    'name' => 'Name',
    'created_at' => 'Created At',
    
    'created' => '{$modelName} created successfully.',
    'updated' => '{$modelName} updated successfully.',
    'deleted' => '{$modelName} deleted successfully.',
];
PHP;
    }

    /**
     * Update service provider with Filament support.
     */
    public function updateServiceProviderWithFilament(string $moduleName): bool
    {
        if (!$this->hasFilament()) {
            return false;
        }

        $modulePath = base_path("Modules/{$moduleName}");
        $providerPath = "{$modulePath}/app/Providers/{$moduleName}ServiceProvider.php";

        if (!$this->files->exists($providerPath)) {
            return false;
        }

        $content = $this->files->get($providerPath);

        if (strpos($content, 'registerFilament') !== false) {
            return true; // Already has Filament support
        }

        $methodToAdd = <<<PHP

    /**
     * Register this module's Filament resources into a panel.
     * 
     * Usage in your panel provider:
     * \\Modules\\{$moduleName}\\Providers\\{$moduleName}ServiceProvider::registerFilament(\$panel);
     */
    public static function registerFilament(\\Filament\\Panel \$panel): void
    {
        \$panel->discoverResources(
            in: module_path('{$moduleName}', 'app/Filament/Resources'),
            for: 'Modules\\\\{$moduleName}\\\\Filament\\\\Resources'
        );
    }
}
PHP;

        $content = preg_replace('/}\s*$/', $methodToAdd, $content);
        $this->files->put($providerPath, $content);

        return true;
    }

    /**
     * Get created files.
     */
    public function getCreatedFiles(): array
    {
        return $this->createdFiles;
    }
}
