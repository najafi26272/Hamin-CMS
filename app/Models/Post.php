<?php

namespace App\Models;

use App\Models\Concerns\HasSlug;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

class Post extends Model
{
    use HasSlug, SoftDeletes;

    public const STATUSES = [
        'draft' => 'پیش‌نویس',
        'pending' => 'در انتظار بررسی',
        'published' => 'منتشر شده',
        'rejected' => 'رد شده',
    ];

    // نوع‌های مربوط به بخش «آثار هنری»
    public const ARTWORK_TYPES = ['visual', 'audio', 'video', 'poem'];

    // نوع‌هایی که می‌توانند چند هنرمند داشته باشند
    public const CO_ARTIST_TYPES = ['visual', 'audio', 'video', 'poem'];

    // نوع‌هایی که از دسته‌بندی‌ها (جدول categories) استفاده می‌کنند
    public const CATEGORY_TYPES = ['article'];

    /**
     * قالب‌های محتوا و فیلدهای هر کدام
     * creator: برچسب فیلد نام صاحب اثر (null یعنی این فیلد را ندارد)
     * media:   نوع فایل اصلی اجباری (image / audio / video یا null)
     */
    public const TYPES = [
        'article' => [
            'label' => 'نوشته‌ها', 'singular' => 'نوشته', 'icon' => 'file-text', 'creator' => null, 'media' => null,
            'content_label' => 'متن نوشته', 'content_required' => true, 'poster_label' => 'تصویر شاخص',
            'submit_label' => 'ثبت نوشته', 'register_label' => 'ثبت نوشته',
        ],
        'visual' => [
            'label' => 'نگاره‌ها', 'singular' => 'نگاره', 'icon' => 'image', 'creator' => 'خالق نگاره', 'media' => null,
            'content_label' => 'توضیحات', 'content_required' => false, 'poster_label' => 'نمایه محتوا (تصویر پیشنمایش اثر هنری)',
            'submit_label' => 'ارسال نگاره', 'register_label' => 'ثبت نگاره',
        ],
        'audio' => [
            'label' => 'نواها', 'singular' => 'نوا', 'icon' => 'music', 'creator' => 'خالق نوا', 'media' => 'audio', 'media_label' => 'فایل صوتی',
            'content_label' => 'توضیحات یا متن شعر', 'content_required' => false, 'poster_label' => 'فایل پوستر',
            'submit_label' => 'ارسال نوا', 'register_label' => 'ثبت نوا',
        ],
        'video' => [
            'label' => 'نماها', 'singular' => 'نما', 'icon' => 'film', 'creator' => 'خالق نما', 'media' => 'video', 'media_label' => 'فایل ویدیو',
            'content_label' => 'توضیحات', 'content_required' => false, 'poster_label' => 'فایل پوستر', 'aparat_hash' => 'کد آپارات',
            'submit_label' => 'ارسال نما', 'register_label' => 'ثبت نما',
        ],
        'poem' => [
            'label' => 'سروده‌ها', 'singular' => 'سروده', 'icon' => 'feather', 'creator' => 'خالق سروده', 'media' => null,
            'content_label' => 'متن سروده', 'content_required' => true, 'poster_label' => 'فایل پوستر',
            'submit_label' => 'ارسال سروده', 'register_label' => 'ثبت سروده',
        ],
    ];

    protected $fillable = [
        'user_id', 'main_user_id', 'type', 'title', 'slug', 'creator_name', 'content', 'image', 'media_file', 'status', 'published_at',
        'rejection_reason', 'reviewed_at', 'reviewed_by', 'media_file_main_size', 'main_file', 'main_file_name','file_link','aparat_hash'
    ];

    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'downloads_count' => 'integer',
            'likes_count' => 'integer',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    // کاربری که واقعا مطلب را ثبت کرده (ممکن است با user_id که ثبت‌کننده‌ی انتخاب‌شده است فرق داشته باشد)
    public function mainUser()
    {
        return $this->belongsTo(User::class, 'main_user_id');
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    // ---------- بررسی مطلب ----------

    // مطلب در انتظار بررسی یا رد شده را می‌توان تأیید کرد
    public function canBeApproved(): bool
    {
        return in_array($this->status, ['pending', 'rejected']);
    }

    // فقط مطلب در انتظار بررسی رد می‌شود
    public function canBeRejected(): bool
    {
        return $this->status === 'pending';
    }

    public function approve(User $reviewer): void
    {
        $this->update([
            'status' => 'published',
            // اگر زمان انتشار آینده تعیین شده باشد، حفظ می‌شود
            'published_at' => $this->published_at?->isFuture() ? $this->published_at : now(),
            'rejection_reason' => null,
            'reviewed_at' => now(),
            'reviewed_by' => $reviewer->id,
        ]);
    }

    public function reject(User $reviewer, string $reason = ''): void
    {
        $this->update([
            'status' => 'rejected',
            'rejection_reason' => mb_substr(trim($reason), 0, 1000) ?: null,
            'reviewed_at' => now(),
            'reviewed_by' => $reviewer->id,
        ]);
    }

    public static function artworkTypes(): array
    {
        return array_intersect_key(self::TYPES, array_flip(self::ARTWORK_TYPES));
    }

    public function isArtwork(): bool
    {
        return in_array($this->type, self::ARTWORK_TYPES, true);
    }

    public function isArticle(): bool
    {
        return $this->type === 'article';
    }

    // آیا این نوع محتوا از دسته‌بندی‌ها استفاده می‌کند؟
    public static function usesCategories(?string $type): bool
    {
        return in_array($type, self::CATEGORY_TYPES, true);
    }

    // تنظیمات نوع محتوای این مطلب (از TYPES)
    public function typeConfig(): array
    {
        return self::TYPES[$this->type] ?? self::TYPES['article'];
    }

    public function getMediaUrlAttribute(): ?string
    {
        return $this->media_file ? Storage::disk('public')->url($this->media_file) : null;
    }

    // فایل اصلی روی دیسک local (storage/app/private) است و فقط از روت دانلود در دسترس است
    public const MAIN_FILE_DISK = 'local';

    public function hasMainFile(): bool
    {
        return $this->main_file && Storage::disk(self::MAIN_FILE_DISK)->exists($this->main_file);
    }

    public static function artworkUrl(string $type): string
    {
        return url('/'.rawurlencode(PostType::slugFor($type)));
    }

    public function urlPrefix(): string
    {
        if ($this->isArtwork()) {
            return PostType::slugFor($this->type);
        }

        $categorySlug = $this->relationLoaded('categories')
            ? $this->categories->first()?->slug
            : $this->categories()->value('slug');

        return $categorySlug ?: 'blog';
    }

    public function getUrlAttribute(): string
    {
        return route('site.post', [
            'section' => $this->urlPrefix(),
            'post' => $this->slug,
        ]);
    }

    public function relativeUrl(): string
    {
        return '/'.$this->urlPrefix().'/'.$this->slug;
    }

    public function hasDownload(): bool
    {
        return $this->type === 'visual' && (bool) ($this->main_file || $this->file_link);
    }

    public function getAudioSourceAttribute(): ?string
    {
        if ($this->type !== 'audio') {
            return null;
        }

        return $this->media_url ?: ($this->file_link ?: null);
    }

    public function images()
    {
        return $this->hasMany(PostImage::class)->orderBy('sort_order')->orderBy('id');
    }

    public function downloads()
    {
        return $this->hasMany(PostDownload::class);
    }

    public function likes()
    {
        return $this->belongsToMany(User::class, 'post_likes')->withPivot('created_at');
    }

    public function bookmarks()
    {
        return $this->belongsToMany(User::class, 'post_bookmarks')->withPivot('created_at');
    }

    public function isLikedBy(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        return $this->likes()->where('users.id', $user->id)->exists();
    }

    public function isBookmarkedBy(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        return $this->bookmarks()->where('users.id', $user->id)->exists();
    }

    // حجم فایل اصلی به صورت خوانا، مثل: 350.5 MB
    public function getMainFileSizeLabelAttribute(): ?string
    {
        $bytes = (int) $this->media_file_main_size;

        if ($bytes <= 0) {
            return null;
        }

        return $bytes >= 1073741824
            ? round($bytes / 1073741824, 2).' GB'
            : round($bytes / 1048576, 1).' MB';
    }

    // برای مطلب‌های قدیمی که فایل zip را در بخش «فایل اصلی» ذخیره کرده بودند
    public function getMediaIsZipAttribute(): bool
    {
        return $this->media_file
            && strtolower(pathinfo($this->media_file, PATHINFO_EXTENSION)) === 'zip';
    }


    public function categories()
    {
        return $this->belongsToMany(Category::class);
    }

    public function tags()
    {
        return $this->belongsToMany(Tag::class);
    }

    public function comments()
    {
        return $this->hasMany(Comment::class);
    }

    public function approvedComments()
    {
        return $this->hasMany(Comment::class)->where('status', 'approved');
    }

    public function pageViews()
    {
        return $this->morphMany(PageView::class, 'viewable');
    }

    // مطالب قابل نمایش در سایت: منتشرشده و زمان انتشارشان رسیده
    public function scopePublished($query)
    {
        return $query->where('status', 'published')->whereNotNull('published_at')->where('published_at', '<=', now());
    }

    public function scopeOfType($query, string $type)
    {
        return $query->where('type', $type);
    }

    public function scopeArtworks($query)
    {
        return $query->whereIn('type', self::ARTWORK_TYPES);
    }

    public function scopeArticles($query)
    {
        return $query->where('type', 'article');
    }

    // خلاصه متن بدون HTML (برای کارت‌ها و توضیحات صفحه)
    public function excerpt(int $length = 140): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace(['</p>', '<br>'], ' ', (string) $this->content)))));

        return \Illuminate\Support\Str::limit($text, $length);
    }

    public function getImageUrlAttribute(): ?string
    {
        return $this->image ? Storage::disk('public')->url($this->image) : null;
    }

    // تاریخ انتشار به شمسی و به وقت تهران، مثل: 1405/08/09 14:30
    public function getPublishedAtJalaliAttribute(): ?string
    {
        return $this->published_at
            ? jdate($this->published_at->copy()->setTimezone('Asia/Tehran'))->format('Y/m/d H:i')
            : null;
    }

    public static function usesCoArtists(?string $type): bool
    {
        return in_array($type, self::CO_ARTIST_TYPES, true);
    }

    // هنرمندان «هم آفرین» (علاوه بر ثبت‌کننده‌ی اصلی user_id)
    public function coArtists()
    {
        return $this->belongsToMany(User::class, 'post_co_artists')->withTimestamps();
    }

    // مطالب یک هنرمند: هم مطالبی که خودش ثبت کرده، هم مطالبی که در آن‌ها «هم آفرین» بوده
    public function scopeForArtist($query, int $userId)
    {
        return $query->where(function ($q) use ($userId) {
            $q->where('user_id', $userId)
                ->orWhereHas('coArtists', fn ($c) => $c->where('users.id', $userId));
        });
    }
}
