<?php

declare(strict_types=1);

namespace Despacho\Exception;

/**
 * API error `plan_required` (HTTP 403): Recurso indisponível no plano atual.
 */
final class PlanRequiredException extends ApiException
{
    public const ERROR_CODE = 'plan_required';
}
