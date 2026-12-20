<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Post;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

class CategoryDisplaySettingsTest extends TestCase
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
            'username' => 'cat_admin',
            'mobile' => '09120008811',
            'password' => 'secret123',
        ]);
        $this->admin->roles()->attach(Role::where('name', 'admin')->value('id'));
        $this->admin->refresh();
    }

    public function test_admin_can_save_category_display_settings_and_site_renders_them(): void
    {
        Livewire::actingAs($this->admin)->test('admin::categories.form')
            ->set('name', 'یادداشت‌های ویژه')
            ->set('slug', 'special_notes')
            ->set('display_layout', 'horizontal')
            ->set('desktop_cols', 2)
            ->set('mobile_cols', 1)
            ->set('show_date', false)
            ->set('show_excerpt', true)
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('categories.index'));

        $category = Category::where('slug', 'special_notes')->firstOrFail();

        $this->assertSame([
            'layout' => 'horizontal',
            'desktop_cols' => 2,
            'mobile_cols' => 1,
            'show_date' => false,
            'show_excerpt' => true,
        ], $category->displaySettings());

        $post = Post::create([
            'user_id' => $this->admin->id,
            'type' => 'article',
            'title' => 'مطلب آزمایشی افقی',
            'slug' => 'horizontal_sample_post',
            'content' => '<p>متن خلاصه آزمایشی برای بررسی نمایش خلاصه در کارت افقی.</p>',
            'status' => 'published',
            'published_at' => now()->subDay(),
        ]);
        $post->categories()->attach($category->id);

        $this->get('/special_notes')
            ->assertOk()
            ->assertSee('cat-d-2', false)
            ->assertSee('cat-m-1', false)
            ->assertSee('cat-layout-horizontal', false)
            ->assertSee('card-horizontal', false)
            ->assertSee('card-excerpt', false)
            ->assertDontSee('class="card-date"', false);

        $ajax = $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->get('/special_notes?page=1')
            ->assertOk();

        $html = (string) $ajax->json('html');
        $this->assertStringContainsString('card-horizontal', $html);
        $this->assertStringContainsString('card-excerpt', $html);
        $this->assertStringNotContainsString('class="card-date"', $html);
    }

    public function test_category_without_display_settings_uses_defaults(): void
    {
        $category = Category::create([
            'name' => 'خواندنی‌ها',
            'slug' => 'readings_default',
        ]);

        $post = Post::create([
            'user_id' => $this->admin->id,
            'type' => 'article',
            'title' => 'مطلب پیش‌فرض',
            'slug' => 'default_sample_post',
            'content' => '<p>متن آزمایشی</p>',
            'status' => 'published',
            'published_at' => now()->subDay(),
        ]);
        $post->categories()->attach($category->id);

        $this->get('/readings_default')
            ->assertOk()
            ->assertSee('cat-d-4', false)
            ->assertSee('cat-m-2', false)
            ->assertDontSee('card-horizontal', false)
            ->assertDontSee('card-excerpt', false)
            ->assertSee('class="card-date"', false);
    }
}
