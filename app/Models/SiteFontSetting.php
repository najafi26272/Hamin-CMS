<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SiteFontSetting extends Model
{
    protected $fillable = ['slot', 'site_font_id', 'font_weight'];

    public function font(): BelongsTo
    {
        return $this->belongsTo(SiteFont::class, 'site_font_id');
    }
}
