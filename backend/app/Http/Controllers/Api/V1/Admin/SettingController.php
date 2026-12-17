<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Website & app settings (settings.manage). Only existing keys can be changed, and values keep their type. */
class SettingController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(['data' => Setting::orderBy('group')->orderBy('key')->get(['group', 'key', 'value', 'is_public'])->groupBy('group')]);
    }

    /** PATCH /admin/settings — { settings: { key: value, ... } } */
    public function update(Request $request): JsonResponse
    {
        $input = $request->validate(['settings' => ['required', 'array', 'max:50']])['settings'];
        $existing = Setting::whereIn('key', array_keys($input))->get()->keyBy('key');
        $errors = [];

        foreach ($input as $key => $value) {
            $current = $existing[$key] ?? null;
            if (! $current) {
                $errors["settings.{$key}"] = 'Unknown setting.';

                continue;
            }
            $type = $current->value === null ? null : gettype($current->value);
            $ok = match ($type) {
                null => $value === null || is_scalar($value),
                'integer' => is_int($value) || (is_string($value) && ctype_digit($value)),
                'double' => is_numeric($value),
                'boolean' => is_bool($value),
                'string' => is_string($value) || $value === null,
                default => gettype($value) === $type,
            };
            if (! $ok) {
                $errors["settings.{$key}"] = "Expected a {$type}.";
            }
            if (is_string($value) && mb_strlen($value) > 500) {
                $errors["settings.{$key}"] = 'Too long.';
            }
        }
        abort_if($errors, response()->json(['message' => 'Invalid settings.', 'errors' => $errors], 422));

        DB::transaction(function () use ($input, $existing) {
            foreach ($input as $key => $value) {
                $s = $existing[$key];
                $before = $s->value;
                $s->value = is_int($before) ? (int) $value : (is_float($before) ? (float) $value : $value);
                $s->save();
                AuditLogger::log('setting.updated', $s, ['value' => $before], ['value' => $s->value]);
            }
        });
        Cache::forget('meta.config');
        Cache::forget('meta.faq'); // FAQ answers quote free contacts, GST and listing days

        return response()->json(['data' => Setting::whereIn('key', array_keys($input))->pluck('value', 'key')]);
    }
}
