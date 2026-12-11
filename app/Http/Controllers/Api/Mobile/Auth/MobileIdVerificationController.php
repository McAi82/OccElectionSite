<?php

namespace App\Http\Controllers\Api\Mobile\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\IdVerificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;

class MobileIdVerificationController extends Controller
{
    /** POST /api/mobile/face/id-verification */
    public function store(Request $request, IdVerificationService $service)
    {
        $user = $this->resolveUser($request);
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Please sign in again.'], 401);
        }

        $request->validate([
            'id_encoding'   => 'required|array|size:192',
            'id_encoding.*' => 'required|numeric|between:-1.01,1.01',
            'id_image'      => 'required|string|max:2800000',
            'low_quality'   => 'required|boolean',
        ]);

        $bytes = base64_decode($request->input('id_image'), true);
        if ($bytes === false || !str_starts_with($bytes, "\xFF\xD8\xFF")) {
            throw ValidationException::withMessages(['id_image' => 'Invalid image.']);
        }

        $result = $service->submit(
            $user,
            array_map('floatval', $request->input('id_encoding')),
            $bytes,
            $request->boolean('low_quality'),
        );

        // The score is not returned, so it cannot be used to tune an attack.
        return response()->json(['success' => true, 'status' => $result->status]);
    }

    private function resolveUser(Request $request): ?User
    {
        if ($user = auth('sanctum')->user()) {
            return $user;
        }
        try {
            $data = json_decode(Crypt::decryptString((string) $request->header('X-Face-Token')), true);
        } catch (\Throwable) {
            return null;
        }
        if (($data['purpose'] ?? null) !== 'face-enrol' || ($data['expires'] ?? 0) < now()->timestamp) {
            return null;
        }
        return User::where('user_id', $data['user_id'])->where('is_active', true)->first();
    }
}
