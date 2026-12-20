<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Post;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class LoadMoreListsTest extends TestCase
{
    use RefreshDatabase;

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

        if (! Schema::hasColumn('users', 'description')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->text('description')->nullable();
            });
        }
    }

    public function test_artists_list_uses_load_more_and_returns_ajax_json(): void
    {
        foreach (range(1, 18) as $i) {
            User::create([
                'first_name' => 'هنرمند'.str_pad((string) $i, 2, '0', STR_PAD_LEFT),
                'last_name' => 'تست',
                'username' => 'artist_'.$i,
                'mobile' => '0912001'.str_pad((string) $i, 4, '0', STR_PAD_LEFT),
                'password' => 'secret123',
                'artist_status' => 'approved',
            ]);
        }

        $this->get(route('site.artists'))
            ->assertOk()
            ->assertSee('id="artists-list"', false)
            ->assertSee('data-load-more', false)
            ->assertSee('data-target="#artists-list"', false)
            ->assertSee('نمایش بیشتر');

        $ajax = $this->get(route('site.artists', ['page' => 2]), [
            'X-Requested-With' => 'XMLHttpRequest',
            'Accept' => 'application/json',
        ]);

        $ajax->assertOk()
            ->assertJsonStructure(['html', 'next_url'])
            ->assertJsonPath('next_url', null);

        $this->assertStringContainsString('artist_17', (string) $ajax->json('html'));
    }

    public function test_artist_profile_works_list_uses_load_more_and_returns_ajax_json(): void
    {
        $artist = User::create([
            'first_name' => 'سعید',
            'last_name' => 'نوری',
            'username' => 'saeed_noori',
            'mobile' => '09120020001',
            'password' => 'secret123',
            'artist_status' => 'approved',
        ]);

        foreach (range(1, 14) as $i) {
            Post::create([
                'user_id' => $artist->id,
                'type' => 'poem',
                'title' => 'سروده شماره '.$i,
                'slug' => 'artist-poem-'.$i,
                'content' => '<p>متن شعر</p>',
                'status' => 'published',
                'published_at' => now()->subMinutes($i),
            ]);
        }

        $this->get(route('site.artist', $artist->username))
            ->assertOk()
            ->assertSee('id="artist-posts-list"', false)
            ->assertSee('data-load-more', false)
            ->assertSee('data-target="#artist-posts-list"', false)
            ->assertSee('نمایش بیشتر');

        $ajax = $this->get(route('site.artist', ['username' => $artist->username, 'page' => 2]), [
            'X-Requested-With' => 'XMLHttpRequest',
            'Accept' => 'application/json',
        ]);

        $ajax->assertOk()
            ->assertJsonStructure(['html', 'next_url'])
            ->assertJsonPath('next_url', null);

        $this->assertStringContainsString('سروده شماره 13', (string) $ajax->json('html'));
    }

    public function test_invitations_list_uses_load_more_and_returns_ajax_json(): void
    {
        foreach (range(1, 14) as $i) {
            Event::create([
                'title' => 'فراخوان شماره '.$i,
                'slug' => 'invitation-item-'.$i,
                'description' => '<p>توضیحات</p>',
                'starts_at' => now()->addDays($i),
                'ends_at' => now()->addDays($i + 1),
                'is_active' => true,
            ]);
        }

        $this->get(route('site.invitations'))
            ->assertOk()
            ->assertSee('id="events-list"', false)
            ->assertSee('data-load-more', false)
            ->assertSee('data-target="#events-list"', false)
            ->assertSee('نمایش بیشتر');

        $ajax = $this->get(route('site.invitations', ['page' => 2]), [
            'X-Requested-With' => 'XMLHttpRequest',
            'Accept' => 'application/json',
        ]);

        $ajax->assertOk()
            ->assertJsonStructure(['html', 'next_url'])
            ->assertJsonPath('next_url', null);

        $this->assertStringContainsString('فراخوان شماره 13', (string) $ajax->json('html'));
    }

    public function test_artist_profile_shows_only_artworks_and_excludes_articles(): void
    {
        $artist = User::create([
            'first_name' => 'مریم',
            'last_name' => 'حیدری',
            'username' => 'maryam_heidari',
            'mobile' => '09120029999',
            'password' => 'secret123',
            'artist_status' => 'approved',
        ]);

        Post::create([
            'user_id' => $artist->id,
            'type' => 'visual',
            'title' => 'نگاره هنرمند',
            'slug' => 'artist-visual-work',
            'content' => '<p>توضیح نگاره</p>',
            'status' => 'published',
            'published_at' => now()->subMinute(),
        ]);

        Post::create([
            'user_id' => $artist->id,
            'type' => 'article',
            'title' => 'نوشته معمولی وبلاگ',
            'slug' => 'artist-regular-article',
            'content' => '<p>متن نوشته</p>',
            'status' => 'published',
            'published_at' => now()->subMinute(),
        ]);

        $this->get(route('site.artist', $artist->username))
            ->assertOk()
            ->assertSee('نگاره هنرمند')
            ->assertSee('آثار (1)')
            ->assertDontSee('نوشته معمولی وبلاگ');
    }
}
