<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReviewRun extends Model
{
    protected $fillable = ['user_id', 'token', 'draft', 'state', 'essay_id'];

    protected $hidden = ['draft'];

    public function interrupted(): bool
    {
        return in_array($this->state, ['checking', 'assessing'], true)
            && $this->updated_at->lt(now()->subMinutes(10));
    }

    protected function casts(): array
    {
        return ['draft' => 'encrypted:array'];
    }
}
