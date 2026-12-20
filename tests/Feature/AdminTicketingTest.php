<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Ticket;
use App\Models\TicketAttachment;
use App\Models\TicketDepartment;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\TicketDepartmentSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class AdminTicketingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $supportManager;

    private User $departmentResponder;

    private User $regularUser;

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
            'last_name' => 'اصلی',
            'mobile' => '09120000001',
            'password' => 'secret123',
        ]);
        $this->admin->roles()->attach(Role::where('name', 'admin')->firstOrFail()->id);

        $supportRole = Role::create([
            'name' => 'support',
            'label' => 'مدیر پشتیبانی',
        ]);
        $supportRole->permissions()->attach(
            Permission::where('name', 'manage-tickets')->firstOrFail()->id
        );

        $this->supportManager = User::create([
            'first_name' => 'مریم',
            'last_name' => 'پشتیبان',
            'mobile' => '09120000004',
            'password' => 'secret123',
        ]);
        $this->supportManager->roles()->attach($supportRole->id);

        $this->departmentResponder = User::create([
            'first_name' => 'کاوه',
            'last_name' => 'مسئول',
            'mobile' => '09120000005',
            'password' => 'secret123',
        ]);

        $this->regularUser = User::create([
            'first_name' => 'سارا',
            'last_name' => 'احمدی',
            'mobile' => '09120000002',
            'password' => 'secret123',
        ]);

        $this->otherUser = User::create([
            'first_name' => 'علی',
            'last_name' => 'رضایی',
            'mobile' => '09120000003',
            'password' => 'secret123',
        ]);
    }

    public function test_unauthorized_user_cannot_access_admin_ticketing_pages(): void
    {
        $department = TicketDepartment::firstOrFail();
        $ticket = Ticket::factory()->create([
            'user_id' => $this->regularUser->id,
            'department_id' => $department->id,
        ]);

        $this->actingAs($this->regularUser)
            ->get(route('tickets.index'))
            ->assertForbidden();

        $this->actingAs($this->regularUser)
            ->get(route('tickets.show', $ticket))
            ->assertForbidden();

        $this->actingAs($this->regularUser)
            ->get(route('ticket-departments.index'))
            ->assertForbidden();

        $this->actingAs($this->regularUser)
            ->get(route('ticket-departments.create'))
            ->assertForbidden();

        $this->actingAs($this->regularUser)
            ->get(route('ticket-departments.edit', $department))
            ->assertForbidden();
    }

    public function test_ticket_managers_have_no_create_ticket_form_and_headset_icon_renders(): void
    {
        $this->assertFalse(Route::has('tickets.create'));
        $this->assertDatabaseHas('permissions', ['name' => 'manage-tickets']);
        $this->assertDatabaseHas('permissions', ['name' => 'manage-ticket-departments']);

        $this->actingAs($this->admin)
            ->get(route('my-tickets.create'))
            ->assertForbidden();

        $this->actingAs($this->admin)
            ->get(route('my-tickets.index'))
            ->assertRedirect(route('tickets.index'));

        $this->actingAs($this->supportManager)
            ->get(route('my-tickets.create'))
            ->assertForbidden();

        $this->actingAs($this->supportManager)
            ->get(route('tickets.index'))
            ->assertOk()
            ->assertSee('data-feather="headphones"', false)
            ->assertDontSee('ثبت درخواست جدید');

        $this->actingAs($this->supportManager)
            ->get(route('ticket-departments.index'))
            ->assertForbidden();
    }

    public function test_admin_can_manage_departments_with_responder_and_without_slug_or_order(): void
    {
        $this->actingAs($this->admin);

        $this->get(route('ticket-departments.index'))
            ->assertOk()
            ->assertSee('پشتیبانی فنی')
            ->assertSee('مسئول پاسخگو')
            ->assertDontSee('نامک')
            ->assertDontSee('ترتیب نمایش');

        Livewire::test('admin::ticket-departments.form')
            ->set('name', 'امور مالی و اشتراک')
            ->set('responder_id', (string) $this->departmentResponder->id)
            ->set('description', 'رسیدگی به مسائل مالی')
            ->set('is_active', true)
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('ticket-departments.index'));

        $department = TicketDepartment::where('name', 'امور مالی و اشتراک')->firstOrFail();
        $this->assertSame($this->departmentResponder->id, $department->responder_id);
        $this->assertTrue($department->is_active);

        Livewire::test('admin::ticket-departments.form', ['department' => $department])
            ->set('name', 'امور مالی')
            ->set('responder_id', '')
            ->call('save')
            ->assertHasNoErrors();

        $department->refresh();
        $this->assertSame('امور مالی', $department->name);
        $this->assertNull($department->responder_id);

        $ticket = Ticket::factory()->create([
            'user_id' => $this->regularUser->id,
            'department_id' => $department->id,
        ]);

        Livewire::test('admin::ticket-departments.index')
            ->call('toggleActive', $department->id)
            ->call('deleteDepartment', $department->id);

        $this->assertDatabaseMissing('ticket_departments', ['id' => $department->id]);
        $this->assertNull($ticket->fresh()->department_id);
    }

    public function test_department_responder_only_sees_and_handles_assigned_department_tickets(): void
    {
        $departments = TicketDepartment::take(2)->get();
        $myDept = $departments[0];
        $otherDept = $departments[1];

        $myDept->update(['responder_id' => $this->departmentResponder->id]);

        $myDeptTicket = Ticket::factory()->create([
            'user_id' => $this->regularUser->id,
            'department_id' => $myDept->id,
            'subject' => 'سوال مربوط به بخش مسئول',
            'status' => 'open',
        ]);

        $otherDeptTicket = Ticket::factory()->create([
            'user_id' => $this->otherUser->id,
            'department_id' => $otherDept->id,
            'subject' => 'سوال مربوط به بخش دیگر',
            'status' => 'open',
        ]);

        // مسئول بخش فقط درخواست بخش خودش را می‌بیند
        $this->actingAs($this->departmentResponder)
            ->get(route('tickets.index'))
            ->assertOk()
            ->assertSee($myDeptTicket->subject)
            ->assertDontSee($otherDeptTicket->subject);

        // مسئول بخش به جزئیات بخش دیگر دسترسی ندارد
        $this->actingAs($this->departmentResponder)
            ->get(route('tickets.show', $otherDeptTicket))
            ->assertForbidden();

        // مسئول بخش می‌تواند به درخواست بخش خودش پاسخ دهد اما اجازه حذف ندارد
        config(['services.amoot.driver' => 'log']);
        $this->actingAs($this->departmentResponder);

        Livewire::test('admin::tickets.show', ['ticket' => $myDeptTicket])
            ->set('replyMode', 'reply')
            ->set('replyBody', 'پاسخ مسئول بخش به کاربر')
            ->set('replyStatus', 'answered')
            ->call('sendReply')
            ->assertHasNoErrors();

        $this->assertSame('answered', $myDeptTicket->fresh()->status);
        $this->assertSame($this->departmentResponder->id, $myDeptTicket->fresh()->latestStaffReply->user_id);

        Livewire::test('admin::tickets.show', ['ticket' => $myDeptTicket])
            ->call('deleteTicket')
            ->assertForbidden();

        // مدیر دارای مجوز manage-tickets هر دو بخش را می‌بیند
        $this->actingAs($this->supportManager)
            ->get(route('tickets.index'))
            ->assertOk()
            ->assertSee($myDeptTicket->subject)
            ->assertSee($otherDeptTicket->subject);
    }

    public function test_admin_can_filter_and_bulk_manage_tickets_in_index(): void
    {
        $this->actingAs($this->admin);

        $department = TicketDepartment::firstOrFail();

        $openTicket = Ticket::factory()->create([
            'user_id' => $this->regularUser->id,
            'department_id' => $department->id,
            'subject' => 'خطای ورود به حساب',
            'status' => 'open',
            'priority' => 'urgent',
        ]);

        $closedTicket = Ticket::factory()->closed()->create([
            'user_id' => $this->otherUser->id,
            'department_id' => $department->id,
            'subject' => 'سوال عمومی درباره فراخوان',
            'priority' => 'low',
        ]);

        $this->get(route('tickets.index'))
            ->assertOk()
            ->assertSee($openTicket->ticket_number)
            ->assertSee($closedTicket->ticket_number);

        Livewire::test('admin::tickets.index')
            ->set('status', 'open')
            ->assertSee($openTicket->subject)
            ->assertDontSee($closedTicket->subject)
            ->set('status', '')
            ->set('selected', [(string) $openTicket->id])
            ->call('bulk', 'closed');

        $openTicket->refresh();
        $this->assertSame('closed', $openTicket->status);
        $this->assertNotNull($openTicket->closed_at);
        $this->assertSame($this->admin->id, $openTicket->closed_by);

        Livewire::test('admin::tickets.index')
            ->call('setStatus', $openTicket->id, 'open')
            ->call('deleteTicket', $closedTicket->id);

        $this->assertSame('open', $openTicket->fresh()->status);
        $this->assertNull($openTicket->fresh()->closed_at);
        $this->assertSoftDeleted('tickets', ['id' => $closedTicket->id]);
    }

    public function test_replying_to_ticket_sends_sms_pattern_7996_to_user_but_internal_note_does_not(): void
    {
        Storage::fake('local');
        Http::fake([
            'portal.amootsms.com/*' => Http::response(['Status' => 'Success'], 200),
        ]);

        config([
            'services.amoot.driver' => 'api',
            'services.amoot.token' => 'test-token',
            'services.amoot.ticket_reply_pattern_id' => '7996',
        ]);

        $departments = TicketDepartment::take(2)->get();
        $initialReplyAt = now()->subHours(2)->startOfSecond();

        $ticket = Ticket::factory()->create([
            'user_id' => $this->regularUser->id,
            'department_id' => $departments[0]->id,
            'subject' => 'بررسی اثر ارسالی',
            'status' => 'open',
            'priority' => 'normal',
            'last_reply_at' => $initialReplyAt,
        ]);

        // یادداشت داخلی نباید پیامک ارسال کند
        $this->actingAs($this->admin);
        Livewire::test('admin::tickets.show', ['ticket' => $ticket])
            ->set('replyMode', 'internal')
            ->set('replyBody', 'نیاز به بررسی تیم فنی دارد.')
            ->call('sendReply')
            ->assertHasNoErrors();

        Http::assertNothingSent();

        // پاسخ رسمی باید پیامک با کد الگو 7996 و متغیرهای name و subject ارسال کند
        $this->actingAs($this->supportManager);
        $attachmentFile = UploadedFile::fake()->create('answer.txt', 10, 'text/plain');

        Livewire::test('admin::tickets.show', ['ticket' => $ticket])
            ->set('replyMode', 'reply')
            ->set('replyBody', 'مشکل حساب کاربری شما برطرف شد.')
            ->set('replyStatus', 'answered')
            ->set('attachments', [$attachmentFile])
            ->call('sendReply')
            ->assertHasNoErrors()
            ->assertSee('مریم پشتیبان');

        Http::assertSentCount(1);
        Http::assertSent(function (Request $request): bool {
            return str_ends_with($request->url(), '/SendWithPattern')
                && $request['Mobile'] === '9120000002'
                && $request['PatternCodeID'] === '7996'
                && $request['PatternValues'] === 'سارا احمدی,بررسی اثر ارسالی';
        });
    }

    public function test_attachment_download_enforces_department_responder_and_internal_note_permissions(): void
    {
        Storage::fake('local');

        $departments = TicketDepartment::take(2)->get();
        $departments[0]->update(['responder_id' => $this->departmentResponder->id]);

        $ticket = Ticket::factory()->create([
            'user_id' => $this->regularUser->id,
            'department_id' => $departments[1]->id,
        ]);

        $publicMessage = $ticket->messages()->create([
            'user_id' => $this->admin->id,
            'body' => 'پاسخ عمومی',
            'is_staff' => true,
            'is_internal' => false,
        ]);
        $publicMessage->storeAttachments([
            UploadedFile::fake()->create('public.txt', 5, 'text/plain'),
        ]);

        $internalMessage = $ticket->messages()->create([
            'user_id' => $this->admin->id,
            'body' => 'یادداشت داخلی',
            'is_staff' => true,
            'is_internal' => true,
        ]);
        $internalMessage->storeAttachments([
            UploadedFile::fake()->create('secret.txt', 5, 'text/plain'),
        ]);

        /** @var TicketAttachment $publicAttachment */
        $publicAttachment = $publicMessage->attachments()->firstOrFail();
        /** @var TicketAttachment $internalAttachment */
        $internalAttachment = $internalMessage->attachments()->firstOrFail();

        // مسئول بخش دیگر به پیوست این بخش دسترسی ندارد
        $this->actingAs($this->departmentResponder)
            ->get(route('tickets.attachments.download', $publicAttachment))
            ->assertForbidden();

        // مدیر پشتیبانی به همه پیوست‌ها دسترسی دارد
        $this->actingAs($this->supportManager)
            ->get(route('tickets.attachments.download', $publicAttachment))
            ->assertOk();

        $this->actingAs($this->supportManager)
            ->get(route('tickets.attachments.download', $internalAttachment))
            ->assertOk();

        $this->actingAs($this->regularUser)
            ->get(route('tickets.attachments.download', $publicAttachment))
            ->assertOk();

        $this->actingAs($this->regularUser)
            ->get(route('tickets.attachments.download', $internalAttachment))
            ->assertForbidden();
    }
}
