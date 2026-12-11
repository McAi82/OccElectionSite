<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IdVerification extends Model
{
    protected $primaryKey = 'verification_id';

    protected $fillable = [
        'user_id', 'face_registration_id', 'id_image_path', 'similarity', 'status',
        'review_reason', 'reviewed_by_user_id', 'reviewed_at', 'remarks',
    ];

    protected $hidden = ['id_image_path'];

    protected function casts(): array
    {
        return ['similarity' => 'float', 'reviewed_at' => 'datetime'];
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }

    public function faceRegistration()
    {
        return $this->belongsTo(FaceRegistration::class, 'face_registration_id', 'face_registration_id');
    }
}
