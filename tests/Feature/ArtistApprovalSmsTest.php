<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

class ArtistApprovalSmsTest extends TestCase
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

        if (! Schema::hasColumn('users', 'description')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->text('description')->nullable();
            });
        }

        $this->seed(RolePermissionSeeder::class);

        $this->admin = User::create([
            'first_name' => 'مدیر',
            'last_name' => 'سایت',
            'username' => 'admin_sms',
            'mobile' => '09120000001',
            'password' => 'secret123',
        ]);
        $this->admin->roles()->attach(Role::where('name', 'admin')->value('id'));

        config([
            'services.amoot.driver' => 'api',
            'services.amoot.token' => 'test-amoot-token',
            'services.amoot.artist_approval_pattern_id' => '7934',
        ]);
    }

    public function test_approving_pending_artist_from_users_list_sends_pattern_sms_with_full_name(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'https://portal.amootsms.com/rest/SendWithPattern' => Http::response(['Status' => 'Success']),
        ]);

        $applicant = User::create([
            'first_name' => 'علی',
            'last_name' => 'رضایی',
            'username' => 'ali_rezaei',
            'mobile' => '09123456789',
            'password' => 'secret123',
            'artist_status' => 'pending',
        ]);

        Livewire::actingAs($this->admin)
            ->test('admin::users.index')
            ->call('approveUser', $applicant->id)
            ->assertDispatched('notify', type: 'success', message: 'درخواست هنرمندی تأیید شد.');

        $applicant->refresh();

        $this->assertSame('approved', $applicant->artist_status);
        $this->assertTrue($applicant->roles()->where('name', 'artist')->exists());

        Http::assertSentCount(1);
        Http::assertSent(function (Request $request): bool {
            return $request->url() === 'https://portal.amootsms.com/rest/SendWithPattern'
                && $request->hasHeader('Authorization', 'test-amoot-token')
                && $request['Token'] === 'test-amoot-token'
                && $request['Mobile'] === '9123456789'
                && $request['PatternCodeID'] === '7934'
                && $request['PatternValues'] === 'علی رضایی';
        });
    }

    public function test_assigning_artist_role_in_user_form_sends_pattern_sms_with_full_name(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'https://portal.amootsms.com/rest/SendWithPattern' => Http::response(['Status' => 'Success']),
        ]);

        $artistRoleId = (string) Role::where('name', 'artist')->value('id');

        $user = User::create([
            'first_name' => 'سارا',
            'last_name' => 'محمدی',
            'username' => 'sara_mohammadi',
            'mobile' => '09129876543',
            'password' => 'secret123',
            'artist_status' => 'pending',
        ]);

        Livewire::actingAs($this->admin)
            ->test('admin::users.form', ['user' => $user])
            ->set('roles', [$artistRoleId])
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('users.index'));

        $this->assertSame('approved', $user->fresh()->artist_status);

        Http::assertSentCount(1);
        Http::assertSent(function (Request $request): bool {
            return $request->url() === 'https://portal.amootsms.com/rest/SendWithPattern'
                && $request['Mobile'] === '9129876543'
                && $request['PatternCodeID'] === '7934'
                && $request['PatternValues'] === 'سارا محمدی';
        });
    }

    public function test_editing_already_approved_artist_does_not_resend_approval_sms(): void
    {
        Http::preventStrayRequests();

        $artistRoleId = Role::where('name', 'artist')->value('id');

        $artist = User::create([
            'first_name' => 'مریم',
            'last_name' => 'کریمی',
            'username' => 'maryam_karimi',
            'mobile' => '09121112233',
            'password' => 'secret123',
            'artist_status' => 'approved',
        ]);
        $artist->roles()->attach($artistRoleId);

        Livewire::actingAs($this->admin)
            ->test('admin::users.form', ['user' => $artist])
            ->set('first_name', 'مریم سادات')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('users.index'));

        $this->assertSame('مریم سادات', $artist->fresh()->first_name);
        Http::assertNothingSent();
    }

    public function test_approval_succeeds_with_warning_when_amoot_returns_error(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'https://portal.amootsms.com/rest/SendWithPattern' => Http::response(['Status' => 'InvalidToken'], 200),
        ]);

        $applicant = User::create([
            'first_name' => 'رضا',
            'last_name' => 'اکبری',
            'username' => 'reza_akbari',
            'mobile' => '09123334455',
            'password' => 'secret123',
            'artist_status' => 'pending',
        ]);

        Livewire::actingAs($this->admin)
            ->test('admin::users.index')
            ->call('approveUser', $applicant->id)
            ->assertDispatched('notify', type: 'warning', message: 'درخواست هنرمندی تأیید شد، اما پیامک ارسال نشد.');

        $this->assertSame('approved', $applicant->fresh()->artist_status);
    }

    public function test_log_driver_skips_http_call_and_reports_success(): void
    {
        config(['services.amoot.driver' => 'log']);

        Http::preventStrayRequests();

        $applicant = User::create([
            'first_name' => 'نگار',
            'last_name' => 'حسینی',
            'username' => 'negar_hosseini',
            'mobile' => '09124445566',
            'password' => 'secret123',
            'artist_status' => 'pending',
        ]);

        Livewire::actingAs($this->admin)
            ->test('admin::users.index')
            ->call('approveUser', $applicant->id)
            ->assertDispatched('notify', type: 'success', message: 'درخواست هنرمندی تأیید شد.');

        Http::assertNothingSent();
    }
}
