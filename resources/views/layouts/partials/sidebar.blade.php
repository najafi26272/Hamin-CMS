<nav class="sidebar">
    @php

        $user = auth()->user();

        $pendingUsers = $user->can('view-users') ? \App\Models\User::where('artist_status', 'pending')->count() : 0;
        $pendingPosts = $user->can('review-content') ? \App\Models\Post::artworks()->where('status', 'pending')->count() : 0;
        $pendingComments = $user->can('manage-comments') ? \App\Models\Comment::where('status', 'pending')->count() : 0;
        $openTickets = $user->can('manage-tickets')
            ? \App\Models\Ticket::where('status', 'open')->count()
            : ($user->can('access-support-panel')
                ? \App\Models\Ticket::whereIn('department_id', $user->managedTicketDepartmentIds())->where('status', 'open')->count()
                : 0);
        $answeredMyTickets = ! $user->can('access-support-panel')
            ? \App\Models\Ticket::where('user_id', $user->id)->where('status', 'answered')->count()
            : 0;

        $pagesOpen = request()->routeIs('pages.*');
        $articlesOpen = request()->routeIs('articles.*', 'categories.*', 'tags.*');
        $artworksOpen = request()->routeIs('posts.*');
        $eventsOpen = request()->routeIs('events.*');
        $formsOpen = request()->routeIs('form-builder.admin.*');
        $usersOpen = request()->routeIs('users.*', 'roles.*', 'permissions.*');
        $ticketsOpen = request()->routeIs('tickets.*', 'ticket-departments.*');
        $settingsOpen = request()->routeIs('settings.*', 'social-links.*');
        $themeOpen = request()->routeIs('theme.*', 'sliders.*', 'fonts.*');

        $articlesUrl = $user->can('view-articles')
            ? route('articles.index')
            : ($user->can('manage-categories') ? route('categories.index') : route('tags.index'));
        $hasArticlesSubmenu = $user->canAny(['create-article', 'manage-categories', 'manage-tags']);

        $artworksUrl = $user->can('list-posts') ? route('posts.index') : route('posts.create');
        $hasArtworksSubmenu = $user->canAny(['create-post', 'manage-content']);

        $usersUrl = $user->can('view-users') ? route('users.index') : route('roles.index');
        $hasUsersSubmenu = $user->canAny(['manage-users', 'manage-roles']);

        $ticketsUrl = $user->can('access-support-panel') ? route('tickets.index') : route('ticket-departments.index');

        $settingsUrl = $user->can('manage-settings') ? route('settings.index') : route('social-links.index');

        $themeUrl = $user->can('manage-settings')
            ? route('theme.index')
            : ($user->can('manage-sliders') ? route('sliders.index') : route('fonts.index'));
    @endphp
    <div class="sidebar-header">
        <a href="{{ route('site.home') }}" class="sidebar-brand">
            <img width="120" src="{{ \App\Models\Setting::sidebarLogoUrl() }}" alt="لوگو">
        </a>
        <div class="sidebar-toggler">
            <span></span>
            <span></span>
            <span></span>
        </div>
    </div>
    <div class="sidebar-body">
        <ul class="nav" id="sidebarNav">
            <li class="nav-item">
                <a href="{{ route('site.home') }}" target="_blank" rel="noopener" class="nav-link">
                    <i class="link-icon" data-feather="globe"></i>
                    <span class="link-title">نمایش سایت</span>
                </a>
            </li>

            <li @class(['nav-item', 'active' => request()->routeIs('dashboard')])>
                <a href="{{ route('dashboard') }}" class="nav-link">
                    <i class="link-icon" data-feather="home"></i>
                    <span class="link-title">پیشخوان</span>
                </a>
            </li>

            @if ($user->usesArtistSidebar())
                @can('list-posts')
                    <li @class(['nav-item', 'active' => request()->routeIs('posts.index', 'posts.edit')])>
                        <a href="{{ route('posts.index') }}" class="nav-link">
                            <i class="link-icon" data-feather="layers"></i>
                            <span class="link-title">لیست آثار</span>
                        </a>
                    </li>
                @endcan

                @can('create-post')
                    <li @class(['nav-item', 'active' => request()->routeIs('posts.create')])>
                        <a href="{{ route('posts.create') }}" class="nav-link">
                            <i class="link-icon" data-feather="plus-circle"></i>
                            <span class="link-title">ثبت اثر</span>
                        </a>
                    </li>
                @endcan


                <li @class(['nav-item', 'active' => request()->routeIs('my-tickets.*')])>
                    <a href="{{ route('my-tickets.index') }}" class="nav-link">
                        <i class="link-icon" data-feather="headphones"></i>
                        <span class="link-title">پشتیبانی</span>
                        @if ($answeredMyTickets)
                            <span class="badge bg-success ms-auto" title="پاسخ داده شده">{{ $answeredMyTickets }}</span>
                        @endif
                    </a>
                </li>

                <li @class(['nav-item', 'active' => request()->routeIs('profile.*')])>
                    <a href="{{ route('profile.edit', ['user' => $user]) }}" class="nav-link">
                        <i class="link-icon" data-feather="user"></i>
                        <span class="link-title">ویرایش پروفایل</span>
                    </a>
                </li>

                <li class="nav-item">
                    <a href="{{ route('logout') }}" class="nav-link">
                        <i class="link-icon" data-feather="log-out"></i>
                        <span class="link-title">خروج</span>
                    </a>
                </li>
            @else



                {{-- درخواست هنرمندی برای کاربران عادی --}}
                @if ($user->artist_status !== 'approved')
                    @cannot('edit-content')
                        @cannot('manage-content')
                            <li @class(['nav-item', 'active' => request()->routeIs('artist.apply')])>
                                <a href="{{ route('artist.apply') }}" class="nav-link">
                                    <i class="link-icon" data-feather="feather"></i>
                                    <span class="link-title">ثبت‌نام به عنوان هنرمند</span>
                                    @if ($user->artist_status === 'pending')
                                        <span class="badge bg-warning text-dark ms-auto">در انتظار</span>
                                    @elseif ($user->artist_status === 'rejected')
                                        <span class="badge bg-danger ms-auto">رد شده</span>
                                    @endif
                                </a>
                            </li>
                        @endcannot
                    @endcannot
                @endif

                @cannot('access-support-panel')
                    <li @class(['nav-item', 'active' => request()->routeIs('my-tickets.*')])>
                        <a href="{{ route('my-tickets.index') }}" class="nav-link">
                            <i class="link-icon" data-feather="headphones"></i>
                            <span class="link-title">پشتیبانی</span>
                            @if ($answeredMyTickets)
                                <span class="badge bg-success ms-auto" title="پاسخ داده شده">{{ $answeredMyTickets }}</span>
                            @endif
                        </a>
                    </li>
                @endcannot

                @can('manage-pages')
                    <li @class(['nav-item', 'nav-item-split', 'active' => $pagesOpen])>
                        <div class="nav-split-row">
                            <a href="{{ route('pages.index') }}" class="nav-link nav-split-link">
                                <i class="link-icon" data-feather="book-open"></i>
                                <span class="link-title">برگه‌ها</span>
                            </a>
                            <button type="button" class="nav-split-toggle" data-bs-toggle="collapse"
                                    data-bs-target="#menu-pages" aria-expanded="{{ $pagesOpen ? 'true' : 'false' }}"
                                    aria-controls="menu-pages" aria-label="زیرمنوی برگه‌ها">
                                <i class="link-arrow" data-feather="chevron-down"></i>
                            </button>
                        </div>
                        <div @class(['collapse', 'show' => $pagesOpen]) id="menu-pages" data-bs-parent="#sidebarNav">
                            <ul class="nav sub-menu">
                                <li class="nav-item">
                                    <a href="{{ route('pages.create') }}" @class(['nav-link', 'active' => request()->routeIs('pages.create')])>ثبت
                                        برگه جدید</a>
                                </li>
                            </ul>
                        </div>
                    </li>
                @endcan

                @canany(['view-articles', 'manage-categories', 'manage-tags'])
                    @if ($hasArticlesSubmenu)
                        <li @class(['nav-item', 'nav-item-split', 'active' => $articlesOpen])>
                            <div class="nav-split-row">
                                <a href="{{ $articlesUrl }}" class="nav-link nav-split-link">
                                    <i class="link-icon" data-feather="file-text"></i>
                                    <span class="link-title">نوشته‌ها</span>
                                </a>
                                <button type="button" class="nav-split-toggle" data-bs-toggle="collapse"
                                        data-bs-target="#menu-articles"
                                        aria-expanded="{{ $articlesOpen ? 'true' : 'false' }}"
                                        aria-controls="menu-articles" aria-label="زیرمنوی نوشته‌ها">
                                    <i class="link-arrow" data-feather="chevron-down"></i>
                                </button>
                            </div>
                            <div @class(['collapse', 'show' => $articlesOpen]) id="menu-articles"
                                 data-bs-parent="#sidebarNav">
                                <ul class="nav sub-menu">
                                    @can('create-article')
                                        <li class="nav-item">
                                            <a href="{{ route('articles.create') }}" @class(['nav-link', 'active' => request()->routeIs('articles.create')])>ثبت
                                                نوشته جدید</a>
                                        </li>
                                    @endcan
                                    @can('manage-categories')
                                        <li class="nav-item">
                                            <a href="{{ route('categories.index') }}" @class(['nav-link', 'active' => request()->routeIs('categories.*')])>دسته‌بندی‌ها</a>
                                        </li>
                                    @endcan
                                    @can('manage-tags')
                                        <li class="nav-item">
                                            <a href="{{ route('tags.index') }}" @class(['nav-link', 'active' => request()->routeIs('tags.*')])>برچسب‌ها</a>
                                        </li>
                                    @endcan
                                </ul>
                            </div>
                        </li>
                    @else
                        <li @class(['nav-item', 'active' => $articlesOpen])>
                            <a href="{{ $articlesUrl }}" class="nav-link">
                                <i class="link-icon" data-feather="file-text"></i>
                                <span class="link-title">نوشته‌ها</span>
                            </a>
                        </li>
                    @endif
                @endcanany

                @canany(['list-posts', 'create-post'])
                    @if ($hasArtworksSubmenu)
                        <li @class(['nav-item', 'nav-item-split', 'active' => $artworksOpen])>
                            <div class="nav-split-row">
                                <a href="{{ $artworksUrl }}" class="nav-link nav-split-link">
                                    <i class="link-icon" data-feather="layers"></i>
                                    <span
                                        class="link-title">{{ $user->canAny(['view-content', 'review-content']) ? 'آثار هنری' : 'آثار من' }}</span>
                                    @if ($pendingPosts)
                                        <span class="badge bg-danger ms-auto"
                                              title="در انتظار بررسی">{{ $pendingPosts }}</span>
                                    @endif
                                </a>
                                <button type="button" class="nav-split-toggle" data-bs-toggle="collapse"
                                        data-bs-target="#menu-artworks"
                                        aria-expanded="{{ $artworksOpen ? 'true' : 'false' }}"
                                        aria-controls="menu-artworks" aria-label="زیرمنوی آثار هنری">
                                    <i class="link-arrow" data-feather="chevron-down"></i>
                                </button>
                            </div>
                            <div @class(['collapse', 'show' => $artworksOpen]) id="menu-artworks"
                                 data-bs-parent="#sidebarNav">
                                <ul class="nav sub-menu">
                                    @can('create-post')
                                        <li class="nav-item">
                                            <a href="{{ route('posts.create') }}" @class(['nav-link', 'active' => request()->routeIs('posts.create')])>ثبت
                                                اثر جدید</a>
                                        </li>
                                    @endcan
                                    @can('manage-content')
                                        <li class="nav-item">
                                            <a href="{{ route('posts.types') }}" @class(['nav-link', 'active' => request()->routeIs('posts.types')])>دسته‌بندی
                                                آثار</a>
                                        </li>
                                    @endcan
                                </ul>
                            </div>
                        </li>
                    @else
                        <li @class(['nav-item', 'active' => $artworksOpen])>
                            <a href="{{ $artworksUrl }}" class="nav-link">
                                <i class="link-icon" data-feather="layers"></i>
                                <span
                                    class="link-title">{{ $user->canAny(['view-content', 'review-content']) ? 'آثار هنری' : 'آثار من' }}</span>
                                @if ($pendingPosts)
                                    <span class="badge bg-danger ms-auto"
                                          title="در انتظار بررسی">{{ $pendingPosts }}</span>
                                @endif
                            </a>
                        </li>
                    @endif
                @endcanany

                @can('manage-events')
                    <li @class(['nav-item', 'nav-item-split', 'active' => $eventsOpen])>
                        <div class="nav-split-row">
                            <a href="{{ route('events.index') }}" class="nav-link nav-split-link">
                                <i class="link-icon" data-feather="calendar"></i>
                                <span class="link-title">قرار ها</span>
                            </a>
                            <button type="button" class="nav-split-toggle" data-bs-toggle="collapse"
                                    data-bs-target="#menu-events" aria-expanded="{{ $eventsOpen ? 'true' : 'false' }}"
                                    aria-controls="menu-events" aria-label="زیرمنوی قرار">
                                <i class="link-arrow" data-feather="chevron-down"></i>
                            </button>
                        </div>
                        <div @class(['collapse', 'show' => $eventsOpen]) id="menu-events" data-bs-parent="#sidebarNav">
                            <ul class="nav sub-menu">
                                <li class="nav-item">
                                    <a href="{{ route('events.create') }}" @class(['nav-link', 'active' => request()->routeIs('events.create')])>ثبت
                                        قرار جدید</a>
                                </li>
                            </ul>
                        </div>
                    </li>
                @endcan
                @can('manage-forms')
                    <li @class(['nav-item', 'nav-item-split', 'active' => $formsOpen])>
                        <div class="nav-split-row">
                            <a href="{{ route('form-builder.admin.forms.index') }}" class="nav-link nav-split-link">
                                <i class="link-icon" data-feather="clipboard"></i>
                                <span class="link-title">فرم‌ها</span>
                            </a>
                            <button type="button" class="nav-split-toggle" data-bs-toggle="collapse"
                                    data-bs-target="#menu-forms" aria-expanded="{{ $formsOpen ? 'true' : 'false' }}"
                                    aria-controls="menu-forms" aria-label="زیرمنوی فرم‌ها">
                                <i class="link-arrow" data-feather="chevron-down"></i>
                            </button>
                        </div>
                        <div @class(['collapse', 'show' => $formsOpen]) id="menu-forms" data-bs-parent="#sidebarNav">
                            <ul class="nav sub-menu">
                                <li class="nav-item">
                                    <a href="{{ route('form-builder.admin.forms.create') }}" @class(['nav-link', 'active' => request()->routeIs('form-builder.admin.forms.create')])>ساخت
                                        فرم جدید</a>
                                </li>
                            </ul>
                        </div>
                    </li>
                @endcan

                @canany(['view-users', 'manage-users', 'manage-roles'])
                    @if ($hasUsersSubmenu)
                        <li @class(['nav-item', 'nav-item-split', 'active' => $usersOpen])>
                            <div class="nav-split-row">
                                <a href="{{ $usersUrl }}" class="nav-link nav-split-link">
                                    <i class="link-icon" data-feather="users"></i>
                                    <span class="link-title">کاربرها</span>
                                    @if ($pendingUsers)
                                        <span class="badge bg-danger ms-auto"
                                              title="درخواست‌های هنرمندی در انتظار">{{ $pendingUsers }}</span>
                                    @endif
                                </a>
                                <button type="button" class="nav-split-toggle" data-bs-toggle="collapse"
                                        data-bs-target="#menu-users" aria-expanded="{{ $usersOpen ? 'true' : 'false' }}"
                                        aria-controls="menu-users" aria-label="زیرمنوی کاربرها">
                                    <i class="link-arrow" data-feather="chevron-down"></i>
                                </button>
                            </div>
                            <div @class(['collapse', 'show' => $usersOpen]) id="menu-users" data-bs-parent="#sidebarNav">
                                <ul class="nav sub-menu">
                                    @can('manage-users')
                                        <li class="nav-item">
                                            <a href="{{ route('users.create') }}" @class(['nav-link', 'active' => request()->routeIs('users.create')])>ثبت
                                                کاربر جدید</a>
                                        </li>
                                    @endcan
                                    @can('manage-roles')
                                        <li class="nav-item">
                                            <a href="{{ route('roles.index') }}" @class(['nav-link', 'active' => request()->routeIs('roles.*')])>مدیریت
                                                نقش‌ها</a>
                                        </li>
                                        <li class="nav-item">
                                            <a href="{{ route('permissions.index') }}" @class(['nav-link', 'active' => request()->routeIs('permissions.*')])>لیست
                                                مجوزها</a>
                                        </li>
                                    @endcan
                                </ul>
                            </div>
                        </li>
                    @else
                        <li @class(['nav-item', 'active' => $usersOpen])>
                            <a href="{{ $usersUrl }}" class="nav-link">
                                <i class="link-icon" data-feather="users"></i>
                                <span class="link-title">کاربرها</span>
                                @if ($pendingUsers)
                                    <span class="badge bg-danger ms-auto"
                                          title="درخواست‌های هنرمندی در انتظار">{{ $pendingUsers }}</span>
                                @endif
                            </a>
                        </li>
                    @endif
                @endcanany

                @can('manage-comments')
                    <li @class(['nav-item', 'active' => request()->routeIs('comments.*')])>
                        <a href="{{ route('comments.index') }}" class="nav-link">
                            <i class="link-icon" data-feather="message-square"></i>
                            <span class="link-title">دیدگاه‌ها</span>
                            @if ($pendingComments)
                                <span class="badge bg-danger ms-auto"
                                      title="در انتظار تأیید">{{ $pendingComments }}</span>
                            @endif
                        </a>
                    </li>
                @endcan

                @canany(['access-support-panel', 'manage-ticket-departments'])
                    @can('manage-ticket-departments')
                        <li @class(['nav-item', 'nav-item-split', 'active' => $ticketsOpen])>
                            <div class="nav-split-row">
                                <a href="{{ $ticketsUrl }}" class="nav-link nav-split-link">
                                    <i class="link-icon" data-feather="headphones"></i>
                                    <span class="link-title">پشتیبانی</span>
                                    @if ($openTickets)
                                        <span class="badge bg-danger ms-auto"
                                              title="درخواست های باز">{{ $openTickets }}</span>
                                    @endif
                                </a>
                                <button type="button" class="nav-split-toggle" data-bs-toggle="collapse"
                                        data-bs-target="#menu-tickets" aria-expanded="{{ $ticketsOpen ? 'true' : 'false' }}"
                                        aria-controls="menu-tickets" aria-label="زیرمنوی پشتیبانی سایت">
                                    <i class="link-arrow" data-feather="chevron-down"></i>
                                </button>
                            </div>
                            <div @class(['collapse', 'show' => $ticketsOpen]) id="menu-tickets" data-bs-parent="#sidebarNav">
                                <ul class="nav sub-menu">
                                    <li class="nav-item">
                                        <a href="{{ route('ticket-departments.index') }}" @class(['nav-link', 'active' => request()->routeIs('ticket-departments.*')])>بخش‌های
                                            پشتیبانی</a>
                                    </li>
                                </ul>
                            </div>
                        </li>
                    @else
                        <li @class(['nav-item', 'active' => $ticketsOpen])>
                            <a href="{{ route('tickets.index') }}" class="nav-link">
                                <i class="link-icon" data-feather="headphones"></i>
                                <span class="link-title">پشتیبانی</span>
                                @if ($openTickets)
                                    <span class="badge bg-danger ms-auto"
                                          title="درخواست های باز">{{ $openTickets }}</span>
                                @endif
                            </a>
                        </li>
                    @endcan
                @endcanany
                @can('manage-menus')
                    <li @class(['nav-item', 'active' => request()->routeIs('menus.*')])>
                        <a href="{{ route('menus.index') }}" class="nav-link">
                            <i class="link-icon" data-feather="menu"></i>
                            <span class="link-title">فهرست ها</span>
                        </a>
                    </li>
                @endcan

                @canany(['manage-settings', 'manage-social-links'])
                    <li @class(['nav-item', 'nav-item-split', 'active' => $settingsOpen])>
                        <div class="nav-split-row">
                            <a href="{{ $settingsUrl }}" class="nav-link nav-split-link">
                                <i class="link-icon" data-feather="settings"></i>
                                <span class="link-title">پیکربندی</span>
                                @if (\App\Models\Setting::maintenance())
                                    <span class="badge bg-warning text-dark ms-auto"
                                          title="حالت توسعه فعال است">توسعه</span>
                                @endif
                            </a>
                            <button type="button" class="nav-split-toggle" data-bs-toggle="collapse"
                                    data-bs-target="#menu-settings"
                                    aria-expanded="{{ $settingsOpen ? 'true' : 'false' }}"
                                    aria-controls="menu-settings" aria-label="زیرمنوی تنظیمات">
                                <i class="link-arrow" data-feather="chevron-down"></i>
                            </button>
                        </div>
                        <div @class(['collapse', 'show' => $settingsOpen]) id="menu-settings"
                             data-bs-parent="#sidebarNav">
                            <ul class="nav sub-menu">
                                @can('manage-settings')
                                    <li class="nav-item">
                                        <a href="{{ route('settings.index') }}" @class(['nav-link', 'active' => request()->routeIs('settings.*')])>تنظیمات
                                            عمومی</a>
                                    </li>
                                @endcan
                                @can('manage-social-links')
                                    <li class="nav-item">
                                        <a href="{{ route('social-links.index') }}" @class(['nav-link', 'active' => request()->routeIs('social-links.*')])>شبکه‌های
                                            اجتماعی</a>
                                    </li>
                                @endcan
                            </ul>
                        </div>
                    </li>
                @endcanany

                @canany(['manage-settings', 'manage-sliders', 'manage-fonts'])
                    <li @class(['nav-item', 'nav-item-split', 'active' => $themeOpen])>
                        <div class="nav-split-row">
                            <a href="{{ $themeUrl }}" class="nav-link nav-split-link">
                                <i class="link-icon" data-feather="layout"></i>
                                <span class="link-title">پوسته</span>
                            </a>
                            <button type="button" class="nav-split-toggle" data-bs-toggle="collapse"
                                    data-bs-target="#menu-theme" aria-expanded="{{ $themeOpen ? 'true' : 'false' }}"
                                    aria-controls="menu-theme" aria-label="زیرمنوی پوسته">
                                <i class="link-arrow" data-feather="chevron-down"></i>
                            </button>
                        </div>
                        <div @class(['collapse', 'show' => $themeOpen]) id="menu-theme" data-bs-parent="#sidebarNav">
                            <ul class="nav sub-menu">

                                @can('manage-sliders')
                                    <li class="nav-item">
                                        <a href="{{ route('sliders.index') }}" @class(['nav-link', 'active' => request()->routeIs('sliders.*')])>اسلایدرها</a>
                                    </li>
                                @endcan
                                @can('manage-fonts')
                                    <li class="nav-item">
                                        <a href="{{ route('fonts.index') }}" @class(['nav-link', 'active' => request()->routeIs('fonts.*')])>تنظیمات
                                            فونت</a>
                                    </li>
                                @endcan
                            </ul>
                        </div>
                    </li>
                @endcanany

            @endif
        </ul>
    </div>
</nav>
