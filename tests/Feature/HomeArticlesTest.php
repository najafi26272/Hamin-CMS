<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HomeArticlesTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_shows_only_the_four_latest_published_articles(): void
    {
        $this->freezeTime();
        $user = User::create(['first_name' => 'نویسنده', 'last_name' => 'سایت', 'username' => 'writer', 'password' => 'secret123']);

        foreach (range(1, 5) as $number) {
            $post = Post::create([
                'user_id' => $user->id,
                'type' => 'article',
                'title' => 'نوشته '.$number,
                'slug' => 'article-'.$number,
                'content' => 'متن نوشته',
                'status' => 'published',
                'published_at' => now()->subDays($number),
            ]);

            if ($number === 1) {
                $category = Category::create(['name' => 'هنر معاصر', 'slug' => 'contemporary-art']);
                $post->categories()->attach($category);
            }
        }

        foreach ([['visual', 'published', now()->subHour()], ['article', 'draft', now()->subHour()], ['article', 'published', now()->addDay()]] as $index => [$type, $status, $publishedAt]) {
            Post::create([
                'user_id' => $user->id,
                'type' => $type,
                'title' => 'excluded-'.$index,
                'slug' => 'excluded-'.$index,
                'content' => 'متن',
                'status' => $status,
                'published_at' => $publishedAt,
            ]);
        }

        $response = $this->get('/')->assertOk();

        $response->assertSee('خواندنی‌ها')
            ->assertSee('هنر معاصر')
            ->assertSee(route('site.category', $category))
            ->assertSeeInOrder(['نوشته 1', 'نوشته 2', 'نوشته 3', 'نوشته 4'])
            ->assertDontSee('نوشته 5')
            ->assertDontSee('excluded-1')
            ->assertDontSee('excluded-2')
            ->assertSee(route('site.articles'));
        $this->assertSame(['article-1', 'article-2', 'article-3', 'article-4'], $response->viewData('articles')->pluck('slug')->all());
    }

    public function test_home_hides_reading_section_without_published_articles(): void
    {
        $this->get('/')->assertOk()->assertDontSee('خواندنی‌ها');
    }
}
