<?php

declare(strict_types=1);

namespace App\Agovena\Webhooks\Contracts;

use App\Agovena\Webhooks\WebhookEventDefinition;

/**
 * The webhook events a Module adds, such as a service being provisioned. The Module registers
 * it with WebhookEventCatalog when it boots and publishes the events through
 * WebhookEventPublisher, so Core sends them without knowing the Module.
 *
 * Event names must not collide with Core events or with another Module's events: the first
 * registration wins and later duplicates are ignored. Use the Module's own resource names
 * (service.provisioned, domain.registered).
 */
interface WebhookEventSource
{
    /** The id of the Module that owns these events. */
    public function moduleId(): string;

    /** @return list<WebhookEventDefinition> */
    public function events(): array;
}
