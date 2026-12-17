<nav class="navbar">
    <div class="navbar-content">

        @php
            $logoUrl = \App\Models\Setting::logoUrl();
        @endphp

        <div class="logo-mini-wrapper">
            <a href="/" class="sidebar-brand">
                <img width="120" src="{{ $logoUrl }}" alt="لوگو">
            </a>
        </div>

        <ul class="navbar-nav">
            <li class="theme-switcher-wrapper nav-item d-none d-md-flex">
                <input type="checkbox" value="" id="theme-switcher" data-theme-switcher>
                <label for="theme-switcher">
                    <div class="box">
                        <div class="ball"></div>
                        <div class="icons">
                            <i class="me-2 icon-md" data-feather="sun"></i>
                            <i class="me-2 icon-md" data-feather="moon"></i>
                        </div>
                    </div>
                </label>
            </li>

            <li class="nav-item dropdown">
                <a class="nav-link dropdown-toggle" href="#" id="profileDropdown" role="button" data-bs-toggle="dropdown"
                   data-bs-auto-close="outside" aria-haspopup="true" aria-expanded="false">
                    <span class="profile-arrow" aria-hidden="true"></span>
                    <img class="w-30px h-30px ms-1 rounded-circle" src="{{ Auth::user()?->avatar_url }}" alt="profile">
                    <span class="profile-name">{{ Auth::user()?->first_name }} {{ Auth::user()?->last_name }}</span>
                </a>
                <div class="dropdown-menu profile-menu p-0" aria-labelledby="profileDropdown">
                    <div class="profile-menu-header d-flex flex-column align-items-center border-bottom px-5 py-3">
                        <div class="profile-menu-avatar mb-3">
                            <img width="50" class="wd-40 ht-40 rounded-circle" src="{{ Auth::user()?->avatar_url }}" alt="">
                        </div>
                        <div class="profile-menu-name text-center">
                            <p class="tx-16 fw-bolder">{{ Auth::user()?->first_name }} {{ Auth::user()?->last_name }}</p>
                        </div>
                    </div>
                    <ul class="list-unstyled p-1">
                        <li class="dropdown-item py-2 profile-theme-item d-md-none">
                            <label for="theme-switcher-mobile" class="profile-theme-row text-body mb-0">
                                <span class="theme-switcher-control">
                                    <input type="checkbox" value="" id="theme-switcher-mobile" data-theme-switcher>
                                    <span class="box">
                                        <span class="ball"></span>
                                        <span class="icons">
                                            <i class="icon-md" data-feather="sun"></i>
                                            <i class="icon-md" data-feather="moon"></i>
                                        </span>
                                    </span>
                                </span>
                            </label>
                        </li>

                        <li class="dropdown-item py-2">
                            <a href="{{route('profile.edit' , ['user'=>Auth::user()])}}" class="text-body ms-0">
                                <i class="me-2 icon-md" data-feather="edit"></i>
                                <span>ویرایش حساب کاربری</span>
                            </a>
                        </li>

                        <li class="dropdown-item py-2">
                            <a href="{{route('logout')}}" class="text-body ms-0">
                                <i class="me-2 icon-md" data-feather="log-out"></i>
                                <span>برون رفت</span>
                            </a>
                        </li>
                    </ul>
                </div>
            </li>
        </ul>

        <a href="#" class="sidebar-toggler">
            <i data-feather="menu"></i>
        </a>

    </div>
</nav>
