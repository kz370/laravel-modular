# Changelog

All notable changes to `kz370/laravel-modular` will be documented in this file.

## [1.0.0] - 2026-01-06

### Added
- Initial release
- `modular:make` command for creating modules with pattern inference
- `modular:rename` command for safely renaming modules
- `modular:list` command for listing all modules with their status
- Optional Filament v4 resource generation
- Automatic pattern detection from existing codebase
- Configurable module structure
- Backup functionality for module renaming
- Dry-run mode for both make and rename commands
- Integration with nwidart/laravel-modules
- Full set of stubs for Modules (including nwidart defaults), Filament resources, and Translations
- Customizable stubs via `php artisan vendor:publish --tag=laravel-modular-stubs`
- Service provider stub with Filament helper method
- Bundled default configuration for nwidart/laravel-modules (eliminating need for project-level config)

### Features
- Auto-detects Filament resource layout (nested/flat)
- Auto-detects form schema and table class patterns
- Auto-detects available locales
- Auto-detects model patterns (translatable, soft deletes)
- Configurable directory structure
- Service provider with Filament helper method
