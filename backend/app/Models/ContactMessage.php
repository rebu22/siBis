<?php

// ============================================================
// File   : backend/app/Models/ContactMessage.php
// Peran  : Model pesan pengguna ke admin.
// Alur   : Kanal bantuan.
// ============================================================

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** RF-09 / UC-22. Pesan pengguna ke admin; balasan dikirim lewat email (RF-20). */
#[Fillable(['user_id', 'name', 'email', 'subject', 'body', 'read_at'])]
class ContactMessage extends Model
{
    protected function casts(): array
    {
        return ['read_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
