<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Admin;

use App\Agovena\Webhooks\WebhookEventCatalog;
use App\Models\WebhookEndpoint;
use Illuminate\Validation\Rule;

final class WebhookEndpointRequest extends AdminApiRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $endpoint = $this->route('webhook');
        $creating = ! $endpoint instanceof WebhookEndpoint;
        $required = $creating ? 'required' : 'sometimes';

        return [
            'name' => [$required, 'string', 'max:120'],
            'destination' => ['sometimes', 'string', Rule::in(['http', 'discord'])],
            'url' => [$required, 'url:https', 'max:2000'],
            'secret' => [$creating ? 'required' : 'nullable', 'string', 'max:500'],
            'events' => [$required, 'array', 'min:1'],
            'events.*' => ['string', Rule::in(app(WebhookEventCatalog::class)->all())],
            'active' => ['sometimes', 'boolean'],
        ];
    }
}
