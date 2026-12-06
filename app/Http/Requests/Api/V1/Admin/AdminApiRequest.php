<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Base request for the management API. Authorization is enforced by the
 * api.permission route middleware (token ability + staff permission), so the
 * form requests only validate input.
 */
abstract class AdminApiRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }
}
