<?php
// app/Http/Controllers/Api/Mobile/Auth/MobileFaceController.php

namespace App\Http\Controllers\Api\Mobile\Auth;

use App\Http\Controllers\Controller;
use App\Models\FaceRegistration;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class MobileFaceController extends Controller
{
    /**
     * GET /api/mobile/face/data
     */
    public function getFaceData(Request $request)
    {
        try {
            $user = $request->user();

            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'User not authenticated',
                ], 401);
            }

            if (!$user->is_face_registered && !$user->hasPoseEmbeddings()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Face not registered',
                ], 404);
            }

            return response()->json([
                'success' => true,
                'data'    => [
                    'user_id'             => $user->user_id,
                    'face_encoding_front' => $user->face_encoding_front,
                    'face_encoding_left'  => $user->face_encoding_left,
                    'face_encoding_right' => $user->face_encoding_right,
                    'face_encoding'       => $user->face_encoding,
                    'registered_at'       => ($user->face_registered_at ?? $user->updated_at)?->toISOString(),
                    'face_version'        => $user->face_version ?? 'mobilefacenet-v1',
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('❌ getFaceData error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to get face data',
            ], 500);
        }
    }

    /**
     * GET /api/mobile/face/status
     */
    public function getFaceStatus(Request $request)
    {
        $user = $request->user();
        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'User not authenticated',
            ], 401);
        }

        $registration = FaceRegistration::where('user_id', $user->user_id)
            ->latest('face_registration_id')->first();

        return response()->json([
            'success' => true,
            'data'    => [
                'approval_status'     => $registration?->approval_status,
                'rejection_reason'    => $registration?->rejection_reason,
                'is_face_registered'  => (bool) $user->is_face_registered,
                'has_pose_embeddings' => $user->hasPoseEmbeddings(),
                'face_registered_at'  => $user->face_registered_at?->toISOString(),
                'face_version'        => $user->face_version,
            ],
        ]);
    }
}
