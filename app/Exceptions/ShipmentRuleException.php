<?php

namespace App\Exceptions;

use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ShipmentRuleException extends HttpException
{
    public function __construct(string $message, int $status = 422, public readonly array $details = [])
    {
        parent::__construct($status, $message);
    }

    /** 409: status/kondisi shipment tidak cocok dengan permintaan. */
    public static function conflict(string $message, string $reason, array $details = []): self
    {
        return new self($message, 409, ['reason' => $reason] + $details);
    }

    /** 422: data yang dikirim ditolak (GPS, foto, waktu). */
    public static function rejected(string $message, string $reason, array $details = []): self
    {
        return new self($message, 422, ['reason' => $reason] + $details);
    }

    public function render(): JsonResponse
    {
        return ApiResponse::error($this->getMessage(), $this->details, $this->getStatusCode());
    }
}