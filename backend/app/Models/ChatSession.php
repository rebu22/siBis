<?php

// ============================================================
// File   : backend/app/Models/ChatSession.php
// Peran  : Model sesi percakapan milik akun atau tamu.
// Alur   : Riwayat konsultasi AI.
// ============================================================

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** UC-07..UC-09: satu baris = satu percakapan konsultasi milik satu user. */
#[Fillable(['user_id', 'guest_token', 'title'])]
class ChatSession extends Model
{
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ChatMessage::class)->orderBy('id');
    }
}
