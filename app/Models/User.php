<?php

namespace App\Models;

use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

class User extends Authenticatable
{
    use Notifiable, SoftDeletes;

    // گزینه‌های مدرک تحصیلی
    public const EDUCATION_DEGREES = [
        'زیر دیپلم',
        'دیپلم',
        'کاردانی',
        'کارشناسی',
        'کارشناسی ارشد',
        'دکتری',
        'مدرک حوزوی',
    ];

    // وضعیت درخواست هنرمندی (null یعنی کاربر عادی که درخواستی نداده است)
    public const ARTIST_STATUSES = [
        'pending' => 'در انتظار بررسی',
        'approved' => 'هنرمند تأییدشده',
        'rejected' => 'رد شده',
    ];

    protected $fillable = [
        'first_name', 'last_name', 'birth_date', 'avatar', 'phone', 'mobile',
        'email', 'username', 'city', 'virtual_space_number', 'instagram_id',
        'education_degree', 'password', 'artist_status', 'artist_rejection_reason', 'reviewed_at',
        'reviewed_by', 'mobile_verified_at', 'city_id', 'state_id', 'description',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
            'email_verified_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'password' => 'hashed',
            'mobile_verified_at' => 'datetime',
        ];
    }

    public function roles()
    {
        return $this->belongsToMany(Role::class);
    }

    public function artSpecialties()
    {
        return $this->belongsToMany(ArtSpecialty::class);
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    // آیا درخواست هنرمندی کاربر در انتظار بررسی است؟
    public function isArtistPending(): bool
    {
        return $this->artist_status === 'pending';
    }

    public function isArtist(): bool
    {
        return $this->roles->contains('name', 'artist');
    }

    public function hasArtistProfileRole(): bool
    {
        $this->loadMissing('roles');

        return $this->roles->contains(function (Role $role): bool {
            $name = strtolower((string) $role->name);
            $label = (string) ($role->label ?? '');

            return in_array($name, ['artist', 'art-group', 'art_group', 'group'], true)
                || str_contains($label, 'هنرمند')
                || str_contains($label, 'گروه هنری');
        });
    }

    public function posts()
    {
        return $this->hasMany(Post::class);
    }

    public function tickets()
    {
        return $this->hasMany(Ticket::class);
    }

    public function responderDepartments()
    {
        return $this->hasMany(TicketDepartment::class, 'responder_id');
    }

    /**
     * @return array<int, int>
     */
    public function managedTicketDepartmentIds(): array
    {
        $this->loadMissing('responderDepartments:id,responder_id');

        return $this->responderDepartments->pluck('id')->map(fn ($id): int => (int) $id)->all();
    }

    public function isTicketResponder(): bool
    {
        return $this->managedTicketDepartmentIds() !== [];
    }

    // رکورد «هنرمند منتخب» (برای نمایش در صفحه اصلی سایت)؛ اگر null باشد منتخب نیست
    public function selectedArtist()
    {
        return $this->hasOne(SelectedArtist::class);
    }

    // مطالبی که این هنرمند در آن‌ها «هم آفرین» است
    public function coPosts()
    {
        return $this->belongsToMany(Post::class, 'post_co_artists')->withTimestamps();
    }

    public function likedPosts()
    {
        return $this->belongsToMany(Post::class, 'post_likes')->withPivot('created_at')->orderByDesc('post_likes.created_at');
    }

    public function bookmarkedPosts()
    {
        return $this->belongsToMany(Post::class, 'post_bookmarks')->withPivot('created_at')->orderByDesc('post_bookmarks.created_at');
    }

    public function usesArtistSidebar(): bool
    {
        $this->loadMissing('roles');

        if ($this->isAdmin()) {
            return false;
        }

        if (! $this->hasArtistProfileRole()) {
            return false;
        }

        return ! Gate::forUser($this)->any([
            'view-content',
            'review-content',
            'view-articles',
            'manage-categories',
            'manage-tags',
            'manage-pages',
            'manage-comments',
            'manage-tickets',
            'manage-ticket-departments',
            'access-support-panel',
            'manage-events',
            'manage-forms',
            'view-users',
            'manage-users',
            'manage-roles',
            'manage-settings',
            'manage-social-links',
            'manage-menus',
            'manage-sliders',
            'manage-fonts',
        ]);
    }

    // مجموع آثار (فقط وقتی هر دو withCount بارگذاری شده باشند)
    public function getWorksCountAttribute(): int
    {
        return (int) ($this->posts_count ?? 0) + (int) ($this->co_posts_count ?? 0);
    }

    // نوع آثار هنری مجاز برای ثبت توسط کاربر
    public function allowedPostTypes(): array
    {
        $gate = Gate::forUser($this);
        $types = [];

        if ($gate->allows('manage-content')) {
            $types = Post::ARTWORK_TYPES;
        } else {
            $this->loadMissing('artSpecialties');
            $types = $this->artSpecialties->pluck('content_type')->filter()->all();
        }

        return array_values(array_intersect(Post::ARTWORK_TYPES, $types));
    }

    // کاربرانی که مطلب را مستقیم منتشر می‌کنند (بقیه مطالبشان باید بررسی شود)
    public function canPublishDirectly(): bool
    {
        return Gate::forUser($this)->any(['manage-content', 'edit-content']);
    }

    // آیا کاربر نقش مدیر اصلی را دارد؟
    public function isAdmin(): bool
    {
        return $this->roles->contains('name', 'admin');
    }

    // شماره موبایل به شکل استاندارد 09xxxxxxxxx: ارقام فارسی/عربی، فاصله، خط تیره و پیشوند +98 / 0098 / 98
    public static function purgeTrashedConflicts(?string $mobile = null, ?string $email = null, ?string $username = null): void
    {
        if (! filled($mobile) && ! filled($email) && ! filled($username)) {
            return;
        }

        $trashedUsers = static::onlyTrashed()
            ->where(function ($query) use ($mobile, $email, $username): void {
                if (filled($mobile)) {
                    $query->orWhere('mobile', $mobile);
                }

                if (filled($email)) {
                    $query->orWhere('email', $email);
                }

                if (filled($username)) {
                    $query->orWhere('username', $username);
                }
            })
            ->get();

        foreach ($trashedUsers as $trashedUser) {
            if ($trashedUser->avatar) {
                Storage::disk('public')->delete($trashedUser->avatar);
            }

            $trashedUser->forceDelete();
        }
    }

    public static function normalizeMobile(string $mobile): string
    {
        $mobile = strtr($mobile, [
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ]);
        $mobile = preg_replace('/[\s\-()]+/', '', $mobile);
        $mobile = preg_replace('/^(?:\+98|0098|98)(?=9\d{9}$)/', '0', $mobile);

        return preg_match('/^9\d{9}$/', $mobile) ? '0'.$mobile : $mobile;
    }

    // در حالت توسعه سایت فقط این کاربران (مدیر اصلی و نویسندگان) وارد می‌شوند و سایت را می‌بینند
    public function canBypassMaintenance(): bool
    {
        return $this->roles->contains(fn ($role) => in_array($role->name, Setting::MAINTENANCE_ROLES, true));
    }

    // آیا یکی از نقش‌های کاربر این مجوز را دارد؟
    public function hasPermission(string $name): bool
    {
        $this->loadMissing('roles.permissions');

        return $this->roles->contains(fn ($role) => $role->permissions->contains('name', $name));
    }

    public function getAvatarUrlAttribute(): string
    {
        return $this->avatar
            ? Storage::disk('public')->url($this->avatar)
            : asset('assets/admin/images/faces/pro.png');
    }

    public function state()
    {
        return $this->belongsTo(State::class, 'state_id');
    }

    public function residenceCity()
    {
        return $this->belongsTo(State::class, 'city_id');
    }
}
