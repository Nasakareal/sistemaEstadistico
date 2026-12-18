<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DeviceToken;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Laravel\Sanctum\PersonalAccessToken;

class DeviceTokenController extends Controller
{
    public function store(Request $request)
    {
        $v = Validator::make($request->all(), [
            'token' => ['required', 'string', 'min:10', 'max:255'],
            'platform' => ['required', 'string', 'max:20'],
            'target_type' => ['sometimes', 'required', 'in:token,fid'],
        ]);

        if ($v->fails()) {
            return response()->json([
                'message' => 'Datos inválidos.',
                'errors' => $v->errors(),
            ], 422);
        }

        $user = $request->user();

        if (!$user instanceof User) {
            return response()->json([
                'message' => 'Cuenta no compatible con el registro de dispositivos.',
            ], 403);
        }

        $accessToken = $user->currentAccessToken();

        $sessionTokenId = $accessToken instanceof PersonalAccessToken
            ? $accessToken->getKey()
            : null;

        $token = (string) $request->input('token');
        $platform = (string) $request->input('platform');
        $targetType = (string) $request->input('target_type', 'token');
        $now = Carbon::now('America/Mexico_City');

        if ((int) ($user->unidad_id ?? 0) === 5 && (bool) $user->receive_waze_alerts) {
            $user->receive_waze_alerts = false;
            $user->save();
        }

        DB::transaction(function () use (
            $user,
            $token,
            $platform,
            $targetType,
            $sessionTokenId,
            $now
        ) {
            DeviceToken::query()
                ->where('user_id', (int) $user->id)
                ->where('platform', $platform)
                ->where('token', '!=', $token)
                ->delete();

            DB::table('device_tokens')->upsert(
                [[
                    'user_id' => (int) $user->id,
                    'token' => $token,
                    'target_type' => $targetType,
                    'platform' => $platform,
                    'personal_access_token_id' => $sessionTokenId,
                    'last_seen_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]],
                ['token'],
                [
                    'user_id',
                    'target_type',
                    'platform',
                    'personal_access_token_id',
                    'last_seen_at',
                    'updated_at',
                ]
            );
        });

        return response()->json([
            'message' => 'Token registrado.',
        ]);
    }
}
