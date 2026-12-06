<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Agovena\Admin\AdminRegistrar;
use App\Agovena\Settings\SettingsRepository;
use Illuminate\Http\JsonResponse;

/**
 * Read-only store information for integrations: the non-secret fields of the
 * "general" and "store" settings groups as registered in Admin.
 */
final class SettingsController
{
    private const GROUPS = ['general', 'store'];

    private const SECRET_TYPES = ['secret', 'password'];

    public function store(AdminRegistrar $admin, SettingsRepository $settings): JsonResponse
    {
        $data = [];
        foreach (self::GROUPS as $group) {
            $data[$group] = [];
            foreach ($admin->settingsFieldsFor($group) as $field) {
                if (in_array($field->type, self::SECRET_TYPES, true)) {
                    continue;
                }
                $data[$group][$field->key] = $settings->get($group, $field->key, $field->default);
            }
        }

        return response()->json(['data' => $data]);
    }
}
