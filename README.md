# Mautic Custom Objects Bundle

Enterprise marketing automation extension for Mautic 5/6/7.

## Overview

This Mautic plugin extends Mautic with Custom Objects functionality, enabling complex data modeling, relationship management, and advanced segmentation capabilities.

## Installation

### Via Composer

```bash
composer require mautic/custom-objects-bundle
```

### Manual Installation

1. Download the latest release
2. Extract to `mautic/plugins/CustomObjectsBundle`
3. Clear cache: `php bin/console cache:clear`
4. Install database schema: `php bin/console mautic:plugins:reload`

## Requirements

- **Mautic:** 5.x, 6.x, or 7.x
- **PHP:** 8.1+ (8.2+ for Mautic 7.x)
- **Symfony:** 5.4+ (6.4+ for Mautic 6.x/7.x)
- **Database:** MySQL 5.7+ or MariaDB 10.3+

## Features

- **Custom Objects**: Define custom entities with flexible field types
- **Relationships**: Link Custom Objects to Contacts, Companies, and other Custom Objects
- **Segmentation**: Filter contacts using Custom Object data
- **Tokens**: Use Custom Object data in emails and landing pages
- **Import/Export**: Bulk data operations
- **API**: Full REST API support
- **Performance**: Optimized queries with caching layer

## Documentation

See the [monorepo root README](../README.md) for full project documentation.

## Development

### Running Tests

```bash
composer install
./vendor/bin/phpunit
```

### Code Quality

```bash
./vendor/bin/php-cs-fixer fix --dry-run --diff
./vendor/bin/phpstan analyse
```

## License

MIT License - see [LICENSE](../LICENSE)

## Support

- **Issues**: [GitHub Issues](https://github.com/Torn-Marketing/mc-cs-plugin-custom-objects/issues)
- **Discussions**: [GitHub Discussions](https://github.com/Torn-Marketing/mc-cs-plugin-custom-objects/discussions)
