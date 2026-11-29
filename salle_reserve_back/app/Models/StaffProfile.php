<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

abstract class StaffProfile extends Model
{
    protected $primaryKey = 'user_id';
    public $incrementing = false;
    public $timestamps = false;
    protected $fillable = ['nom', 'prenom'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
