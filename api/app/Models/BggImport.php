<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BggImport extends Model
{
    use HasFactory, HasUlids;

    protected $fillable = [
        'user_id',
        'bgg_username',
        'status',
        'imported_count',
        'error_message',
        'failed_attempts',
        'remove_missing',
        'removed_count',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['remove_missing' => 'boolean'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
