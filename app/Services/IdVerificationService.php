<?php

namespace App\Services;

use App\Models\FaceRegistration;
use App\Models\IdVerification;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class IdVerificationService
{
    public function __construct(private FaceDuplicateService $faces)
    {
    }

    public function submit(User $user, array $idEncoding, string $imageBytes, bool $lowQuality): IdVerification
    {
        return Cache::lock("id-verification:{$user->user_id}", 30)->block(10, function () use ($user, $idEncoding, $imageBytes, $lowQuality) {
            $registration = FaceRegistration::where('user_id', $user->user_id)
                ->where('is_active', true)->latest('face_registration_id')->first();
            if (!$registration) {
                $this->fail('Register your face before verifying your ID.');
            }

            $previous = IdVerification::where('user_id', $user->user_id);
            if ((clone $previous)->whereIn('status', ['pending', 'approved'])
                    ->where('face_registration_id', $registration->face_registration_id)->exists()) {
                $this->fail('Your ID is already verified or waiting for review.');
            }
            if ($previous->count() >= config('id_verification.max_attempts', 5)) {
                $this->fail('Too many attempts. Please contact an administrator.');
            }

            // Compare the face on the ID with the registered front face.
            $live = $this->faces->prepareLive(['front' => $idEncoding]);
            $stored = $this->faces->prepareStored($registration);
            $score = $this->faces->score($live, $stored, ['cross_pose' => false] + $this->faces->thresholds());
            if ($score === null) {
                $this->fail('The face data could not be compared.');
            }
            $similarity = $score['front'];

            $reason = match (true) {
                $similarity >= config('id_verification.suspicious_score') => 'suspiciously_identical',
                $similarity < config('id_verification.approve_score')     => 'weak_match',
                $lowQuality                                               => 'low_quality',
                $registration->duplicate_user_id !== null                 => 'possible_duplicate',
                !config('id_verification.auto_approve')                   => 'auto_approve_off',
                default                                                   => null,
            };

            $path = "id-photos/{$user->user_id}/" . Str::uuid() . '.enc';
            if (!Storage::disk('local')->put($path, Crypt::encryptString($imageBytes))) {
                throw new \RuntimeException('Could not save the ID photo.');
            }

            try {
                return DB::transaction(function () use ($user, $registration, $path, $similarity, $reason) {
                    $verification = IdVerification::create([
                        'user_id'              => $user->user_id,
                        'face_registration_id' => $registration->face_registration_id,
                        'id_image_path'        => $path,
                        'similarity'           => $similarity,
                        'status'               => $reason === null ? 'approved' : 'pending',
                        'review_reason'        => $reason,
                    ]);
                    $registration->update(['approval_status' => $verification->status]);
                    $user->forceFill(['id_photo' => $path, 'is_id_verified' => $reason === null])->save();
                    return $verification;
                });
            } catch (\Throwable $e) {
                Storage::disk('local')->delete($path);
                throw $e;
            }
        });
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['id_image' => $message]);
    }
}
