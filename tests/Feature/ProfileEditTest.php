<?php

namespace Tests\Feature;

use App\Models\ArtSpecialty;
use App\Models\Role;
use App\Models\State;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

class ProfileEditTest extends TestCase
{
    use RefreshDatabase;

    private State $province;

    private State $city;

    private ArtSpecialty $specialty;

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

        $this->province = new State;
        $this->province->name = 'سیستان و بلوچستان';
        $this->province->save();

        $this->city = new State;
        $this->city->name = 'زاهدان';
        $this->city->parent_id = $this->province->id;
        $this->city->save();

        $this->specialty = ArtSpecialty::create([
            'name' => 'خوشنویسی',
            'content_type' => 'visual',
        ]);
    }

    public function test_regular_user_profile_hides_and_ignores_artist_only_fields(): void
    {
        $user = User::create([
            'first_name' => 'حسین',
            'last_name' => 'کریمی',
            'mobile' => '09121110001',
            'password' => 'secret123',
        ]);

        Livewire::actingAs($user)
            ->test('admin::profile.form', ['user' => $user])
            ->assertDontSee('id="art_specialty"', false)
            ->assertDontSee('id="instagram_id"', false)
            ->assertDontSee('id="description"', false)
            ->assertDontSee('اطلاعات پروفایل هنرمند')
            ->set('first_name', 'حسین رضا')
            ->set('instagram_id', 'ignored_insta')
            ->set('description', 'توضیح غیرمجاز')
            ->set('art_specialty', [(string) $this->specialty->id])
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('notify', type: 'success', message: 'اطلاعات پروفایل با موفقیت به‌روزرسانی شد.');

        $user->refresh();

        $this->assertSame('حسین رضا', $user->first_name);
        $this->assertNull($user->instagram_id);
        $this->assertNull($user->description);
        $this->assertCount(0, $user->artSpecialties);
    }

    public function test_artist_role_sees_and_validates_artist_fields(): void
    {
        $artist = User::create([
            'first_name' => 'زهرا',
            'last_name' => 'مرادی',
            'mobile' => '09121110002',
            'avatar' => 'avatars/existing.jpg',
            'password' => 'secret123',
        ]);
        $artist->roles()->attach(Role::where('name', 'artist')->value('id'));

        Livewire::actingAs($artist)
            ->test('admin::profile.form', ['user' => $artist])
            ->assertSee('id="art_specialty"', false)
            ->assertSee('id="instagram_id"', false)
            ->assertSee('id="description"', false)
            ->assertSee('اطلاعات پروفایل هنرمند')
            ->call('save')
            ->assertHasErrors(['art_specialty', 'instagram_id', 'username']);

        Livewire::actingAs($artist)
            ->test('admin::profile.form', ['user' => $artist])
            ->set('birth_date', '1995-05-10')
            ->set('education_degree', 'کارشناسی')
            ->set('state_id', (string) $this->province->id)
            ->set('city_id', (string) $this->city->id)
            ->set('virtual_space_number', '09121110002')
            ->set('instagram_id', '@zahra.art')
            ->set('description', 'معرفی هنرمند')
            ->set('username', 'zahra_art')
            ->set('art_specialty', [(string) $this->specialty->id])
            ->call('save')
            ->assertHasNoErrors();

        $artist->refresh();

        $this->assertSame('zahra.art', $artist->instagram_id);
        $this->assertSame('معرفی هنرمند', $artist->description);
        $this->assertSame('zahra_art', $artist->username);
        $this->assertSame([$this->specialty->id], $artist->artSpecialties->pluck('id')->all());
    }

    public function test_art_group_role_also_sees_and_saves_artist_fields(): void
    {
        $artGroupRole = Role::create([
            'name' => 'art-group',
            'label' => 'گروه هنری',
        ]);

        $groupUser = User::create([
            'first_name' => 'گروه',
            'last_name' => 'هامین',
            'mobile' => '09121110003',
            'avatar' => 'avatars/group.jpg',
            'password' => 'secret123',
        ]);
        $groupUser->roles()->attach($artGroupRole->id);

        Livewire::actingAs($groupUser)
            ->test('admin::profile.form', ['user' => $groupUser])
            ->assertSee('id="art_specialty"', false)
            ->assertSee('id="instagram_id"', false)
            ->assertSee('id="description"', false)
            ->assertSee('اطلاعات پروفایل هنرمند')
            ->set('birth_date', '1990-01-01')
            ->set('education_degree', 'کارشناسی')
            ->set('state_id', (string) $this->province->id)
            ->set('city_id', (string) $this->city->id)
            ->set('virtual_space_number', '09121110003')
            ->set('instagram_id', 'hamin_group')
            ->set('description', 'معرفی گروه هنری')
            ->set('username', 'hamin_group')
            ->set('art_specialty', [(string) $this->specialty->id])
            ->call('save')
            ->assertHasNoErrors();

        $groupUser->refresh();

        $this->assertSame('hamin_group', $groupUser->instagram_id);
        $this->assertSame('معرفی گروه هنری', $groupUser->description);
        $this->assertSame([$this->specialty->id], $groupUser->artSpecialties->pluck('id')->all());
    }
}
