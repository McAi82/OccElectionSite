<?php

return [
    // Keep false until you have tested real scores. While false, every ID goes to admin review.
    'auto_approve'    => (bool) env('FACE_ID_AUTO_APPROVE', false),
    // PLACEHOLDER: similarity needed for automatic approval.
    'approve_score'   => (float) env('FACE_ID_APPROVE_SCORE', 0.65),
    // A near-perfect score suggests the registration image was reused.
    'suspicious_score' => (float) env('FACE_ID_SUSPICIOUS_SCORE', 0.95),
    'max_attempts'    => (int) env('FACE_ID_MAX_ATTEMPTS', 5),
];
