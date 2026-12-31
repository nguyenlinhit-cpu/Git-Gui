<?php
/**
 * Làm gì: Cung cấp phần hỗ trợ chung cho các nhóm nhận yêu cầu từ giao diện.
 */


declare(strict_types=1);

namespace App\Http;

abstract class EndpointController
{
    /**
     * Làm gì: Ghi nhớ phần hỗ trợ chung của lần nhận yêu cầu này.
     */
    public function __construct(protected readonly ApiContext $context)
    {
    }
}
