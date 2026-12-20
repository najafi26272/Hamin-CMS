<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Event;
use App\Models\MenuItem;
use App\Models\Page;
use App\Models\Post;
use App\Models\PostType;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

class SiteRoutingAndMenuTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        if (! Schema::hasTable('states')) {
            Schema::create('states', function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->unsignedBigInteger('parent_id')->nullable();
                $table->timestamps();
            });
        }

        $this->seed(RolePermissionSeeder::class);

        $this->admin = User::create([
            'first_name' => 'مدیر',
            'last_name' => 'سایت',
            'username' => 'routing_admin',
            'mobile' => '09120007788',
            'password' => 'secret123',
        ]);
        $this->admin->roles()->attach(Role::where('name', 'admin')->value('id'));
    }

    public function test_category_archive_and_article_detail_work_without_category_prefix(): void
    {
        $category = Category::create(['name' => 'اخبار', 'slug' => 'news']);

        $article = Post::create([
            'user_id' => $this->admin->id,
            'type' => 'article',
            'title' => 'خبر جدید هامین',
            'slug' => 'hamin-news-item',
            'content' => '<p>متن خبر جدید</p>',
            'status' => 'published',
            'published_at' => now()->subMinute(),
        ]);
        $article->categories()->attach($category->id);

        $this->assertSame(url('/news'), $category->url);
        $this->assertSame(url('/news/hamin-news-item'), $article->url);

        $this->get('/news')
            ->assertOk()
            ->assertSee('اخبار')
            ->assertSee('خبر جدید هامین');

        $this->get('/news/hamin-news-item')
            ->assertOk()
            ->assertSee('خبر جدید هامین')
            ->assertSee('href="'.$category->url.'"', false);

        $this->get('/category/news')->assertRedirect(url('/news'));
    }

    public function test_page_with_slug_event_renders_normally_without_redirecting_to_invitations(): void
    {
        $page = Page::create([
            'user_id' => $this->admin->id,
            'title' => 'رویداد ویژه',
            'slug' => 'event',
            'content' => '<p>محتوای اختصاصی برگه event</p>',
            'is_active' => true,
        ]);

        $this->assertSame(url('/event'), $page->url);

        $this->get('/event')
            ->assertOk()
            ->assertSee('رویداد ویژه')
            ->assertSee('محتوای اختصاصی برگه event');
    }

    public function test_artwork_archive_and_detail_use_artwork_type_slug(): void
    {
        PostType::updateOrCreate(
            ['key' => 'poem'],
            ['name' => 'سروده‌ها', 'slug' => 'poem', 'sort_order' => 1]
        );
        PostType::flushCache();

        $poem = Post::create([
            'user_id' => $this->admin->id,
            'type' => 'poem',
            'title' => 'غزل بهاری',
            'slug' => 'spring-ghazal',
            'content' => '<p>متن شعر بهاری</p>',
            'status' => 'published',
            'published_at' => now()->subMinute(),
        ]);

        $this->assertSame(url('/poem/spring-ghazal'), $poem->url);

        $this->get('/poem')
            ->assertOk()
            ->assertSee('غزل بهاری');

        $this->get('/poem/spring-ghazal')
            ->assertOk()
            ->assertSee('غزل بهاری');
    }

    public function test_invitations_routes_and_labels_use_invitation_and_farakhan(): void
    {
        $invitation = Event::create([
            'title' => 'فراخوان جشنواره',
            'slug' => 'festival-call',
            'description' => '<p>توضیحات فراخوان</p>',
            'starts_at' => now()->addDay(),
            'ends_at' => now()->addDays(5),
            'is_active' => true,
        ]);

        $this->assertSame(url('/panel/invitations'), route('events.index'));
        $this->assertSame(url('/invitations'), route('site.invitations'));
        $this->assertSame(url('/invitations/festival-call'), route('site.invitation', $invitation));

        $this->get('/invitations')
            ->assertOk()
            ->assertSee('فراخوان‌ها')
            ->assertSee('فراخوان جشنواره')
            ->assertDontSee('رویداد');

        $this->get('/invitations/festival-call')
            ->assertOk()
            ->assertSee('فراخوان‌ها')
            ->assertSee('فراخوان جشنواره')
            ->assertDontSee('رویدادهای دیگر');
    }

    public function test_menu_manager_builds_clean_urls_for_categories_pages_and_invitations(): void
    {
        Category::create(['name' => 'یادداشت‌ها', 'slug' => 'notes']);
        Page::create([
            'user_id' => $this->admin->id,
            'title' => 'صفحه رویداد',
            'slug' => 'event',
            'content' => '<p>متن</p>',
            'is_active' => true,
        ]);

        Livewire::actingAs($this->admin)
            ->test('admin::menus.menus')
            ->call('create')
            ->set('linkSource', 'category')
            ->set('selectedTarget', 'notes')
            ->assertSet('url', '/notes')
            ->call('save')
            ->assertHasNoErrors();

        Livewire::actingAs($this->admin)
            ->test('admin::menus.menus')
            ->call('create')
            ->set('linkSource', 'page')
            ->set('selectedTarget', '__invitations__')
            ->assertSet('url', '/invitations')
            ->assertSet('title', 'فراخوان‌ها')
            ->call('save')
            ->assertHasNoErrors();

        Livewire::actingAs($this->admin)
            ->test('admin::menus.menus')
            ->call('create')
            ->set('linkSource', 'page')
            ->set('selectedTarget', 'event')
            ->assertSet('url', '/event')
            ->call('save')
            ->assertHasNoErrors();

        $notesItem = MenuItem::where('url', '/notes')->firstOrFail();
        $eventItem = MenuItem::where('url', '/event')->firstOrFail();

        Livewire::actingAs($this->admin)
            ->test('admin::menus.menus')
            ->call('edit', $notesItem->id)
            ->assertSet('linkSource', 'category')
            ->assertSet('selectedTarget', 'notes');

        Livewire::actingAs($this->admin)
            ->test('admin::menus.menus')
            ->call('edit', $eventItem->id)
            ->assertSet('linkSource', 'page')
            ->assertSet('selectedTarget', 'event');
    }

    public function test_panel_and_auth_routes_are_not_intercepted_by_wildcard_site_routes(): void
    {
        $this->get('/login')->assertOk();
        $this->get('/register')->assertOk();
        $this->get('/panel/dashboard')->assertRedirect(route('login'));

        $this->actingAs($this->admin)
            ->get('/panel/dashboard')
            ->assertOk();

        $this->actingAs($this->admin)
            ->get('/panel/invitations')
            ->assertOk();
    }
}
