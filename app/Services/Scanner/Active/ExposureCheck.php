<?php

namespace App\Services\Scanner\Active;

/**
 * A well-known path together with the content that proves it is really exposed.
 */
final readonly class ExposureCheck
{
    public function __construct(
        public string $ruleCode,
        public string $path,
        public string $signature,
    ) {}

    /**
     * @return list<self>
     */
    public static function forHost(string $host): array
    {
        $env = '~^\s*(?:export\s+)?[A-Z][A-Z0-9_]{2,}\s*=~m';
        $sql = '~(?:CREATE TABLE|INSERT INTO|-- MySQL dump|-- PostgreSQL database dump|-- MariaDB dump)~i';
        $zip = '~^PK\x03\x04~';
        $gzip = '~^\x1f\x8b\x08~';
        $name = explode('.', $host)[0];

        $checks = [
            ['EXPOSED_ENV', '/.env', $env],
            ['EXPOSED_ENV', '/.env.production', $env],
            ['EXPOSED_ENV', '/.env.backup', $env],
            ['EXPOSED_GIT', '/.git/HEAD', '~^(?:ref: refs/|[0-9a-f]{40}\s*$)~'],
            ['EXPOSED_GIT', '/.git/config', '~^\s*\[core\]~m'],
            ['EXPOSED_BACKUP', '/backup.zip', $zip],
            ['EXPOSED_BACKUP', '/backup.tar.gz', $gzip],
            ['EXPOSED_BACKUP', '/backup.sql', $sql],
            ['EXPOSED_BACKUP', '/database.sql', $sql],
            ['EXPOSED_BACKUP', '/dump.sql', $sql],
            ['EXPOSED_BACKUP', "/{$name}.zip", $zip],
            ['EXPOSED_BACKUP', "/{$name}.sql", $sql],
            ['EXPOSED_BACKUP', '/wp-config.php.bak', '~DB_(?:NAME|PASSWORD)~'],
            ['EXPOSED_DEBUG', '/phpinfo.php', '~<title>[^<]*phpinfo\(\)~i'],
            ['EXPOSED_DEBUG', '/info.php', '~<title>[^<]*phpinfo\(\)~i'],
            ['EXPOSED_DEBUG', '/server-status', '~<title>Apache Status</title>~i'],
            ['EXPOSED_DEBUG', '/storage/logs/laravel.log', '~^\[\d{4}-\d{2}-\d{2}[ T][\d:.+-]+\] \w+\.[A-Z]+:~m'],
        ];

        return array_map(fn (array $check): self => new self(...$check), $checks);
    }
}
