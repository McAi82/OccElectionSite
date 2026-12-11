<?php

namespace App\Http\Controllers\Api\Web\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\FaceRegistration;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class FaceApprovalController extends Controller
{
    private const STATUSES = ['pending', 'awaiting_id', 'approved', 'rejected'];

    /** GET /api/web/face-approvals?status=pending&search=&page= */
    public function index(Request $request)
    {
        $request->validate([
            'status' => 'nullable|in:' . implode(',', self::STATUSES),
            'search' => 'nullable|string|max:100',
        ]);
        $status = $request->query('status', 'pending');
        $search = $request->query('search');

        $page = FaceRegistration::with([
                'user:user_id,first_name,last_name,id_no,email',
                'duplicateUser:user_id,first_name,last_name,id_no',
                'idVerification',
            ])
            ->where('approval_status', $status)
            ->when($status !== 'rejected', fn ($q) => $q->where('is_active', true))
            ->when($search, fn ($q) => $q->whereHas('user', fn ($u) => $u->where(fn ($w) => $w
                ->where('first_name', 'like', "%{$search}%")
                ->orWhere('last_name', 'like', "%{$search}%")
                ->orWhere('id_no', 'like', "%{$search}%"))))
            ->oldest('face_registration_id')
            ->paginate(15);

        $page->through(fn (FaceRegistration $r) => [
            'id'               => $r->face_registration_id,
            'status'           => $r->approval_status,
            'registered_at'    => $r->created_at?->toISOString(),
            'user'             => $r->user,
            'id_check'         => $r->idVerification ? [
                'similarity' => $r->idVerification->similarity,
                'reason'     => $r->idVerification->review_reason,
            ] : null,
            'duplicate'        => $r->duplicate_user_id ? [
                'score' => $r->duplicate_score,
                'user'  => $r->duplicateUser,
            ] : null,
            'rejection_reason' => $r->rejection_reason,
        ]);

        return response()->json([
            'success' => true,
            'data'    => $page,
            'counts'  => FaceRegistration::where(fn ($q) => $q->where('is_active', true)
                    ->orWhere('approval_status', 'rejected'))
                ->selectRaw('approval_status, count(*) as total')
                ->groupBy('approval_status')
                ->pluck('total', 'approval_status'),
        ]);
    }

    /** GET /api/web/face-approvals/{id}/photo/{type}   type = id | front | left | right */
    public function photo(Request $request, int $id, string $type)
    {
        $registration = FaceRegistration::with('idVerification')->findOrFail($id);
        $path = $type === 'id'
            ? $registration->idVerification?->id_image_path
            : $registration->{"{$type}_image_path"};
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        $bytes = Crypt::decryptString(Storage::disk('local')->get($path));
        $this->audit($request, 'FACE_PHOTO_VIEWED', $id, ['type' => $type]);

        return response($bytes, 200, [
            'Content-Type'  => str_starts_with($bytes, "\x89PNG") ? 'image/png' : 'image/jpeg',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    /** POST /api/web/face-approvals/{id}/approve */
    public function approve(Request $request, int $id)
    {
        return $this->decide($request, $id, 'approved', null);
    }

    /** POST /api/web/face-approvals/{id}/reject  (also revokes an approval) */
    public function reject(Request $request, int $id)
    {
        $data = $request->validate(['reason' => 'required|string|min:3|max:255']);
        return $this->decide($request, $id, 'rejected', $data['reason']);
    }

    private function decide(Request $request, int $id, string $decision, ?string $reason)
    {
        return DB::transaction(function () use ($request, $id, $decision, $reason) {
            $registration = FaceRegistration::lockForUpdate()->findOrFail($id);
            $user = $registration->user;
            $verification = $registration->idVerification;
            $approved = $decision === 'approved';

            abort_if($registration->user_id === $request->user()->user_id, 403, 'You cannot review your own registration.');
            abort_unless($registration->is_active, 409, 'This registration is no longer active. Refresh the list.');
            abort_if($registration->approval_status === $decision, 409, 'Already ' . $decision . '.');
            abort_if($approved && !$verification, 409, 'The student has not submitted an ID photo yet.');

            $registration->update([
                'approval_status'     => $decision,
                'rejection_reason'    => $reason,
                'reviewed_by_user_id' => $request->user()->user_id,
                'reviewed_at'         => now(),
                'is_active'           => $approved,
            ]);

            $verification?->update([
                'status'              => $decision,
                'remarks'             => $reason,
                'reviewed_by_user_id' => $request->user()->user_id,
                'reviewed_at'         => now(),
            ]);

            $changes = ['is_id_verified' => $approved];
            if (!$approved) {
                // Clear the face data so the student can register again.
                $changes += [
                    'face_encoding_front' => null, 'face_encoding_left' => null,
                    'face_encoding_right' => null, 'face_encoding' => null,
                    'face_registration_photo' => null, 'id_photo' => null,
                    'is_face_registered' => false, 'face_registered_at' => null,
                ];
            }
            $user->forceFill($changes)->save();

            DB::table('notifications')->insert([
                'user_id'    => $user->user_id,
                'title'      => $approved ? 'Face registration approved' : 'Face registration rejected',
                'message'    => $approved
                    ? 'Your face registration was approved. You can now vote.'
                    : "Your face registration was rejected: {$reason}. Please register again.",
                'type'       => 'system',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->audit($request, 'FACE_' . strtoupper($decision), $id, ['reason' => $reason]);

            return response()->json(['success' => true, 'status' => $decision]);
        });
    }

    private function audit(Request $request, string $action, int $id, array $data): void
    {
        AuditLog::create([
            'user_id'      => $request->user()->user_id,
            'action_type'  => $action,
            'target_table' => 'face_registrations',
            'target_id'    => $id,
            'new_value'    => json_encode($data),
            'ip_address'   => $request->ip(),
            'user_agent'   => $request->userAgent(),
            'timestamp'    => now(),
        ]);
    }
}
