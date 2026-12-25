<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TutorTurn extends Model
{
    protected $fillable = ['essay_id', 'question', 'answer', 'sources'];

    protected $visible = ['id', 'question', 'answer', 'sources'];

    protected function casts(): array
    {
        return ['sources' => 'array', 'question' => 'encrypted', 'answer' => 'encrypted'];
    }

    public static function recent(int $essayId, int $limit = 20)
    {
        return static::where('essay_id', $essayId)->latest('id')->limit($limit)->get()->reverse()->values();
    }
}
