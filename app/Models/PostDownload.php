<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PostDownload extends Model
{
    public $timestamps = false;

    public const SOURCES = [
        'file' => 'فایل اصلی',
        'link' => 'لینک دریافت',
    ];

    protected $fillable = ['post_id', 'user_id', 'source', 'ip_address', 'user_agent', 'downloaded_at'];

    protected function casts(): array
    {
        return [
            'downloaded_at' => 'datetime',
        ];
    }

    public function post()
    {
        return $this->belongsTo(Post::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
