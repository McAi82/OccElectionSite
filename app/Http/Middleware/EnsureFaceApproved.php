<?php

namespace App\Http\Middleware;

use App\Models\FaceRegistration;
use Closure;
use Illuminate\Http\Request;

class EnsureFaceApproved
{
    public function handle(Request $request, Closure $next)
    {
        $approved = FaceRegistration::where('user_id', $request->user()?->user_id)
            ->where('is_active', true)
            ->where('approval_status', 'approved')
            ->exists();

        if (!$approved) {
            return response()->json([
                'success' => false,
                'code'    => 'FACE_NOT_APPROVED',
                'message' => 'Your face registration must be approved before you can vote.',
            ], 403);
        }

        return $next($request);
    }
}
