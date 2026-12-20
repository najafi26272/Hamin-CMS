<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Services\OtpService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class SoftDeletedUserRegistrationTest extends TestCase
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

        $this->seed(RolePermissionSeeder::class);
        config(['services.amoot.driver' => 'log']);
    }

    public function test_public_register_purges_soft_deleted_account_and_creates_new_user(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('avatars/old-user.jpg', 'img');

        $oldUser = User::create([
            'first_name' => 'قدیمی',
            'last_name' => 'حذف‌شده',
            'mobile' => '09125551234',
            'avatar' => 'avatars/old-user.jpg',
            'password' => 'secret123',
        ]);
        $oldId = $oldUser->id;
        $oldUser->delete();

        $component = Livewire::test('auth::register')
            ->set('first_name', 'علی')
            ->set('last_name', 'رضایی')
            ->set('mobile', '09125551234')
            ->call('sendCode')
            ->assertHasNoErrors()
            ->assertSet('step', 2);

        $this->assertNotNull(User::withTrashed()->find($oldId));

        Cache::put('otp-code:register:09125551234', [
            'hash' => hash_hmac('sha256', '12345', config('app.key')),
            'attempts' => 0,
        ], OtpService::TTL);

        $component
            ->set('code', '12345')
            ->call('register')
            ->assertHasNoErrors()
            ->assertRedirect(route('dashboard'));

        $this->assertNull(User::withTrashed()->find($oldId));
        Storage::disk('public')->assertMissing('avatars/old-user.jpg');

        $newUser = User::where('mobile', '09125551234')->first();
        $this->assertNotNull($newUser);
        $this->assertNotSame($oldId, $newUser->id);
        $this->assertSame('علی', $newUser->first_name);
        $this->assertSame('رضایی', $newUser->last_name);
    }

    public function test_public_register_still_rejects_active_user_mobile(): void
    {
        User::create([
            'first_name' => 'فعال',
            'last_name' => 'کاربر',
            'mobile' => '09125550000',
            'password' => 'secret123',
        ]);

        Livewire::test('auth::register')
            ->set('first_name', 'جدید')
            ->set('last_name', 'کاربر')
            ->set('mobile', '09125550000')
            ->call('sendCode')
            ->assertHasErrors(['mobile']);
    }

    public function test_admin_user_creation_purges_soft_deleted_mobile_conflict(): void
    {
        $admin = User::create([
            'first_name' => 'مدیر',
            'last_name' => 'سایت',
            'username' => 'admin_purge',
            'mobile' => '09120000099',
            'password' => 'secret123',
        ]);
        $admin->roles()->attach(Role::where('name', 'admin')->value('id'));

        $trashed = User::create([
            'first_name' => 'قدیمی',
            'last_name' => 'تست',
            'mobile' => '09126661122',
            'email' => 'old@example.com',
            'username' => 'old_user',
            'password' => 'secret123',
        ]);
        $trashedId = $trashed->id;
        $trashed->delete();

        Livewire::actingAs($admin)
            ->test('admin::users.form')
            ->set('first_name', 'سارا')
            ->set('last_name', 'محمدی')
            ->set('mobile', '09126661122')
            ->set('email', 'old@example.com')
            ->set('username', 'old_user')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('users.index'));

        $this->assertNull(User::withTrashed()->find($trashedId));

        $created = User::where('mobile', '09126661122')->first();
        $this->assertNotNull($created);
        $this->assertNotSame($trashedId, $created->id);
        $this->assertSame('سارا', $created->first_name);
    }

    public function test_profile_mobile_change_purges_soft_deleted_mobile_conflict(): void
    {
        $trashed = User::create([
            'first_name' => 'حذف',
            'last_name' => 'شده',
            'mobile' => '09127778899',
            'password' => 'secret123',
        ]);
        $trashedId = $trashed->id;
        $trashed->delete();

        $user = User::create([
            'first_name' => 'رضا',
            'last_name' => 'اکبری',
            'mobile' => '09127770000',
            'password' => 'secret123',
        ]);

        $component = Livewire::actingAs($user)
            ->test('admin::profile.form', ['user' => $user])
            ->call('openMobileModal')
            ->set('newMobile', '09127778899')
            ->call('sendMobileCode')
            ->assertHasNoErrors()
            ->assertSet('mobileStep', 2);

        Cache::put('otp-code:change_mobile:09127778899', [
            'hash' => hash_hmac('sha256', '54321', config('app.key')),
            'attempts' => 0,
        ], OtpService::TTL);

        $component
            ->set('mobileCode', '54321')
            ->call('verifyMobileCode')
            ->assertHasNoErrors();

        $this->assertNull(User::withTrashed()->find($trashedId));
        $this->assertSame('09127778899', $user->fresh()->mobile);
    }
}
