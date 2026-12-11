<?php

namespace App\Http\Controllers\Api\Mobile\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\FaceRegistration;
use App\Models\User;
use App\Services\FaceDuplicateService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MobileFaceRegistrationController extends Controller
{
    private const POSES = ['front', 'left', 'right'];

    public function __construct(private FaceDuplicateService $duplicates)
    {
    }

    /** POST /api/mobile/face/token : 15 minute token, valid only for face enrolment. */
    public function token(Request $request)
    {
        $data = $request->validate([
            'email'    => 'required|email',
            'password' => 'required|string',
        ]);

        $user = User::where('email', $data['email'])->first();

        if (!$user || !$user->is_active || !Hash::check($data['password'], $user->password_hash)) {
            return response()->json(['success' => false, 'message' => 'Invalid credentials.'], 401);
        }

        return response()->json([
            'success'    => true,
            'face_token' => Crypt::encryptString(json_encode([
                'purpose' => 'face-enrol',
                'user_id' => $user->user_id,
                'expires' => now()->addMinutes(15)->timestamp,
            ])),
        ]);
    }

    /** POST /api/mobile/face/check-duplicate */
    public function checkDuplicate(Request $request)
    {
        $user = $this->resolveUser($request);
        if (!$user) {
            return $this->unauthorized();
        }

        $request->validate($this->encodingRules());
        $match = $this->duplicates->findDuplicate($this->encodings($request), $user->user_id);

        if ($match && $match['level'] === 'block') {
            return $this->duplicateResponse($match);
        }

        $body = ['success' => true, 'review' => $match !== null];
        if (config('face.duplicate.debug')) {
            $last = $this->duplicates->lastComparison;
            $body['debug'] = $last ? [
                'scores'       => $last['sims'],
                'mean'         => $last['mean'],
                'poses_passed' => $last['poses_passed'],
            ] : null;
        }

        return response()->json($body);
    }

    /** POST /api/mobile/face/register */
    public function store(Request $request)
    {
        $user = $this->resolveUser($request);
        if (!$user) {
            return $this->unauthorized();
        }

        $request->validate($this->encodingRules() + [
            'front_image'   => 'required|string|max:700000',
            'left_image'    => 'required|string|max:700000',
            'right_image'   => 'required|string|max:700000',
            'device_id'     => 'nullable|string|max:100',
            'app_version'   => 'nullable|string|max:20',
            'model_version' => 'required|integer|min:1',
        ]);

        $images = [];
        foreach (self::POSES as $pose) {
            $images[$pose] = $this->decodeImage($request->input("{$pose}_image"), "{$pose}_image");
        }

        // One enrolment at a time, so two accounts cannot register the same face at once.
        return Cache::lock('face-enrolment', 60)->block(15, function () use ($request, $user, $images) {
            $user->refresh();
            if ($user->is_face_registered) {
                return response()->json([
                    'success' => false,
                    'code'    => 'FACE_ALREADY_REGISTERED',
                    'message' => 'This account already has a registered face.',
                ], 409);
            }

            $encodings = $this->encodings($request);
            $match = $this->duplicates->findDuplicate($encodings, $user->user_id);
            if ($match && $match['level'] === 'block') {
                $this->audit($request, $user, 'FACE_DUPLICATE_BLOCKED', ['matched_user_id' => $match['user_id']]);
                return $this->duplicateResponse($match);
            }

            $paths = [];
            try {
                // Photos are encrypted and kept on the private disk.
                foreach ($images as $pose => $bytes) {
                    $path = "face-registrations/{$user->user_id}/" . Str::uuid() . '.enc';
                    if (!Storage::disk('local')->put($path, Crypt::encryptString($bytes))) {
                        throw new \RuntimeException('Could not save the registration photo.');
                    }
                    $paths[$pose] = $path;
                }

                DB::transaction(function () use ($request, $user, $encodings, $paths, $match) {
                    $registration = FaceRegistration::create([
                        'user_id'          => $user->user_id,
                        'front_encoding'   => $encodings['front'],
                        'left_encoding'    => $encodings['left'],
                        'right_encoding'   => $encodings['right'],
                        'front_image_path' => $paths['front'],
                        'left_image_path'  => $paths['left'],
                        'right_image_path' => $paths['right'],
                        'device_id'        => $request->input('device_id'),
                        'app_version'      => $request->input('app_version'),
                        'model_version'    => $request->integer('model_version'),
                        'is_active'        => true,
                        'approval_status'  => $match ? 'pending' : 'awaiting_id',
                        'duplicate_user_id' => $match['user_id'] ?? null,
                        'duplicate_score'  => $match['similarity'] ?? null,
                    ]);

                    FaceRegistration::where('user_id', $user->user_id)
                        ->whereKeyNot($registration->getKey())
                        ->whereNull('replaced_by_registration_id')
                        ->update([
                            'is_active'                   => false,
                            'replaced_by_registration_id' => $registration->getKey(),
                        ]);

                    $user->forceFill([
                        'face_encoding_front'     => $encodings['front'],
                        'face_encoding_left'      => $encodings['left'],
                        'face_encoding_right'     => $encodings['right'],
                        'face_registration_photo' => $paths['front'],
                        'is_face_registered'      => true,
                        'is_id_verified'          => false,
                        'face_registered_at'      => now(),
                        'face_version'            => 'mobilefacenet-v' . $request->integer('model_version'),
                    ])->save();

                    $this->audit($request, $user, $match ? 'FACE_REGISTERED_NEEDS_REVIEW' : 'FACE_REGISTERED', [
                        'registration_id' => $registration->getKey(),
                        'matched_user_id' => $match['user_id'] ?? null,
                    ]);
                });
            } catch (\Throwable $e) {
                Storage::disk('local')->delete(array_values($paths));
                report($e);
                return response()->json(['success' => false, 'message' => 'Failed to register face.'], 500);
            }

            return response()->json(['success' => true, 'review' => $match !== null]);
        });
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

    private function encodingRules(): array
    {
        $rules = [];
        foreach (self::POSES as $pose) {
            $rules["{$pose}_encoding"] = 'required|array|size:' . FaceDuplicateService::EMBEDDING_SIZE;
            $rules["{$pose}_encoding.*"] = 'required|numeric|between:-1.01,1.01';
        }
        return $rules;
    }

    private function encodings(Request $request): array
    {
        $out = [];
        foreach (self::POSES as $pose) {
            $values = array_map('floatval', $request->input("{$pose}_encoding"));
            $sum = array_sum(array_map(fn ($v) => $v * $v, $values));
            // The app sends unit vectors; reject zero or made-up ones.
            if (abs($sum - 1) > 0.05) {
                throw ValidationException::withMessages(["{$pose}_encoding" => 'Invalid face data.']);
            }
            $out[$pose] = $values;
        }
        return $out;
    }

    private function decodeImage(string $base64, string $field): string
    {
        $bytes = base64_decode($base64, true);
        $isImage = $bytes !== false
            && (str_starts_with($bytes, "\xFF\xD8\xFF") || str_starts_with($bytes, "\x89PNG"));

        if (!$isImage) {
            throw ValidationException::withMessages([$field => 'Invalid image.']);
        }
        return $bytes;
    }

    private function duplicateResponse(array $match)
    {
        return response()->json([
            'success' => false,
            'code'    => 'FACE_DUPLICATE',
            'message' => 'This face is already registered to another account.',
            'matched' => $this->duplicates->publicMatch($match) ?: null,
        ], 409);
    }

    private function unauthorized()
    {
        return response()->json(['success' => false, 'message' => 'Please sign in again.'], 401);
    }

    private function audit(Request $request, User $user, string $action, array $data): void
    {
        AuditLog::create([
            'user_id'      => $user->user_id,
            'action_type'  => $action,
            'target_table' => 'users',
            'target_id'    => $user->user_id,
            'new_value'    => json_encode($data),
            'ip_address'   => $request->ip(),
            'user_agent'   => $request->userAgent(),
            'timestamp'    => now(),
        ]);
    }
}
