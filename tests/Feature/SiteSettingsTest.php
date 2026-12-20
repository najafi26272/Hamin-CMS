<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class SiteSettingsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        if (! Schema::hasTable('states')) {
            Schema::create('states', function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->unsignedBigInteger('parent_id')->nullable();
                $table->timestamps();
            });
        }

        $this->seed(RolePermissionSeeder::class);

        $this->admin = $this->makeUser('admin_test', 'admin');
    }

    private function makeUser(string $username, ?string $role = null): User
    {
        static $n = 0;
        $user = User::create(['first_name' => 'کاربر', 'last_name' => 'تست', 'username' => $username, 'mobile' => '0912000'.str_pad((string) ++$n, 4, '0', STR_PAD_LEFT), 'password' => 'secret123']);
        if ($role) {
            $user->roles()->attach(Role::where('name', $role)->value('id'));
        }

        return $user->fresh();
    }

    public function test_admin_saves_title_and_description(): void
    {
        Livewire::actingAs($this->admin)->test('admin::settings.index')
            ->set('site_title', 'هامین تست')
            ->set('site_description', 'توضیح آزمایشی')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('هامین تست', Setting::siteTitle());

        $this->get('/')
            ->assertOk()
            ->assertSee('<title>هامین تست</title>', false)
            ->assertSee('توضیح آزمایشی');
    }

    public function test_admin_saves_theme_logos_favicon_and_copyright(): void
    {
        Livewire::actingAs($this->admin)->test('admin::settings.theme')
            ->set('logo', UploadedFile::fake()->image('logo.png', 400, 100))
            ->set('footer_logo', UploadedFile::fake()->image('footer-logo.png', 300, 90))
            ->set('sidebar_logo', UploadedFile::fake()->image('sidebar-logo.png', 240, 80))
            ->set('favicon', UploadedFile::fake()->image('icon.png', 64, 64))
            ->set('copyright_text', "خط اول کپی‌رایت تست\nخط دوم کپی‌رایت تست")
            ->call('save')
            ->assertHasNoErrors();

        $logo = Setting::get('logo');
        $footerLogo = Setting::get('footer_logo');
        $sidebarLogo = Setting::get('sidebar_logo');
        $favicon = Setting::get('favicon');

        Storage::disk('public')->assertExists($logo);
        Storage::disk('public')->assertExists($footerLogo);
        Storage::disk('public')->assertExists($sidebarLogo);
        Storage::disk('public')->assertExists($favicon);

        $this->get('/')
            ->assertOk()
            ->assertSee(Storage::disk('public')->url($logo))
            ->assertSee(Storage::disk('public')->url($footerLogo))
            ->assertSee('خط اول کپی‌رایت تست')
            ->assertSee('خط دوم کپی‌رایت تست');

        $this->actingAs($this->admin)->get(route('dashboard'))
            ->assertOk()
            ->assertSee(Storage::disk('public')->url($sidebarLogo))
            ->assertSee('خط اول کپی‌رایت تست')
            ->assertSee('خط دوم کپی‌رایت تست');

        Livewire::actingAs($this->admin)->test('admin::settings.theme')
            ->set('copyright_text', '')
            ->call('clearImage', 'logo')
            ->call('clearImage', 'footer_logo')
            ->call('clearImage', 'sidebar_logo')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('', Setting::copyrightText());
        $this->assertNull(Setting::get('logo'));
        $this->assertNull(Setting::get('footer_logo'));
        $this->assertNull(Setting::get('sidebar_logo'));
        Storage::disk('public')->assertMissing($logo);
        Storage::disk('public')->assertMissing($footerLogo);
        Storage::disk('public')->assertMissing($sidebarLogo);

        $this->get('/')
            ->assertOk()
            ->assertDontSee('class="footer-bottom"', false);

        $this->actingAs($this->admin)->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('class="footer ', false);
    }

    public function test_settings_validation(): void
    {
        Livewire::actingAs($this->admin)->test('admin::settings.index')
            ->set('site_title', '')
            ->call('save')
            ->assertHasErrors(['site_title']);

        $this->assertNull(Setting::query()->where('key', 'site_title')->first());

        Livewire::actingAs($this->admin)->test('admin::settings.theme')
            ->set('logo', UploadedFile::fake()->create('logo.svg', 10, 'image/svg+xml'))
            ->set('footer_logo', UploadedFile::fake()->create('footer.svg', 10, 'image/svg+xml'))
            ->set('sidebar_logo', UploadedFile::fake()->create('sidebar.svg', 10, 'image/svg+xml'))
            ->set('favicon', UploadedFile::fake()->create('icon.php', 10, 'text/plain'))
            ->call('save')
            ->assertHasErrors(['logo', 'footer_logo', 'sidebar_logo', 'favicon']);
    }

    public function test_settings_pages_need_permission(): void
    {
        $plainUser = $this->makeUser('plain_user');
        $this->actingAs($plainUser)->get(route('settings.index'))->assertForbidden();
        $this->actingAs($plainUser)->get(route('theme.index'))->assertForbidden();

        $this->actingAs($this->admin)->get(route('settings.index'))->assertOk()->assertSee('تنظیمات سایت');
        $this->actingAs($this->admin)->get(route('theme.index'))->assertOk()->assertSee('تنظیمات پوسته');
    }

    public function test_maintenance_mode_shows_page_to_visitors_only(): void
    {
        Setting::set(['maintenance_mode' => true]);

        $this->get('/')->assertStatus(503)->assertSee('در حال توسعه هستیم');
        $this->get(route('site.posts'))->assertStatus(503);
        $this->get(route('register'))->assertStatus(503);
        $this->get(route('login'))->assertOk()->assertSee('فقط مدیران و نویسندگان');

        // مدیر و نویسنده سایت را عادی می‌بینند
        $this->actingAs($this->admin)->get('/')->assertOk()->assertSee('حالت توسعه فعال است');
        $this->actingAs($this->makeUser('author_test', 'author'))->get('/')->assertOk();

        Setting::set(['maintenance_mode' => false]);
        auth()->logout();
        $this->get('/')->assertOk()->assertDontSee('در حال توسعه هستیم');
    }

    public function test_only_admin_and_authors_can_login_in_maintenance(): void
    {
        Setting::set(['maintenance_mode' => true]);
        $artist = $this->makeUser('artist_test', 'artist');
        $author = $this->makeUser('author_test', 'author');

        Livewire::test('auth::login')
            ->set('mobile', $artist->mobile)->set('password', 'secret123')
            ->call('login')
            ->assertHasErrors('mobile');
        $this->assertGuest();

        Livewire::test('auth::login')
            ->set('mobile', $author->mobile)->set('password', 'secret123')
            ->call('login')
            ->assertHasNoErrors()
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticated();
    }

    public function test_logged_in_regular_user_is_logged_out_when_maintenance_is_on(): void
    {
        $user = $this->makeUser('artist_test', 'artist');
        Setting::set(['maintenance_mode' => true]);

        $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
    }
}
