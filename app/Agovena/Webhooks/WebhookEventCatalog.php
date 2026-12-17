<?php

declare(strict_types=1);

namespace App\Agovena\Webhooks;

use App\Agovena\Webhooks\Contracts\WebhookEventSource;

/**
 * Every webhook event the store can send: Core's own events plus the events Modules register
 * through a WebhookEventSource when they boot. A Module that predates this registry simply adds
 * no events. Names are unique: the first definition of a name wins, so a Module cannot replace a
 * Core event.
 */
final class WebhookEventCatalog
{
    public const ALL = '*';

    /** @var array<string, array{definition: WebhookEventDefinition, source: string}>|null */
    private ?array $entries = null;

    /** @var list<WebhookEventSource> */
    private array $sources = [];

    public function register(WebhookEventSource $source): void
    {
        $this->sources[] = $source;
        $this->entries = null;
    }

    /**
     * Names of the events a webhook can subscribe to, in catalog order.
     *
     * @return list<string>
     */
    public function all(): array
    {
        return array_map(static fn (WebhookEventDefinition $definition): string => $definition->name, $this->definitions());
    }

    /** @return list<WebhookEventDefinition> */
    public function definitions(bool $includeUnsubscribable = false): array
    {
        $definitions = [];
        foreach ($this->entries() as $entry) {
            if ($includeUnsubscribable || $entry['definition']->subscribable) {
                $definitions[] = $entry['definition'];
            }
        }

        return $definitions;
    }

    public function find(string $name): ?WebhookEventDefinition
    {
        return $this->entries()[$name]['definition'] ?? null;
    }

    /** "core", or the id of the Module that registered the event. */
    public function sourceOf(string $name): ?string
    {
        return $this->entries()[$name]['source'] ?? null;
    }

    /**
     * Subscribable events per group, in catalog order.
     *
     * @return array<string, array{label: string, events: list<WebhookEventDefinition>}>
     */
    public function groups(): array
    {
        $groups = [];
        foreach ($this->definitions() as $definition) {
            $groups[$definition->group] ??= ['label' => $definition->translatedGroupLabel(), 'events' => []];
            $groups[$definition->group]['events'][] = $definition;
        }

        return $groups;
    }

    /**
     * Whether a webhook with these stored events receives this event. "*" means every event,
     * including events added later by Core or a Module.
     *
     * @param  array<int, string>  $subscribed
     */
    public static function subscribes(array $subscribed, string $event): bool
    {
        return in_array(self::ALL, $subscribed, true) || in_array($event, $subscribed, true);
    }

    /**
     * The documented schema of every event, for the API and the docs.
     *
     * @return list<array<string, mixed>>
     */
    public function schema(): array
    {
        $events = [];
        foreach ($this->entries() as $entry) {
            $events[] = $entry['definition']->toSchema($entry['source']) + ['subscribable' => $entry['definition']->subscribable];
        }

        return $events;
    }

    /** @return array<string, array{definition: WebhookEventDefinition, source: string}> */
    private function entries(): array
    {
        if ($this->entries !== null) {
            return $this->entries;
        }

        $entries = [];
        foreach (CoreWebhookEvents::definitions() as $definition) {
            $entries[$definition->name] ??= ['definition' => $definition, 'source' => 'core'];
        }

        foreach ($this->sources as $source) {
            // A broken Module source is reported and skipped, so it cannot stop Core events.
            try {
                $moduleId = $source->moduleId();
                $added = [];
                foreach ($source->events() as $definition) {
                    $added[$definition->name] = $definition;
                }
            } catch (\Throwable $exception) {
                report($exception);

                continue;
            }

            foreach ($added as $name => $definition) {
                $entries[$name] ??= ['definition' => $definition, 'source' => $moduleId];
            }
        }

        return $this->entries = $entries;
    }
}
