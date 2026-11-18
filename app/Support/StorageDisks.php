<?php

namespace App\Support;

use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

/** Satu pintu untuk mengetahui disk mana yang dipakai dan seperti apa wujudnya. */
final class StorageDisks
{
    public static function photos(): string
    {
        return (string) config('logitrack.photo.disk', 'local');
    }

    public static function reports(): string
    {
        return (string) config('logitrack.report.disk', 'local');
    }

    public static function isConfigured(string $disk): bool
    {
        return is_array(config("filesystems.disks.{$disk}"));
    }

    /** @throws InvalidArgumentException bila disk tidak ada di config/filesystems.php */
    public static function filesystem(string $disk): FilesystemAdapter
    {
        if (! self::isConfigured($disk)) {
            throw new InvalidArgumentException("Disk \"{$disk}\" tidak ada di config/filesystems.php.");
        }

        /** @var FilesystemAdapter $filesystem */
        $filesystem = Storage::disk($disk);

        return $filesystem;
    }

    /** @return array{driver: string, location: string, shared: bool} */
    public static function describe(string $disk): array
    {
        $config = (array) config("filesystems.disks.{$disk}", []);
        $driver = (string) ($config['driver'] ?? '?');

        $location = match ($driver) {
            'local' => (string) ($config['root'] ?? '?'),
            's3' => 'bucket '.($config['bucket'] ?? '?').' @ '.($config['endpoint'] ?: 'AWS'),
            default => $driver,
        };

        // Dipakai bersama antar instance? S3 ya. Disk lokal hanya bila itu disk "shared".
        $shared = $driver === 's3' || $disk === 'shared';

        return ['driver' => $driver, 'location' => $location, 'shared' => $shared];
    }
}