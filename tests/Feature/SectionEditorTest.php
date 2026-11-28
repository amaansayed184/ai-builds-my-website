<?php

namespace Tests\Feature;

use App\Enums\FactStatus;
use App\Enums\SectionStatus;
use App\Enums\SiteStatus;
use App\Jobs\RegenerateSectionJob;
use App\Models\Section;
use App\Models\Site;
use App\Models\User;
use App\Services\Generation\GenerationProgress;
use App\Services\Generation\SectionRegenerator;
use App\Services\Generation\SectionStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class SectionEditorTest extends TestCase
{
    use RefreshDatabase;

    public function test_editing_a_section_saves_the_text_as_a_new_version(): void
    {
        $owner = User::factory()->create();
        $site = $this->builtSite($owner);
        $hero = $this->section($site, 'hero');

        $this->actingAs($owner)
            ->patch(route('sections.update', [$site, $hero]), [
                'fields' => [
                    'headline' => 'Coffee, roasted here',
                    'subheadline' => 'A small roastery in Amman.',
                    'cta' => 'Come in',
                ],
            ])
            ->assertRedirect();

        $hero->refresh();

        $this->assertSame('Coffee, roasted here', $hero->content['headline']);
        $this->assertSame(SectionStatus::Draft, $hero->status);
        $this->assertSame(2, $hero->versions()->count());

        $latest = $hero->versions()->orderByDesc('version')->firstOrFail();
        $this->assertSame('Coffee, roasted here', $latest->content['headline']);

        // Editing the wording does not unbuild the site.
        $this->assertSame(SiteStatus::Generated, $site->refresh()->status);
    }

    public function test_a_field_that_does_not_belong_to_the_section_is_refused(): void
    {
        $owner = User::factory()->create();
        $site = $this->builtSite($owner);
        $hero = $this->section($site, 'hero');

        $this->actingAs($owner)
            ->patch(route('sections.update', [$site, $hero]), [
                'fields' => [
                    'headline' => 'Something else',
                    'phone' => '077 000 0000',
                ],
            ])
            ->assertSessionHasErrors('fields');

        $this->assertSame('Old headline', $hero->refresh()->content['headline']);
        $this->assertSame(1, $hero->versions()->count());
    }

    public function test_contact_details_are_not_editable_text(): void
    {
        $owner = User::factory()->create();
        $site = $this->builtSite($owner);

        $contact = app(SectionStore::class)->save($site, 'contact', [
            'heading' => 'Contact',
            'intro' => 'Say hello.',
            'details' => ['phone' => '079 123 4567', 'city' => 'Amman'],
        ]);

        $this->actingAs($owner)
            ->patch(route('sections.update', [$site, $contact]), [
                'fields' => ['heading' => 'Find us', 'intro' => 'Drop in.'],
            ])
            ->assertRedirect();

        $contact->refresh();

        $this->assertSame('Find us', $contact->content['heading']);
        $this->assertSame('079 123 4567', $contact->content['details']['phone']);
    }

    public function test_regenerating_one_section_leaves_the_others_alone_and_guards_the_copy(): void
    {
        config(['services.gemini.key' => 'test-key']);

        $owner = User::factory()->create();
        $site = $this->builtSite($owner);
        $hero = $this->section($site, 'hero');
        $about = $this->section($site, 'about');

        Http::fake([
            '*generativelanguage.googleapis.com*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [['text' => json_encode([
                        'headline' => 'The best coffee in Amman',
                        'subheadline' => 'Call 078 111 2222 to order.',
                        'cta' => 'Visit us',
                    ])]]],
                ]],
            ], 200),
        ]);

        (new RegenerateSectionJob($site, $hero))->handle(
            app(SectionRegenerator::class),
            app(GenerationProgress::class),
        );

        $hero->refresh();
        $about->refresh();

        // Both sentences were removed by the guard, so the headline falls back
        // to the confirmed business name.
        $this->assertSame('Blue Bottle Coffee', $hero->content['headline']);
        $this->assertSame('', $hero->content['subheadline']);
        $this->assertCount(2, $hero->guard_notes ?? []);
        $this->assertSame(SectionStatus::NeedsAttention, $hero->status);
        $this->assertSame(2, $hero->versions()->count());

        $this->assertSame('We roast.', $about->content['body']);
        $this->assertSame(1, $about->versions()->count());

        $this->assertSame(SiteStatus::Generated, $site->refresh()->status);
    }

    public function test_regenerating_is_refused_while_a_fact_is_unconfirmed(): void
    {
        config(['services.gemini.key' => 'test-key']);

        $owner = User::factory()->create();
        $site = $this->builtSite($owner);
        $hero = $this->section($site, 'hero');

        $site->facts()->create([
            'field' => 'email',
            'value' => 'hello@example.com',
            'status' => FactStatus::Unverified,
        ]);

        $this->actingAs($owner)
            ->post(route('sections.regenerate', [$site, $hero]))
            ->assertRedirect();

        $this->assertSame('Old headline', $hero->refresh()->content['headline']);
        $this->assertSame(1, $hero->versions()->count());
        $this->assertSame(SiteStatus::Generated, $site->refresh()->status);
    }

    public function test_regenerating_needs_an_api_key(): void
    {
        config(['services.gemini.key' => null]);

        $owner = User::factory()->create();
        $site = $this->builtSite($owner);
        $hero = $this->section($site, 'hero');

        $this->actingAs($owner)
            ->post(route('sections.regenerate', [$site, $hero]))
            ->assertRedirect();

        $this->assertSame(1, $hero->refresh()->versions()->count());
        $this->assertSame(SiteStatus::Generated, $site->refresh()->status);
    }

    public function test_regenerating_queues_the_job_for_one_section(): void
    {
        config(['services.gemini.key' => 'test-key']);
        Queue::fake();

        $owner = User::factory()->create();
        $site = $this->builtSite($owner);
        $hero = $this->section($site, 'hero');

        $this->actingAs($owner)
            ->post(route('sections.regenerate', [$site, $hero]))
            ->assertRedirect();

        Queue::assertPushed(
            RegenerateSectionJob::class,
            fn (RegenerateSectionJob $job): bool => $job->section->id === $hero->id,
        );

        $this->assertSame(SiteStatus::Generating, $site->refresh()->status);
    }

    public function test_the_editor_shows_the_fields_and_the_latest_version(): void
    {
        $owner = User::factory()->create();
        $site = $this->builtSite($owner);
        $hero = $this->section($site, 'hero');

        $this->actingAs($owner)
            ->get(route('sections.edit', [$site, $hero]))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('sites/section')
                ->where('section.key', 'hero')
                ->where('section.version', 1)
                ->where('fields.0.path', 'headline')
                ->where('fields.0.value', 'Old headline'));
    }

    public function test_a_user_cannot_edit_someone_elses_section(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();
        $site = $this->builtSite($owner);
        $hero = $this->section($site, 'hero');

        $this->actingAs($intruder)
            ->get(route('sections.edit', [$site, $hero]))
            ->assertForbidden();

        $this->actingAs($intruder)
            ->patch(route('sections.update', [$site, $hero]), [
                'fields' => ['headline' => 'Hijacked'],
            ])
            ->assertForbidden();

        $this->actingAs($intruder)
            ->post(route('sections.regenerate', [$site, $hero]))
            ->assertForbidden();

        $this->assertSame('Old headline', $hero->refresh()->content['headline']);
    }

    /**
     * A built site with a confirmed fact and two sections.
     */
    private function builtSite(User $owner): Site
    {
        $site = Site::factory()->for($owner)->create([
            'name' => 'Blue Bottle Coffee',
            'city' => 'Amman',
            'status' => SiteStatus::Generated,
        ]);

        $site->facts()->create([
            'field' => 'business_name',
            'value' => 'Blue Bottle Coffee',
            'status' => FactStatus::Confirmed,
        ]);

        $site->facts()->create([
            'field' => 'phone',
            'value' => '079 123 4567',
            'status' => FactStatus::Confirmed,
        ]);

        $store = app(SectionStore::class);
        $store->save($site, 'hero', [
            'headline' => 'Old headline',
            'subheadline' => 'Old sub',
            'cta' => 'Visit',
        ]);
        $store->save($site, 'about', [
            'heading' => 'About',
            'body' => 'We roast.',
        ]);

        return $site;
    }

    private function section(Site $site, string $key): Section
    {
        return $site->sections()->where('key', $key)->firstOrFail();
    }
}
