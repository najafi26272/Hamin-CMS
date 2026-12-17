<?php

namespace App\Providers;

use App\Models\Post;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->loadMigrationsFrom(
            glob(database_path('migrations/*'), GLOB_ONLYDIR)
        );

        // مدیر اصلی به همه بخش‌ها دسترسی دارد
        Gate::before(fn (User $user) => $user->isAdmin() ? true : null);

        // برای هر مجوز config/permissions.php یک Gate هم‌نام
        foreach (array_keys(config('permissions')) as $permission) {
            Gate::define($permission, fn (User $user) => $user->hasPermission($permission));
        }

        // دیدن لیست کاربران / آثار هنری / نوشته‌ها با مجوز مدیریت یا ویرایش
        Gate::define('view-users', fn (User $user) => $user->hasPermission('manage-users') || $user->hasPermission('edit-users'));
        Gate::define('view-content', fn (User $user) => $user->hasPermission('manage-content') || $user->hasPermission('edit-content'));
        Gate::define('view-articles', fn (User $user) => $user->hasPermission('manage-articles') || $user->hasPermission('edit-articles'));

        // آثار هنری: کارکنان همه آثار را می‌بینند، هنرمندان فقط آثار خودشان را
        Gate::define('list-posts', fn (User $user) => Gate::forUser($user)->any(['view-content', 'review-content', 'submit-content']));
        Gate::define('create-post', fn (User $user) => $user->hasPermission('manage-content') || $user->hasPermission('submit-content'));
        Gate::define('choose-author', fn (User $user) => $user->hasPermission('choose-author'));
        Gate::define('update-post', fn (User $user, Post $post) => $post->isArtwork() && (
            $user->hasPermission('edit-content')
            || $user->hasPermission('review-content')
            || ($user->hasPermission('submit-content') && $post->user_id === $user->id)
        ));
        Gate::define('delete-post', fn (User $user, Post $post) => $post->isArtwork() && (
            $user->hasPermission('manage-content')
            || ($user->hasPermission('submit-content') && $post->user_id === $user->id)
        ));

        // نوشته‌های سایت
        Gate::define('create-article', fn (User $user) => $user->hasPermission('manage-articles'));
        Gate::define('update-article', fn (User $user, Post $post) => $post->isArticle()
            && ($user->hasPermission('manage-articles') || $user->hasPermission('edit-articles')));
        Gate::define('delete-article', fn (User $user, Post $post) => $post->isArticle()
            && $user->hasPermission('manage-articles'));

        // پشتیبانی سایت: مدیران تیکت همه بخش‌ها و مسئول هر بخش فقط درخواست‌های بخش خود را می‌بیند
        Gate::define('access-support-panel', fn (User $user): bool => $user->hasPermission('manage-tickets') || $user->isTicketResponder());
        Gate::define('handle-ticket', fn (User $user, Ticket $ticket): bool => $user->hasPermission('manage-tickets')
            || ($ticket->department_id !== null && in_array((int) $ticket->department_id, $user->managedTicketDepartmentIds(), true)));
    }
}
