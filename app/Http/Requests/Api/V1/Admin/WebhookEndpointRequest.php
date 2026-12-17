<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Admin;

use App\Agovena\Webhooks\WebhookEndpointRules;
use App\Agovena\Webhooks\WebhookEventCatalog;
use App\Models\WebhookEndpoint;

final class WebhookEndpointRequest extends AdminApiRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $endpoint = $this->route('webhook');
        $destination = $this->input('destination');

        return (new WebhookEndpointRules(app(WebhookEventCatalog::class)))->api(
            $endpoint instanceof WebhookEndpoint ? $endpoint : null,
            is_string($destination) ? $destination : null,
        );
    }
}
