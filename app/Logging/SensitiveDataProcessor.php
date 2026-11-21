<?php

namespace App\Logging;

use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;

/** Menyamarkan password, token, dan rahasia sebelum ditulis ke log. */
final class SensitiveDataProcessor implements ProcessorInterface
{
    public const MASK = '[DISEMBUNYIKAN]';

    private const SENSITIVE_KEY = '/(pass(word|wd)?|secret|token|authorization|api[_-]?key|cookie|csrf|bearer|private[_-]?key)/i';

    public function __invoke(LogRecord $record): LogRecord
    {
        return new LogRecord(
            datetime: $record->datetime,
            channel: $record->channel,
            level: $record->level,
            message: $this->scrubString($record->message),
            context: $this->scrubArray($record->context),
            extra: $this->scrubArray($record->extra),
            formatted: $record->formatted,
        );
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>
     */
    private function scrubArray(array $data): array
    {
        $out = [];

        foreach ($data as $key => $value) {
            if (is_string($key) && preg_match(self::SENSITIVE_KEY, $key)) {
                $out[$key] = self::MASK;
            } elseif (is_array($value)) {
                $out[$key] = $this->scrubArray($value);
            } elseif (is_string($value)) {
                $out[$key] = $this->scrubString($value);
            } else {
                $out[$key] = $value; // angka, boolean, objek (mis. exception) dibiarkan
            }
        }

        return $out;
    }

    private function scrubString(string $text): string
    {
        // Authorization: Bearer xxx
        $text = (string) preg_replace('/Bearer\s+[A-Za-z0-9\-\._~\+\/]+=*/i', 'Bearer '.self::MASK, $text);

        // Token Sanctum berbentuk "12|abcdef..."
        return (string) preg_replace('/\b\d{1,10}\|[A-Za-z0-9]{30,}\b/', self::MASK, $text);
    }
}