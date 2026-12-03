<?php

namespace App\Support;

use DOMDocument;

/**
 * Logo (terang dan gelap) dan favicon dari public/. Hanya berkas yang ada dan aman yang dipakai;
 * selain itu hasilnya null, dan panel menampilkan tulisan merek seperti biasa (tidak ada gambar rusak).
 */
final class Brand
{
    public const MAX_BYTES = 262144;

    /** kunci => [kunci config, ekstensi yang diizinkan] */
    private const ASSETS = [
        'light' => ['logo_light', ['svg', 'png', 'webp']],
        'dark' => ['logo_dark', ['svg', 'png', 'webp']],
        'favicon' => ['favicon', ['svg', 'png', 'ico', 'webp']],
    ];

    /** @return string[] */
    public static function keys(): array
    {
        return array_keys(self::ASSETS);
    }

    public static function relativePath(string $key): string
    {
        if (! isset(self::ASSETS[$key])) {
            return '';
        }

        return ltrim(str_replace('\\', '/', trim((string) config('logitrack.brand.'.self::ASSETS[$key][0], ''))), '/');
    }

    public static function file(string $key): string
    {
        return self::base().DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, self::relativePath($key));
    }

    /** Alamat relatif-root dengan nomor versi (/images/x.svg?v=123), atau null bila berkas tidak ada atau tidak aman. */
    public static function url(string $key): ?string
    {
        if (self::problems($key) !== []) {
            return null;
        }

        $path = implode('/', array_map('rawurlencode', explode('/', self::relativePath($key))));

        return '/'.$path.'?v='.filemtime(self::file($key));
    }

    /** @return string[] daftar masalah; kosong = aman dipakai */
    public static function problems(string $key): array
    {
        if (! isset(self::ASSETS[$key])) {
            return ['kunci tidak dikenal'];
        }

        $relative = self::relativePath($key);

        if ($relative === '') {
            return ['belum diatur'];
        }

        if (str_contains($relative, '..')) {
            return ['jalur tidak valid'];
        }

        $file = self::file($key);

        if (! is_file($file)) {
            return ['berkas tidak ada'];
        }

        $problems = [];
        $extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        $size = (int) filesize($file);

        if (! in_array($extension, self::ASSETS[$key][1], true)) {
            $problems[] = 'ekstensi .'.$extension.' tidak didukung';
        }

        if ($size === 0) {
            $problems[] = 'berkas kosong';
        }

        if ($size > self::MAX_BYTES) {
            $problems[] = 'lebih dari 256 KB';
        }

        if ($extension === 'svg' && $size > 0 && $size <= self::MAX_BYTES) {
            $problems = array_merge($problems, self::svgProblems((string) file_get_contents($file)));
        }

        return $problems;
    }

    /** @return array{key: string, path: string, exists: bool, bytes: int, problems: string[], url: ?string} */
    public static function inspect(string $key): array
    {
        $path = self::relativePath($key);
        $exists = $path !== '' && ! str_contains($path, '..') && is_file(self::file($key));

        return [
            'key' => $key,
            'path' => $path,
            'exists' => $exists,
            'bytes' => $exists ? (int) filesize(self::file($key)) : 0,
            'problems' => self::problems($key),
            'url' => self::url($key),
        ];
    }

    /** Berkas gambar yang ada di public/images (untuk membantu menamai ulang atau mengatur .env). */
    public static function candidates(): array
    {
        $dir = self::base().DIRECTORY_SEPARATOR.'images';

        if (! is_dir($dir)) {
            return [];
        }

        $found = [];
        foreach (scandir($dir) ?: [] as $name) {
            if (in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), ['svg', 'png', 'ico', 'webp'], true)) {
                $found[] = 'images/'.$name;
            }
        }

        sort($found);

        return $found;
    }

    /** Tinggi logo; hanya satuan CSS yang aman (nilai dari .env tidak boleh menyisipkan gaya lain). */
    public static function height(): string
    {
        $height = trim((string) config('logitrack.brand.logo_height', '2.25rem'));

        return preg_match('/^\d+(\.\d+)?(rem|em|px)$/', $height) === 1 ? $height : '2.25rem';
    }

    /** true = logo sudah memuat nama merek, jadi header tidak menambah tulisan sendiri. */
    public static function logoHasName(): bool
    {
        return (bool) config('logitrack.brand.logo_has_name', true);
    }

    private static function base(): string
    {
        return rtrim((string) (config('logitrack.brand.base') ?: public_path()), '/\\');
    }

    /** @return string[] */
    private static function svgProblems(string $content): array
    {
        $content = ltrim($content, "\xEF\xBB\xBF \t\r\n");   // BOM dari aplikasi desain Windows

        $previous = libxml_use_internal_errors(true);
        $doc = new DOMDocument;
        $loaded = $doc->loadXML($content, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (! $loaded || $doc->documentElement === null) {
            return ['bukan XML/SVG yang valid (peramban akan menampilkan gambar rusak)'];
        }

        $root = $doc->documentElement;

        if (strtolower($root->localName) !== 'svg') {
            return ['elemen akar bukan <svg>'];
        }

        $problems = [];

        if (! $root->hasAttribute('viewBox') && ! ($root->hasAttribute('width') && $root->hasAttribute('height'))) {
            $problems[] = 'tanpa viewBox atau width+height (tampil 0 piksel)';
        }

        if (preg_match('/<script|<foreignObject|\son[a-z]+\s*=|javascript:/i', $content) === 1) {
            $problems[] = 'memuat skrip atau elemen berbahaya';
        }

        return $problems;
    }
}