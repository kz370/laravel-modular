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
- Multi-locale translation file generation
- Backup functionality for module renaming
- Dry-run mode for both make and rename commands
- Integration with nwidart/laravel-modules

### Features
- Auto-detects Filament resource layout (nested/flat)
- Auto-detects form schema and table class patterns
- Auto-detects available locales
- Auto-detects model patterns (translatable, soft deletes)
- Configurable directory structure
- Custom directories support
- Service provider with Filament helper method
