<?php

namespace Tests\Unit;

use App\Logging\SensitiveDataProcessor;
use DateTimeImmutable;
use Monolog\Level;
use Monolog\LogRecord;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class SensitiveDataProcessorTest extends TestCase
{
    private function processLog(
    string $message,
    array $context = [],
    array $extra = []
): LogRecord {
    $record = new LogRecord(
        new DateTimeImmutable('2026-11-12 10:00:00'),
        'testing',
        Level::Warning,
        $message,
        $context,
        $extra
    );

    return (new SensitiveDataProcessor)($record);
}

    public function test_sensitive_keys_are_masked_at_any_depth_and_regardless_of_case(): void
    {
        $out = $this->processLog('login', [
            'password' => 'a', 'New_Password' => 'b', 'api_key' => 'c', 'X-Token' => 'd',
            'authorization' => 'e', 'cookie' => 'f',
            'nested' => ['secret' => 'g', 'ok' => 'h', 'deeper' => ['token' => 'i']],
        ]);

        $mask = SensitiveDataProcessor::MASK;

        foreach (['password', 'New_Password', 'api_key', 'X-Token', 'authorization', 'cookie'] as $key) {
            $this->assertSame($mask, $out->context[$key], "{$key} harus disamarkan");
        }
        $this->assertSame($mask, $out->context['nested']['secret']);
        $this->assertSame($mask, $out->context['nested']['deeper']['token']);
        $this->assertSame('h', $out->context['nested']['ok']);
    }

    public function test_ordinary_values_and_types_are_left_alone(): void
    {
        $exception = new RuntimeException('galat');

        $out = $this->processLog('proses', [
            'shipment_id' => 7, 'email' => 'x@t.test', 'distance' => 12.5,
            'flag' => true, 'nothing' => null, 'exception' => $exception,
        ]);

        $this->assertSame(7, $out->context['shipment_id']);
        $this->assertSame('x@t.test', $out->context['email']);
        $this->assertSame(12.5, $out->context['distance']);
        $this->assertTrue($out->context['flag']);
        $this->assertNull($out->context['nothing']);
        $this->assertSame($exception, $out->context['exception']);
    }

    public function test_bearer_and_sanctum_tokens_inside_text_are_masked(): void
    {
        $sanctum = '12|'.str_repeat('Ab1', 14);

        $out = $this->processLog("Header Authorization: Bearer abcDEF123456789 dan token {$sanctum} dipakai", [
            'catatan' => "kirim {$sanctum} ke server",
        ]);

        $this->assertStringNotContainsString('abcDEF123456789', $out->message);
        $this->assertStringNotContainsString($sanctum, $out->message);
        $this->assertStringContainsString(SensitiveDataProcessor::MASK, $out->message);
        $this->assertStringNotContainsString($sanctum, $out->context['catatan']);
    }

    public function test_short_look_alikes_are_not_mistaken_for_tokens_and_the_record_is_preserved(): void
    {
        $out = $this->processLog('nomor 12|abc dan kode 7|x', ['token' => 't'], ['password' => 'p']);

        $this->assertSame('nomor 12|abc dan kode 7|x', $out->message);
        $this->assertSame(SensitiveDataProcessor::MASK, $out->extra['password']);
        $this->assertSame('testing', $out->channel);
        $this->assertSame(Level::Warning, $out->level);
        $this->assertSame('2026-11-12 10:00:00', $out->datetime->format('Y-m-d H:i:s'));
    }
}