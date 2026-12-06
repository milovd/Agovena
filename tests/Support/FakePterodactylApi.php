<?php

declare(strict_types=1);

namespace Tests\Support;

use Agovena\Extensions\Pterodactyl\PterodactylApi;
use Agovena\Extensions\Pterodactyl\PterodactylProviderException;

final class FakePterodactylApi implements PterodactylApi
{
    /** @var list<string> */
    public array $connectionPanelUrls = [];

    /** @var array<string, list<array{id: int, short: string, long: string}>> */
    public array $locationsByPanel = [];

    public function withConnection(array $settings): PterodactylApi
    {
        $panelUrl = trim((string) ($settings['panel_url'] ?? ''));
        $this->connectionPanelUrls[] = $panelUrl;
        if (isset($this->locationsByPanel[$panelUrl])) {
            $this->locations = $this->locationsByPanel[$panelUrl];
        }

        return $this;
    }

    /** @var array<string, array<string, mixed>> */
    public array $serversByExternalId = [];

    /** @var array<int, array<string, mixed>> */
    public array $serversById = [];

    /** @var list<string> */
    public array $powerCalls = [];

    public int $createCalls = 0;

    /** @var array<string, mixed> */
    public array $lastCreatePayload = [];

    public int $buildCalls = 0;

    /** @var array<string, mixed> */
    public array $lastBuildPayload = [];

    public int $startupCalls = 0;

    /** @var array<string, mixed> */
    public array $lastStartupPayload = [];

    public int $nextServerId = 10;

    public string $nextStatus = 'active';

    public bool $failCreate = false;

    public bool $failGet = false;

    public bool $failEgg = false;

    public bool $failQuota = false;

    public bool $failSuspend = false;

    public bool $failUnsuspend = false;

    public bool $failDelete = false;

    public bool $failBuild = false;

    public bool $failPower = false;

    public bool $unauthorized = false;

    public bool $unreachable = false;

    public bool $timeout = false;

    public bool $malformed = false;

    /** Emulates Pterodactyl 2.0: servers carry no nest and getEgg() enforces tag membership. */
    public bool $panelV2 = false;

    public int $deployableNodeCount = 100;

    /** @var list<array<string, mixed>>|null */
    public ?array $deployableNodeOverride = null;

    public int $capacityCalls = 0;

    /** @var list<array{id: int, short: string, long: string}> */
    public array $locations = [
        ['id' => 1, 'short' => 'default', 'long' => 'Default location'],
    ];

    /** @var list<array{id: int, name: string}> */
    public array $nests = [
        ['id' => 1, 'name' => 'Default nest'],
    ];

    /** @var array<int, list<array{id: int, name: string}>> */
    public array $eggsByNest = [
        1 => [
            ['id' => 15, 'name' => 'Default egg'],
            ['id' => 16, 'name' => 'Alternate egg'],
        ],
    ];

    /** @var list<array{attributes: array<string, mixed>}> */
    public array $eggVariables = [
        ['attributes' => ['name' => 'Server Jar File', 'env_variable' => 'SERVER_JARFILE', 'default_value' => 'server.jar', 'user_viewable' => true, 'user_editable' => true, 'rules' => 'required|string|max:100']],
        ['attributes' => ['name' => 'Minecraft Version', 'env_variable' => 'MC_VERSION', 'default_value' => '1.20', 'user_viewable' => true, 'user_editable' => true, 'rules' => 'nullable|string|in:1.20,1.21']],
        ['attributes' => ['name' => 'Custom Setting', 'env_variable' => 'FOO', 'default_value' => '', 'user_viewable' => true, 'user_editable' => true, 'rules' => 'nullable|string']],
        ['attributes' => ['name' => 'Fixture License', 'env_variable' => 'LEAK', 'default_value' => '', 'user_viewable' => true, 'user_editable' => true, 'rules' => 'nullable|string']],
        ['attributes' => ['name' => 'Service License', 'env_variable' => 'FIVEM_LICENSE', 'default_value' => '', 'user_viewable' => true, 'user_editable' => true, 'rules' => 'nullable|string']],
        ['attributes' => ['name' => 'Locked Setting', 'env_variable' => 'LOCKED_SETTING', 'default_value' => 'locked', 'user_viewable' => true, 'user_editable' => false, 'rules' => 'required|string']],
        ['attributes' => ['name' => 'Hidden Setting', 'env_variable' => 'HIDDEN_SETTING', 'default_value' => 'hidden', 'user_viewable' => false, 'user_editable' => true, 'rules' => 'required|string']],
    ];

    public function getCapacityVector(int $locationId): array
    {
        unset($locationId);
        $this->guardTransport();
        $this->capacityCalls++;
        if ($this->malformed) {
            throw PterodactylProviderException::failed('pterodactyl::messages.errors.malformed');
        }

        return [
            'memory' => $this->deployableNodeCount * 1024,
            'disk' => $this->deployableNodeCount * 2048,
        ];
    }

    public function getDeployableNodes(int $locationId, int $memory, int $disk): array
    {
        unset($locationId);
        $this->guardTransport();
        $this->capacityCalls++;
        if ($this->malformed) {
            throw PterodactylProviderException::failed('pterodactyl::messages.errors.malformed');
        }
        if ($this->deployableNodeOverride !== null) {
            return $this->deployableNodeOverride;
        }
        $availableNodes = max(0, $this->deployableNodeCount);
        if ($memory > $availableNodes * 1024 || $disk > $availableNodes * 2048 || $availableNodes === 0) {
            return [];
        }

        return array_map(
            static fn (int $index): array => ['id' => $index + 1, 'capacity' => 1],
            range(0, $availableNodes - 1),
        );
    }

    public function connectionTest(): array
    {
        $this->guardTransport();

        return ['object' => 'list', 'data' => []];
    }

    public function findServerByExternalId(string $externalId): ?array
    {
        $this->guardTransport();

        return $this->serversByExternalId[$externalId] ?? null;
    }

    public function getServer(int $serverId): array
    {
        $this->guardTransport();
        if ($this->failGet) {
            throw PterodactylProviderException::failed('pterodactyl::messages.errors.provider_failed', 503);
        }
        if ($this->malformed) {
            throw PterodactylProviderException::failed('pterodactyl::messages.errors.malformed');
        }
        if (! isset($this->serversById[$serverId])) {
            throw PterodactylProviderException::failed('pterodactyl::messages.errors.not_found', 404);
        }

        return $this->serversById[$serverId];
    }

    /** @return list<array{id: int, short: string, long: string}> */
    public function getLocations(): array
    {
        $this->guardTransport();

        return $this->locations;
    }

    /** @return list<array{id: int, name: string}> */
    public function getNests(): array
    {
        $this->guardTransport();

        return $this->nests;
    }

    /** @return list<array{id: int, name: string}> */
    public function getEggs(int $nestId): array
    {
        $this->guardTransport();

        return $this->eggsByNest[$nestId] ?? [];
    }

    public function getEgg(int $nestId, int $eggId): array
    {
        $this->guardTransport();
        if ($this->failEgg) {
            throw PterodactylProviderException::failed('pterodactyl::messages.errors.invalid_egg', 422);
        }
        if ($this->panelV2 && ! in_array($eggId, array_column($this->eggsByNest[$nestId] ?? [], 'id'), true)) {
            throw PterodactylProviderException::failed('pterodactyl::messages.errors.invalid_egg');
        }

        return [
            'id' => $eggId,
            'docker_image' => 'ghcr.io/pterodactyl/games:java',
            'startup' => 'java -jar server.jar',
            'relationships' => [
                'variables' => [
                    'data' => $this->eggVariables,
                ],
            ],
        ];
    }

    public function createServer(array $payload): array
    {
        $this->guardTransport();
        $this->createCalls++;
        $this->lastCreatePayload = $payload;
        if ($this->failCreate) {
            throw PterodactylProviderException::failed('pterodactyl::messages.errors.create_failed');
        }
        if ($this->failQuota) {
            throw PterodactylProviderException::failed('pterodactyl::messages.errors.quota', 400);
        }

        $id = $this->nextServerId++;
        $server = [
            'id' => $id,
            'external_id' => (string) ($payload['external_id'] ?? ''),
            'identifier' => 'abc'.$id,
            'uuid' => 'uuid-'.$id,
            'name' => (string) ($payload['name'] ?? 'server'),
            'status' => $this->nextStatus,
            'suspended' => false,
            'allocation' => 1,
            'node_id' => 1,
            'location_id' => $payload['deploy']['locations'][0] ?? 1,
            'user' => $payload['user'] ?? 0,
            'nest' => $payload['nest'] ?? 0,
            'egg' => $payload['egg'] ?? 0,
            'limits' => $payload['limits'] ?? [],
            'feature_limits' => $payload['feature_limits'] ?? [],
            'dedicated_ip' => (bool) ($payload['deploy']['dedicated_ip'] ?? false),
            'environment' => $payload['environment'] ?? [],
            'startup' => $payload['startup'] ?? '',
            'docker_image' => $payload['docker_image'] ?? '',
        ];
        if ($this->panelV2) {
            unset($server['nest']);
        }
        $this->serversById[$id] = $server;
        if ($server['external_id'] !== '') {
            $this->serversByExternalId[$server['external_id']] = $server;
        }

        return $server;
    }

    public function suspend(int $serverId): void
    {
        $this->guardTransport();
        if ($this->failSuspend) {
            throw PterodactylProviderException::failed('pterodactyl::messages.errors.provider_failed');
        }
        $this->serversById[$serverId]['suspended'] = true;
        $this->serversById[$serverId]['status'] = 'suspended';
    }

    public function unsuspend(int $serverId): void
    {
        $this->guardTransport();
        if ($this->failUnsuspend) {
            throw PterodactylProviderException::failed('pterodactyl::messages.errors.provider_failed');
        }
        $this->serversById[$serverId]['suspended'] = false;
        $this->serversById[$serverId]['status'] = 'active';
    }

    public function delete(int $serverId): void
    {
        $this->guardTransport();
        if ($this->failDelete) {
            throw PterodactylProviderException::failed('pterodactyl::messages.errors.provider_failed');
        }
        $external = $this->serversById[$serverId]['external_id'] ?? null;
        unset($this->serversById[$serverId]);
        if (is_string($external)) {
            unset($this->serversByExternalId[$external]);
        }
    }

    public function updateBuild(int $serverId, array $payload): array
    {
        $this->guardTransport();
        $this->buildCalls++;
        $this->lastBuildPayload = $payload;
        if ($this->failBuild) {
            throw PterodactylProviderException::failed('pterodactyl::messages.errors.quota', 400);
        }
        $this->serversById[$serverId]['limits'] = [
            'memory' => $payload['memory'] ?? 0,
            'swap' => $payload['swap'] ?? 0,
            'disk' => $payload['disk'] ?? 0,
            'io' => $payload['io'] ?? 0,
            'cpu' => $payload['cpu'] ?? 0,
        ];
        $this->serversById[$serverId]['feature_limits'] = $payload['feature_limits'] ?? [];
        $this->serversById[$serverId]['dedicated_ip'] = (bool) ($payload['dedicated_ip'] ?? false);

        return $this->serversById[$serverId];
    }

    public function updateStartup(int $serverId, array $payload): array
    {
        $this->guardTransport();
        $this->startupCalls++;
        $this->lastStartupPayload = $payload;
        $this->serversById[$serverId]['docker_image'] = (string) ($payload['image'] ?? '');
        $this->serversById[$serverId]['startup'] = (string) ($payload['startup'] ?? '');
        $this->serversById[$serverId]['environment'] = is_array($payload['environment'] ?? null)
            ? $payload['environment']
            : [];

        return $this->serversById[$serverId];
    }

    public function clientServer(string $identifier): array
    {
        $this->guardTransport();

        return [
            'identifier' => $identifier,
            'status' => 'active',
            'current_state' => 'running',
        ];
    }

    public function power(string $identifier, string $signal): void
    {
        $this->guardTransport();
        if ($this->failPower) {
            throw PterodactylProviderException::failed('pterodactyl::messages.errors.power_failed');
        }
        $this->powerCalls[] = $identifier.':'.$signal;
    }

    private function guardTransport(): void
    {
        if ($this->unauthorized) {
            throw PterodactylProviderException::failed('pterodactyl::messages.errors.unauthorized', 401);
        }
        if ($this->timeout) {
            throw PterodactylProviderException::failed('pterodactyl::messages.errors.timeout');
        }
        if ($this->unreachable) {
            throw PterodactylProviderException::failed('pterodactyl::messages.errors.unreachable');
        }
    }
}
