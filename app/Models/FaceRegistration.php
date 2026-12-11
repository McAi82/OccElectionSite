<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FaceRegistration extends Model
{
    protected $primaryKey = 'face_registration_id';

    protected $fillable = [
        'user_id', 'front_encoding', 'left_encoding', 'right_encoding',
        'front_image_path', 'left_image_path', 'right_image_path',
        'device_id', 'app_version', 'model_version',
        'is_active', 'replaced_by_registration_id',
        'approval_status', 'duplicate_user_id', 'duplicate_score',
        'rejection_reason', 'reviewed_by_user_id', 'reviewed_at',
    ];

    protected $hidden = ['front_encoding', 'left_encoding', 'right_encoding'];

    protected function casts(): array
    {
        return [
            'front_encoding' => 'encrypted:array',
            'left_encoding'  => 'encrypted:array',
            'right_encoding' => 'encrypted:array',
            'is_active'      => 'boolean',
            'duplicate_score' => 'float',
            'reviewed_at'    => 'datetime',
        ];
    }

    public function idVerification()
    {
        return $this->hasOne(IdVerification::class, 'face_registration_id', 'face_registration_id')
            ->latestOfMany('verification_id');
    }

    public function duplicateUser()
    {
        return $this->belongsTo(User::class, 'duplicate_user_id', 'user_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }
}
