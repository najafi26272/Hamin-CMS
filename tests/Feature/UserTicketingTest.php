<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Ticket;
use App\Models\TicketDepartment;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\TicketDepartmentSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class UserTicketingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $responder;

    private User $user;

    private User $artist;

    private User $otherUser;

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

        $this->seed([RolePermissionSeeder::class, TicketDepartmentSeeder::class]);

        $this->admin = User::create([
            'first_name' => 'مدیر',
            'last_name' => 'پشتیبانی',
            'mobile' => '09120001001',
            'password' => 'secret123',
        ]);
        $this->admin->roles()->attach(Role::where('name', 'admin')->firstOrFail()->id);

        $this->responder = User::create([
            'first_name' => 'حامد',
            'last_name' => 'مسئول',
            'mobile' => '09120001005',
            'password' => 'secret123',
        ]);

        $this->user = User::create([
            'first_name' => 'زهرا',
            'last_name' => 'مرادی',
            'mobile' => '09120001002',
            'password' => 'secret123',
        ]);

        $this->artist = User::create([
            'first_name' => 'امیر',
            'last_name' => 'هنرمند',
            'mobile' => '09120001003',
            'password' => 'secret123',
        ]);
        $this->artist->roles()->attach(Role::where('name', 'artist')->firstOrFail()->id);

        $this->otherUser = User::create([
            'first_name' => 'رضا',
            'last_name' => 'کاظمی',
            'mobile' => '09120001004',
            'password' => 'secret123',
        ]);
    }

    public function test_regular_user_and_artist_see_support_link_with_headset_icon_and_list(): void
    {
        $myTicket = Ticket::factory()->create([
            'user_id' => $this->user->id,
            'subject' => 'درخواست اول من',
        ]);

        $someoneElsesTicket = Ticket::factory()->create([
            'user_id' => $this->otherUser->id,
            'subject' => 'درخواست کاربر دیگر',
        ]);

        $this->actingAs($this->user)
            ->get(route('my-tickets.index'))
            ->assertOk()
            ->assertSee('<title>پیشخوان کاربری |', false)
            ->assertSee('data-feather="headphones"', false)
            ->assertSee('پشتیبانی سایت')
            ->assertSee('ثبت درخواست جدید')
            ->assertSee($myTicket->subject)
            ->assertDontSee($someoneElsesTicket->subject);

        $this->actingAs($this->artist)
            ->get(route('my-tickets.index'))
            ->assertOk()
            ->assertSee('<title>پیشخوان کاربری |', false)
            ->assertSee('data-feather="headphones"', false)
            ->assertSee('پشتیبانی سایت')
            ->assertSee('ثبت درخواست جدید');

        $this->actingAs($this->admin)
            ->get(route('tickets.index'))
            ->assertOk()
            ->assertSee('<title>پنل مدیریت |', false);
    }

    public function test_creating_ticket_sends_sms_pattern_7596_to_department_responder_and_main_admin(): void
    {
        Storage::fake('local');
        Http::fake([
            'portal.amootsms.com/*' => Http::response(['Status' => 'Success'], 200),
        ]);

        config([
            'services.amoot.driver' => 'api',
            'services.amoot.token' => 'test-token',
            'services.amoot.new_ticket_pattern_id' => '7596',
        ]);

        $this->actingAs($this->user);

        $department = TicketDepartment::active()->firstOrFail();
        $department->update(['responder_id' => $this->responder->id]);

        $file = UploadedFile::fake()->create('screenshot.png', 150, 'image/png');

        $this->get(route('my-tickets.create'))
            ->assertOk()
            ->assertSee('موضوع')
            ->assertSee('بخش مربوطه')
            ->assertSee('اولویت')
            ->assertSee('متن پیام')
            ->assertSee('فایل پیوست');

        Livewire::test('admin::my-tickets.create')
            ->set('subject', 'مشکل در ویرایش پروفایل')
            ->set('department_id', (string) $department->id)
            ->set('priority', 'high')
            ->set('body', 'سلام، هنگام ذخیره اطلاعات خطا دریافت می‌کنم.')
            ->set('attachments', [$file])
            ->call('save')
            ->assertHasNoErrors();

        $ticket = Ticket::where('subject', 'مشکل در ویرایش پروفایل')->firstOrFail();
        $this->assertSame($this->user->id, $ticket->user_id);
        $this->assertSame($department->id, $ticket->department_id);
        $this->assertSame('high', $ticket->priority);
        $this->assertSame('open', $ticket->status);

        $attachment = $ticket->messages()->firstOrFail()->attachments()->firstOrFail();
        Storage::disk('local')->assertExists($attachment->path);

        // پیامک 7596 باید هم برای مسئول بخش و هم برای ادمین اصلی ارسال شود
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $r): bool => $r['Mobile'] === '9120001005'
            && $r['PatternCodeID'] === '7596'
            && $r['PatternValues'] === 'مشکل در ویرایش پروفایل');
        Http::assertSent(fn (Request $r): bool => $r['Mobile'] === '9120001001'
            && $r['PatternCodeID'] === '7596'
            && $r['PatternValues'] === 'مشکل در ویرایش پروفایل');
    }

    public function test_user_cannot_view_other_users_tickets_or_internal_notes_and_sees_close_confirmation(): void
    {
        $ticket = Ticket::factory()->answered()->create([
            'user_id' => $this->user->id,
            'subject' => 'سوال درباره آثار هنری',
        ]);

        $ticket->messages()->create([
            'user_id' => $this->user->id,
            'body' => 'پیام اولیه کاربر',
            'is_staff' => false,
            'is_internal' => false,
        ]);

        $ticket->messages()->create([
            'user_id' => $this->admin->id,
            'body' => 'یادداشت محرمانه داخلی',
            'is_staff' => true,
            'is_internal' => true,
        ]);

        $ticket->messages()->create([
            'user_id' => $this->admin->id,
            'body' => 'پاسخ رسمی پشتیبان به کاربر',
            'is_staff' => true,
            'is_internal' => false,
        ]);

        $this->actingAs($this->user)
            ->get(route('my-tickets.show', $ticket))
            ->assertOk()
            ->assertSee('confirmAction(() => $wire.closeTicket()', false)
            ->assertSee('پیام اولیه کاربر')
            ->assertSee('پاسخ رسمی پشتیبان به کاربر')
            ->assertSee('مدیر پشتیبانی')
            ->assertDontSee('یادداشت محرمانه داخلی');

        $this->actingAs($this->otherUser)
            ->get(route('my-tickets.show', $ticket))
            ->assertForbidden();
    }

    public function test_user_can_reply_and_close_own_ticket(): void
    {
        Storage::fake('local');
        $this->actingAs($this->user);

        $ticket = Ticket::factory()->answered()->create([
            'user_id' => $this->user->id,
        ]);

        $file = UploadedFile::fake()->create('extra.pdf', 80, 'application/pdf');

        Livewire::test('admin::my-tickets.show', ['ticket' => $ticket])
            ->set('replyBody', 'ممنون، یک فایل تکمیلی ارسال کردم.')
            ->set('attachments', [$file])
            ->call('sendReply')
            ->assertHasNoErrors();

        $ticket->refresh();
        $this->assertSame('open', $ticket->status);
        $this->assertSame($this->user->id, $ticket->last_reply_by);
        $this->assertCount(1, $ticket->messages);
        $this->assertCount(1, $ticket->messages()->first()->attachments);

        Livewire::test('admin::my-tickets.show', ['ticket' => $ticket])
            ->call('closeTicket');

        $ticket->refresh();
        $this->assertSame('closed', $ticket->status);
        $this->assertNotNull($ticket->closed_at);
        $this->assertSame($this->user->id, $ticket->closed_by);
    }
}
