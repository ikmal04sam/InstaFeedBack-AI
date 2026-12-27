<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UatResponse extends Model
{
    protected $fillable = ['user_id', 'answers', 'consented_at'];

    protected $hidden = ['user_id', 'answers'];

    protected function casts(): array
    {
        return ['answers' => 'encrypted:array'];
    }
}
