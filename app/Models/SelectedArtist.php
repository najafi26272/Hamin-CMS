<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SelectedArtist extends Model
{
    protected $table = 'selected_artists';
    protected $fillable = ['user_id', 'order'];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'order' => 'integer',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
