<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Post;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PostDetailPageTest extends TestCase
{
    use RefreshDatabase;

    private User $artist;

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

        $this->artist = User::create([
            'first_name' => 'مهدی',
            'last_name' => 'احمدی',
            'username' => 'mahdi_ahmadi',
            'mobile' => '09120001122',
            'password' => 'secret123',
            'artist_status' => 'approved',
        ]);
    }

    public function test_article_detail_page_hides_artist_box_even_when_author_is_approved_artist(): void
    {
        $category = Category::create([
            'name' => 'وبلاگ',
            'slug' => 'blog',
        ]);

        $article = Post::create([
            'user_id' => $this->artist->id,
            'type' => 'article',
            'title' => 'نوشته آزمایشی بدون باکس هنرمند',
            'slug' => 'article-no-artist-box',
            'creator_name' => 'مهدی احمدی',
            'content' => '<p>متن نوشته آزمایشی</p>',
            'status' => 'published',
            'published_at' => now()->subMinute(),
        ]);
        $article->categories()->attach($category->id);

        $response = $this->get($article->url);

        $response->assertOk()
            ->assertSee('نوشته آزمایشی بدون باکس هنرمند')
            ->assertSee('<a href="'.$category->url.'">وبلاگ</a>', false)
            ->assertDontSee('class="post-type"', false)
            ->assertDontSee('<dt>نوع</dt>', false)
            ->assertDontSee('<h3>هنرمند</h3>', false)
            ->assertDontSee('class="author-box"', false)
            ->assertDontSee('مهدی احمدی');
    }

    public function test_artwork_detail_page_shows_artist_box_receive_labels_and_fixed_share_links(): void
    {
        $artwork = Post::create([
            'user_id' => $this->artist->id,
            'type' => 'visual',
            'title' => 'نگاره آزمایشی',
            'slug' => 'visual-artwork-test',
            'creator_name' => 'مهدی احمدی',
            'content' => '<p>توضیحات نگاره</p>',
            'file_link' => 'https://example.com/artwork.zip',
            'status' => 'published',
            'published_at' => now()->subMinute(),
        ]);

        $response = $this->get($artwork->url);

        $response->assertOk()
            ->assertSee('class="post-type"', false)
            ->assertSee('<dt>نوع</dt>', false)
            ->assertSee('<a href="'.Post::artworkUrl('visual').'">نگاره‌ها</a>', false)
            ->assertSee('<h3>هنرمند</h3>', false)
            ->assertSee('مهدی احمدی')
            ->assertSee('دریافت فایل اصلی')
            ->assertSee('برای دریافت فایل باید وارد حساب کاربری خود شوید.')
            ->assertDontSee('دانلود')
            ->assertSee('href="https://web.rubika.ir/"', false)
            ->assertSee('data-share-fallback="روبیکا"', false)
            ->assertSee('href="https://web.splus.ir/"', false)
            ->assertSee('data-share-fallback="سروش"', false)
            ->assertDontSee('rubika.ir/share/url')
            ->assertDontSee('splus.ir/share/url');
    }
}
