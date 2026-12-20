<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotFoundPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_missing_pages_show_custom_404(): void
    {
        $this->get('/no-such-page')
            ->assertNotFound()
            ->assertSee('صفحه‌ای که دنبالش بودید پیدا نشد')
            ->assertSee(route('site.home'));

        // مطلب ناموجود (route model binding) هم همین صفحه را نشان می‌دهد
        $this->get('/post/no-such-post')->assertNotFound()->assertSee('بازگشت به خانه');
    }
}
