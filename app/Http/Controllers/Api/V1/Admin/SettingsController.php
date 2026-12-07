<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Agovena\Admin\AdminRegistrar;
use App\Agovena\Admin\SettingsField;
use App\Agovena\Admin\SettingsGroup;
use App\Agovena\Audit\AuditLogger;
use App\Agovena\Mail\ApplyMailSettings;
use App\Agovena\Settings\SettingsFieldRules;
use App\Agovena\Settings\SettingsRepository;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Settings groups as registered in Admin. Reads never include secrets; writes use
 * the same field rules and casting as the Admin settings hub. Secret and image
 * fields stay Admin-only.
 */
final class SettingsController
{
    private const GROUPS = ['general', 'store'];

    private const SECRET_TYPES = ['secret', 'password'];

    public function __construct(
        private readonly AdminRegistrar $admin,
        private readonly SettingsRepository $settings,
        private readonly SettingsFieldRules $rules,
    ) {}

    public function store(): JsonResponse
    {
        $data = [];
        foreach (self::GROUPS as $group) {
            $data[$group] = [];
            foreach ($this->admin->settingsFieldsFor($group) as $field) {
                if (in_array($field->type, self::SECRET_TYPES, true)) {
                    continue;
                }
                $data[$group][$field->key] = $this->settings->get($group, $field->key, $field->default);
            }
        }

        return response()->json(['data' => $data]);
    }

    public function groups(Request $request): JsonResponse
    {
        $staff = $this->staff($request);
        $groups = array_values(array_filter(
            $this->admin->settingsGroups(),
            static fn (SettingsGroup $group): bool => $group->href === null
                && ($group->permission === null || $staff->can($group->permission)),
        ));

        return response()->json(['data' => array_map(static fn (SettingsGroup $group): array => [
            'id' => $group->id,
            'label' => __($group->label),
            'description' => $group->description === null ? null : __($group->description),
        ], $groups)]);
    }

    public function show(Request $request, string $group): JsonResponse
    {
        return response()->json(['data' => $this->groupPayload($this->definition($request, $group), $request)]);
    }

    public function update(Request $request, string $group, AuditLogger $audit): JsonResponse
    {
        $definition = $this->definition($request, $group);
        $fields = $this->visibleFields($definition, $request, includeSecrets: true);
        // Body only: query string parameters are never treated as settings.
        $input = $request->isJson() ? $request->json()->all() : $request->request->all();
        if ($input === []) {
            throw ValidationException::withMessages(['settings' => __('validation.required', ['attribute' => 'settings'])]);
        }

        $rules = [];
        $errors = [];
        foreach (array_keys($input) as $key) {
            $field = $fields[(string) $key] ?? null;
            if ($field === null) {
                $errors[(string) $key] = [__('api.admin.setting_unknown')];

                continue;
            }
            if (in_array($field->type, SettingsFieldRules::ADMIN_ONLY_TYPES, true)) {
                $errors[(string) $key] = [__('api.admin.setting_read_only')];

                continue;
            }
            $rules[(string) $key] = $this->rules->rules($field);
        }
        $validator = Validator::make($input, $rules);
        if ($validator->fails() || $errors !== []) {
            throw ValidationException::withMessages(array_merge($validator->errors()->toArray(), $errors));
        }
        $validated = $validator->validated();
        $before = [];
        $after = [];
        foreach ($validated as $key => $value) {
            $field = $fields[(string) $key];
            $before[$field->key] = $this->settings->get($field->group, $field->key, $field->default);
            $after[$field->key] = $this->rules->cast($field, $value);
            $this->settings->set($field->group, $field->key, $after[$field->key]);
        }

        if ($definition->id === 'mail') {
            app(ApplyMailSettings::class)();
        }

        $audit->log('settings.updated', null, ['group' => $definition->id, 'source' => 'api'], $before, $after);

        return response()->json(['data' => $this->groupPayload($definition, $request)]);
    }

    private function definition(Request $request, string $group): SettingsGroup
    {
        $definition = $this->admin->settingsGroupById($group);
        abort_if($definition === null || $definition->href !== null, 404);
        abort_unless($definition->permission === null || $this->staff($request)->can($definition->permission), 403);

        return $definition;
    }

    /** @return array<string, SettingsField> */
    private function visibleFields(SettingsGroup $definition, Request $request, bool $includeSecrets = false): array
    {
        $staff = $this->staff($request);
        $fields = [];
        foreach ($this->admin->settingsFieldsFor($definition->id) as $field) {
            if (! $includeSecrets && in_array($field->type, self::SECRET_TYPES, true)) {
                continue;
            }
            if ($field->permission !== null && ! $staff->can($field->permission)) {
                continue;
            }
            $fields[$field->key] = $field;
        }

        return $fields;
    }

    /** @return array<string, mixed> */
    private function groupPayload(SettingsGroup $definition, Request $request): array
    {
        $fields = [];
        foreach ($this->visibleFields($definition, $request) as $field) {
            $fields[] = [
                'key' => $field->key,
                'label' => __($field->label),
                'type' => $field->type,
                'value' => $this->settings->get($field->group, $field->key, $field->default),
                'default' => $field->default,
                'options' => $field->type === 'select' ? $this->rules->optionValues($field) : null,
                'writable' => ! in_array($field->type, SettingsFieldRules::ADMIN_ONLY_TYPES, true),
            ];
        }

        return [
            'id' => $definition->id,
            'label' => __($definition->label),
            'fields' => $fields,
        ];
    }

    private function staff(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
