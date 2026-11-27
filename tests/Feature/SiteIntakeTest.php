<?php

namespace Tests\Feature;

use App\Enums\SiteStatus;
use App\Enums\SourceType;
use App\Models\Site;
use App\Models\Source;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SiteIntakeTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_user_can_create_a_site_with_only_a_name_and_a_city(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('sites.store'), [
            'name' => 'Blue Bottle Coffee',
            'city' => 'Amman',
        ]);

        $site = Site::firstWhere('name', 'Blue Bottle Coffee');

        $this->assertNotNull($site);
        $response->assertRedirect(route('sites.show', $site));
        $this->assertSame($user->id, $site->user_id);
        $this->assertSame(SiteStatus::Draft, $site->status);
        $this->assertSame(0, $site->sources()->count());
    }

    public function test_name_and_city_are_required(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('sites.store'), [])
            ->assertSessionHasErrors(['name', 'city']);

        $this->assertDatabaseCount('sites', 0);
    }

    public function test_the_intake_screens_render(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('sites/index')
                ->has('sites', 0));

        $this->get(route('sites.create'))
            ->assertInertia(fn (Assert $page) => $page->component('sites/create'));

        $site = Site::factory()->for($user)->create();

        $this->get(route('sites.show', $site))
            ->assertInertia(fn (Assert $page) => $page
                ->component('sites/show')
                ->where('site.name', $site->name)
                ->has('sources', 0));
    }

    public function test_files_links_and_notes_are_stored_as_separate_sources(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('sites.store'), [
            'name' => 'Blue Bottle Coffee',
            'city' => 'Amman',
            'website' => 'https://bluebottle.example',
            'links' => "https://instagram.example/bluebottle\n\nhttps://bluebottle.example/about",
            'notes' => 'We roast on Tuesdays.',
            'files' => [
                UploadedFile::fake()->create('menu.pdf', 120, 'application/pdf'),
            ],
        ]);

        $site = Site::firstWhere('name', 'Blue Bottle Coffee');

        $this->assertNotNull($site);
        $response->assertRedirect(route('sites.show', $site));

        $this->assertSame(5, $site->sources()->count());
        $this->assertDatabaseHas('sources', [
            'site_id' => $site->id,
            'type' => SourceType::Link->value,
            'url' => 'https://bluebottle.example/about',
        ]);
        $this->assertDatabaseHas('sources', [
            'site_id' => $site->id,
            'type' => SourceType::User->value,
            'raw_text' => 'We roast on Tuesdays.',
        ]);

        $file = $site->sources()->where('type', SourceType::File)->firstOrFail();

        $this->assertSame('menu.pdf', $file->original_name);
        $this->assertSame('application/pdf', $file->mime_type);
        Storage::disk('local')->assertExists($file->path);
    }

    public function test_files_with_a_disallowed_real_mime_type_are_rejected(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();

        $this->actingAs($user)->post(route('sites.store'), [
            'name' => 'Blue Bottle Coffee',
            'city' => 'Amman',
            'files' => [
                UploadedFile::fake()->create('payload.exe', 5, 'application/x-msdownload'),
            ],
        ])->assertSessionHasErrors('files.0');

        $this->assertDatabaseCount('sites', 0);
    }

    public function test_files_larger_than_ten_megabytes_are_rejected(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();

        $this->actingAs($user)->post(route('sites.store'), [
            'name' => 'Blue Bottle Coffee',
            'city' => 'Amman',
            'files' => [
                UploadedFile::fake()->create('huge.pdf', 10241, 'application/pdf'),
            ],
        ])->assertSessionHasErrors('files.0');

        $this->assertDatabaseCount('sites', 0);
    }

    public function test_a_user_cannot_open_another_users_site(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();
        $site = Site::factory()->for($owner)->create();

        $this->actingAs($intruder)
            ->get(route('sites.show', $site))
            ->assertForbidden();
    }

    public function test_only_the_owner_can_download_an_uploaded_file(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('sites/1/sources/menu.pdf', 'menu');

        $owner = User::factory()->create();
        $intruder = User::factory()->create();

        $site = Site::factory()->for($owner)->create();
        $source = Source::factory()->for($site)->create([
            'type' => SourceType::File,
            'path' => 'sites/1/sources/menu.pdf',
            'original_name' => 'menu.pdf',
            'mime_type' => 'application/pdf',
        ]);

        $this->actingAs($owner)
            ->get(route('sources.file', [$site, $source]))
            ->assertOk();

        $this->actingAs($intruder)
            ->get(route('sources.file', [$site, $source]))
            ->assertForbidden();
    }
}
