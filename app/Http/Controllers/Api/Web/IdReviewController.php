<?php

namespace App\Http\Controllers\Api\Web;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\IdVerification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class IdReviewController extends Controller
{
    /** GET /api/id-verifications?status=pending */
    public function index(Request $request)
    {
        $this->authorizeReviewer($request);

        return IdVerification::with('user:user_id,first_name,last_name,id_no,email')
            ->where('status', $request->query('status', 'pending'))
            ->oldest()
            ->paginate(20);
    }

    /** GET /api/id-verifications/{id}/photo/{type}   type = id | face */
    public function photo(Request $request, int $id, string $type)
    {
        $this->authorizeReviewer($request);
        $verification = IdVerification::with('faceRegistration')->findOrFail($id);
        $path = $type === 'id'
            ? $verification->id_image_path
            : $verification->faceRegistration->front_image_path;
        abort_unless(Storage::disk('local')->exists($path), 404);

        $bytes = Crypt::decryptString(Storage::disk('local')->get($path));
        $this->audit($request, 'ID_PHOTO_VIEWED', $verification, ['type' => $type]);

        return response($bytes, 200, [
            'Content-Type'  => str_starts_with($bytes, "\x89PNG") ? 'image/png' : 'image/jpeg',
            'Cache-Control' => 'no-store',
        ]);
    }

    /** POST /api/id-verifications/{id}/decide */
    public function decide(Request $request, int $id)
    {
        $this->authorizeReviewer($request);
        $data = $request->validate([
            'decision' => 'required|in:approved,rejected',
            'remarks'  => 'nullable|required_if:decision,rejected|string|max:255',
        ]);

        return DB::transaction(function () use ($request, $id, $data) {
            $verification = IdVerification::lockForUpdate()->findOrFail($id);
            abort_if($verification->status !== 'pending', 409, 'Already reviewed.');
            abort_if($verification->user_id === $request->user()->user_id, 403, 'You cannot review your own ID.');
            abort_unless($verification->faceRegistration->is_active, 409, 'The face registration has changed.');

            $verification->update([
                'status'              => $data['decision'],
                'remarks'             => $data['remarks'] ?? null,
                'reviewed_by_user_id' => $request->user()->user_id,
                'reviewed_at'         => now(),
            ]);
            $verification->user->forceFill(['is_id_verified' => $data['decision'] === 'approved'])->save();
            $this->audit($request, 'ID_' . strtoupper($data['decision']), $verification, $data);

            return response()->json(['success' => true, 'status' => $verification->status]);
        });
    }

    private function authorizeReviewer(Request $request): void
    {
        abort_unless(in_array($request->user()->role, ['admin', 'comelec'], true), 403);
    }

    private function audit(Request $request, string $action, IdVerification $v, array $data): void
    {
        AuditLog::create([
            'user_id'      => $request->user()->user_id,
            'action_type'  => $action,
            'target_table' => 'id_verifications',
            'target_id'    => $v->verification_id,
            'new_value'    => json_encode($data),
            'ip_address'   => $request->ip(),
            'user_agent'   => $request->userAgent(),
            'timestamp'    => now(),
        ]);
    }
}
