<?php

namespace Tests\Feature;

use App\Enums\FactStatus;
use App\Enums\SiteStatus;
use App\Models\Site;
use App\Models\User;
use App\Services\Generation\GenerationProgress;
use App\Services\Generation\SectionStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublishedSiteTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_site_that_was_never_published_has_no_public_page(): void
    {
        $owner = User::factory()->create();
        $site = $this->builtSite($owner);

        // No slug yet, so the address does not resolve at all.
        $this->get('/s/blue-bottle-coffee')->assertNotFound();

        // A slug without a published date is still private.
        $site->update(['slug' => 'blue-bottle-coffee']);
        $this->get('/s/blue-bottle-coffee')->assertNotFound();
    }

    public function test_publishing_puts_the_page_on_a_public_link(): void
    {
        $owner = User::factory()->create();
        $site = $this->builtSite($owner);

        $this->actingAs($owner)
            ->post(route('sites.publish', $site))
            ->assertRedirect();

        $site->refresh();

        $this->assertSame(SiteStatus::Published, $site->status);
        $this->assertSame('blue-bottle-coffee', $site->slug);
        $this->assertNotNull($site->published_at);

        $this->get('/s/blue-bottle-coffee')
            ->assertOk()
            ->assertSee('Coffee, roasted in Amman')
            ->assertSee('We roast every morning.')
            ->assertSee('079 123 4567')
            ->assertSee('12 Rainbow Street')
            ->assertSee('data-reveal', false);
    }

    public function test_publishing_is_refused_until_the_site_has_pages(): void
    {
        $owner = User::factory()->create();
        $site = Site::factory()->for($owner)->create([
            'name' => 'Blue Bottle Coffee',
            'status' => SiteStatus::Ready,
        ]);

        $this->actingAs($owner)
            ->post(route('sites.publish', $site))
            ->assertRedirect();

        $this->assertNull($site->refresh()->slug);
        $this->assertNull($site->published_at);
        $this->assertSame(SiteStatus::Ready, $site->status);
    }

    public function test_publishing_is_refused_while_an_important_fact_is_unconfirmed(): void
    {
        $owner = User::factory()->create();
        $site = $this->builtSite($owner);

        $site->facts()->create([
            'field' => 'hours',
            'value' => 'Sat-Thu 9:00-18:00',
            'status' => FactStatus::Unverified,
        ]);

        $this->actingAs($owner)
            ->post(route('sites.publish', $site))
            ->assertRedirect();

        $this->assertNull($site->refresh()->slug);
        $this->assertSame(SiteStatus::Generated, $site->status);
    }

    public function test_a_published_page_only_shows_confirmed_facts(): void
    {
        $owner = User::factory()->create();
        $site = $this->builtSite($owner);

        $site->facts()->create([
            'field' => 'phone',
            'value' => '079 111 1111',
            'status' => FactStatus::Rejected,
        ]);

        $this->actingAs($owner)->post(route('sites.publish', $site));

        $this->get('/s/blue-bottle-coffee')
            ->assertOk()
            ->assertSee('079 123 4567')
            ->assertDontSee('079 111 1111');
    }

    public function test_the_public_page_reads_the_current_confirmed_facts(): void
    {
        $owner = User::factory()->create();
        $site = $this->builtSite($owner);

        $this->actingAs($owner)->post(route('sites.publish', $site));

        $phone = $site->facts()->where('field', 'phone')->firstOrFail();
        $phone->update(['value' => '079 999 9999', 'status' => FactStatus::Conflict]);

        $this->get('/s/blue-bottle-coffee')
            ->assertOk()
            ->assertDontSee('079 123 4567')
            ->assertDontSee('079 999 9999');
    }

    public function test_the_public_page_escapes_section_text(): void
    {
        $owner = User::factory()->create();
        $site = $this->builtSite($owner);

        app(SectionStore::class)->save($site, 'hero', [
            'headline' => '<script>alert(1)</script>',
            'subheadline' => 'Hello <b>there</b>',
            'cta' => 'Visit',
        ]);

        $this->actingAs($owner)->post(route('sites.publish', $site));

        $this->get('/s/blue-bottle-coffee')
            ->assertOk()
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
    }

    public function test_editing_a_published_section_changes_the_public_page(): void
    {
        $owner = User::factory()->create();
        $site = $this->builtSite($owner);
        $hero = $site->sections()->where('key', 'hero')->firstOrFail();

        $this->actingAs($owner)->post(route('sites.publish', $site));

        $this->actingAs($owner)
            ->patch(route('sections.update', [$site, $hero]), [
                'fields' => [
                    'headline' => 'Now open until late',
                    'subheadline' => 'Coffee, roasted in Amman',
                    'cta' => 'Visit',
                ],
            ])
            ->assertRedirect();

        $this->get('/s/blue-bottle-coffee')
            ->assertOk()
            ->assertSee('Now open until late');

        // Editing does not take the page down.
        $this->assertSame(SiteStatus::Published, $site->refresh()->status);
    }

    public function test_unpublishing_takes_the_page_down_and_keeps_the_link(): void
    {
        $owner = User::factory()->create();
        $site = $this->builtSite($owner);

        $this->actingAs($owner)->post(route('sites.publish', $site));

        $this->actingAs($owner)
            ->post(route('sites.unpublish', $site))
            ->assertRedirect();

        $site->refresh();

        $this->assertSame(SiteStatus::Generated, $site->status);
        $this->assertNull($site->published_at);
        $this->assertSame('blue-bottle-coffee', $site->slug);

        $this->get('/s/blue-bottle-coffee')->assertNotFound();

        // Publishing again reuses the same address.
        $this->actingAs($owner)->post(route('sites.publish', $site));
        $this->assertSame('blue-bottle-coffee', $site->refresh()->slug);
        $this->get('/s/blue-bottle-coffee')->assertOk();
    }

    public function test_two_sites_with_the_same_name_get_different_links(): void
    {
        $owner = User::factory()->create();
        $first = $this->builtSite($owner);
        $second = $this->builtSite($owner);

        $this->actingAs($owner)->post(route('sites.publish', $first));
        $this->actingAs($owner)->post(route('sites.publish', $second));

        $this->assertSame('blue-bottle-coffee', $first->refresh()->slug);
        $this->assertSame('blue-bottle-coffee-2', $second->refresh()->slug);
        $this->get('/s/blue-bottle-coffee-2')->assertOk();
    }

    public function test_a_finished_rewrite_keeps_a_published_site_published(): void
    {
        $owner = User::factory()->create();
        $site = $this->builtSite($owner);

        $this->actingAs($owner)->post(route('sites.publish', $site));

        $site->refresh()->update(['status' => SiteStatus::Generating]);

        app(GenerationProgress::class)->finish($site);

        $this->assertSame(SiteStatus::Published, $site->refresh()->status);
    }

    public function test_a_user_cannot_publish_someone_elses_site(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();
        $site = $this->builtSite($owner);

        $this->actingAs($intruder)
            ->post(route('sites.publish', $site))
            ->assertForbidden();

        $this->assertNull($site->refresh()->slug);
        $this->get('/s/blue-bottle-coffee')->assertNotFound();
    }

    public function test_the_owner_page_links_to_the_public_page(): void
    {
        $owner = User::factory()->create();
        $site = $this->builtSite($owner);

        $this->actingAs($owner)->post(route('sites.publish', $site));

        $this->actingAs($owner)
            ->get(route('sites.show', $site))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('published_url', url('/s/blue-bottle-coffee')));
    }

    /**
     * A built site with the facts a site needs and three sections.
     */
    private function builtSite(User $owner): Site
    {
        $site = Site::factory()->for($owner)->create([
            'name' => 'Blue Bottle Coffee',
            'city' => 'Amman',
            'status' => SiteStatus::Generated,
            'generated_at' => now(),
        ]);

        $facts = [
            ['business_name', 'Blue Bottle Coffee'],
            ['phone', '079 123 4567'],
            ['email', 'hello@bluebottle.example'],
            ['address', '12 Rainbow Street'],
            ['city', 'Amman'],
            ['hours', 'Sat-Thu 9:00-18:00'],
        ];

        foreach ($facts as [$field, $value]) {
            $site->facts()->create([
                'field' => $field,
                'value' => $value,
                'status' => FactStatus::Confirmed,
            ]);
        }

        $store = app(SectionStore::class);
        $store->save($site, 'hero', [
            'headline' => 'Coffee, roasted in Amman',
            'subheadline' => 'A small roastery on Rainbow Street.',
            'cta' => 'Come in',
        ]);
        $store->save($site, 'about', [
            'heading' => 'About us',
            'body' => 'We roast every morning.',
        ]);
        $store->save($site, 'contact', [
            'heading' => 'Contact',
            'intro' => 'Drop by.',
        ]);

        return $site;
    }
}
