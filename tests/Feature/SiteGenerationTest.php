<?php

namespace Tests\Feature;

use App\Enums\FactStatus;
use App\Enums\SectionStatus;
use App\Enums\SiteStatus;
use App\Enums\SourceType;
use App\Jobs\GenerateSiteJob;
use App\Models\Fact;
use App\Models\Site;
use App\Models\Source;
use App\Models\User;
use App\Services\Generation\FactGuard;
use App\Services\Generation\SiteGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SiteGenerationTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_site_is_written_from_confirmed_facts_only(): void
    {
        config(['services.gemini.key' => 'test-key']);

        $site = $this->siteWithFacts();
        $site->facts()->create([
            'field' => 'price',
            'value' => 'Secret 999 JD offer',
            'status' => FactStatus::Unverified,
        ]);
        $this->fakeAi($this->draft());

        $written = app(SiteGenerator::class)->generate($site);

        $this->assertSame(4, $written);
        $this->assertSame(SiteStatus::Generated, $site->refresh()->status);
        $this->assertNotNull($site->generated_at);

        $contact = $site->sections()->where('key', 'contact')->firstOrFail();
        $details = $contact->content['details'] ?? [];

        $this->assertSame('079 123 4567', $details['phone'] ?? null);
        $this->assertSame('12 Rainbow Street, Jabal Amman', $details['address'] ?? null);
        $this->assertSame('hello@bluebottle.example', $details['email'] ?? null);

        // Unconfirmed facts are not even sent to the AI.
        Http::assertSent(function ($request): bool {
            $body = $request->body();

            return str_contains($body, '079 123 4567')
                && ! str_contains($body, 'Secret 999 JD');
        });

        $hero = $site->sections()->where('key', 'hero')->firstOrFail();
        $this->assertSame('Fresh coffee, roasted weekly', $hero->content['headline'] ?? null);
        $this->assertSame(SectionStatus::Draft, $hero->status);

        foreach ($site->sections as $section) {
            $this->assertSame(1, $section->versions()->count());
        }
    }

    public function test_the_fact_guard_removes_invented_details_and_claims(): void
    {
        config(['services.gemini.key' => 'test-key']);

        $site = $this->siteWithFacts();
        $this->fakeAi($this->draft([
            'hero' => [
                'headline' => 'The best coffee in Amman',
                'subheadline' => 'Roasted here every Tuesday.',
                'cta' => 'Visit us',
            ],
            'about' => [
                'heading' => 'About us',
                'body' => "We roast every Tuesday.\n\nCall us on 078 000 1111 for a chat. Coffee from 5 JD a bag. Email fake@example.com.",
            ],
            'contact' => [
                'heading' => 'Contact',
                'intro' => 'Award-winning service, five years running.',
            ],
        ]));

        app(SiteGenerator::class)->generate($site);

        $hero = $site->sections()->where('key', 'hero')->firstOrFail();
        // The claim is stripped, so the headline falls back to the real name.
        $this->assertSame($site->name, $hero->content['headline'] ?? null);
        $this->assertSame(SectionStatus::NeedsAttention, $hero->status);
        $this->assertCount(1, $hero->guard_notes ?? []);

        $about = $site->sections()->where('key', 'about')->firstOrFail();
        $body = (string) ($about->content['body'] ?? '');

        $this->assertStringContainsString('We roast every Tuesday.', $body);
        $this->assertStringNotContainsString('078 000 1111', $body);
        $this->assertStringNotContainsString('5 JD', $body);
        $this->assertStringNotContainsString('fake@example.com', $body);
        $this->assertCount(3, $about->guard_notes ?? []);

        $contact = $site->sections()->where('key', 'contact')->firstOrFail();
        $this->assertSame('', $contact->content['intro'] ?? null);
        $this->assertCount(1, $contact->guard_notes ?? []);
    }

    public function test_the_guard_keeps_details_that_are_confirmed(): void
    {
        $site = $this->siteWithFacts();
        $facts = $site->facts()->where('status', FactStatus::Confirmed->value)->get();
        $guard = app(FactGuard::class);

        $kept = $guard->check(
            'Call us on 079 123 4567 to ask about wholesale.',
            $facts,
        );

        $this->assertSame('Call us on 079 123 4567 to ask about wholesale.', $kept->text);
        $this->assertSame([], $kept->removed);

        $removed = $guard->check('Call us on 077 000 0000 instead.', $facts);

        $this->assertSame('', $removed->text);
        $this->assertStringContainsString('phone number', $removed->removed[0]['reason']);
    }

    public function test_a_price_and_a_year_are_only_kept_when_confirmed(): void
    {
        $site = $this->siteWithFacts();
        $site->facts()->create([
            'field' => 'price',
            'value' => 'Beans from 8 JD a bag',
            'status' => FactStatus::Confirmed,
        ]);
        $site->facts()->create([
            'field' => 'year_founded',
            'value' => '2014',
            'status' => FactStatus::Confirmed,
        ]);

        $facts = $site->facts()->where('status', FactStatus::Confirmed->value)->get();
        $guard = app(FactGuard::class);

        $this->assertSame('Beans from 8 JD a bag.', $guard->check('Beans from 8 JD a bag.', $facts)->text);
        $this->assertSame('', $guard->check('Beans from 12 JD a bag.', $facts)->text);
        $this->assertSame('Roasting since 2014.', $guard->check('Roasting since 2014.', $facts)->text);
        $this->assertSame('', $guard->check('Roasting since 2009.', $facts)->text);
    }

    public function test_each_price_in_a_sentence_must_match_a_confirmed_price_fact(): void
    {
        $site = $this->siteWithFacts();
        $site->facts()->create([
            'field' => 'price',
            'value' => '2 JD',
            'status' => FactStatus::Confirmed,
        ]);

        $facts = $site->facts()->where('status', FactStatus::Confirmed->value)->get();
        $guard = app(FactGuard::class);

        $this->assertSame('Espresso from 2 JD.', $guard->check('Espresso from 2 JD.', $facts)->text);
        // 12 contains the digit 2, but that is not the confirmed price.
        $this->assertSame('', $guard->check('Coffee from 12 JD a bag.', $facts)->text);

        $site->facts()->create([
            'field' => 'price',
            'value' => 'Beans from 12 JD',
            'status' => FactStatus::Confirmed,
        ]);

        $facts = $site->facts()->where('status', FactStatus::Confirmed->value)->get();

        $this->assertSame(
            'Espresso 2 JD, beans 12 JD.',
            $guard->check('Espresso 2 JD, beans 12 JD.', $facts)->text,
        );
        // One confirmed price does not license every price in the sentence.
        $this->assertSame('', $guard->check('Espresso 2 JD, beans 15 JD.', $facts)->text);
    }

    public function test_building_is_refused_while_a_fact_is_still_unchecked(): void
    {
        $owner = User::factory()->create();
        $site = Site::factory()->for($owner)->create(['status' => SiteStatus::Ready]);
        $site->facts()->create([
            'field' => 'phone',
            'value' => '079 123 4567',
            'status' => FactStatus::Unverified,
        ]);

        $this->actingAs($owner)
            ->post(route('sites.generate', $site))
            ->assertRedirect();

        $this->assertSame(SiteStatus::Ready, $site->refresh()->status);
        $this->assertSame(0, $site->sections()->count());
        $this->assertNull($site->generation_error);
    }

    public function test_a_failed_generation_leaves_the_site_ready_with_a_plain_reason(): void
    {
        config(['services.gemini.key' => 'test-key']);

        Http::fake([
            '*generativelanguage.googleapis.com*' => Http::response(['error' => 'boom'], 500),
        ]);

        $site = $this->siteWithFacts();
        $site->update(['status' => SiteStatus::Generating]);

        (new GenerateSiteJob($site))->handle(app(SiteGenerator::class));

        $site->refresh();

        $this->assertSame(SiteStatus::Ready, $site->status);
        $this->assertNotNull($site->generation_error);
        $this->assertStringContainsString('HTTP 500', (string) $site->generation_error);
        $this->assertSame(0, $site->sections()->count());
    }

    public function test_building_twice_keeps_one_set_of_sections_and_a_new_version(): void
    {
        config(['services.gemini.key' => 'test-key']);

        $site = $this->siteWithFacts();
        $this->fakeAi($this->draft());

        app(SiteGenerator::class)->generate($site);
        app(SiteGenerator::class)->generate($site);

        $this->assertSame(4, $site->sections()->count());

        foreach ($site->sections as $section) {
            $this->assertSame(2, $section->versions()->count());
        }
    }

    public function test_a_user_cannot_build_someone_elses_site(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();
        $site = Site::factory()->for($owner)->create(['status' => SiteStatus::Ready]);

        $this->actingAs($intruder)
            ->post(route('sites.generate', $site))
            ->assertForbidden();

        $this->assertSame(SiteStatus::Ready, $site->refresh()->status);
    }

    public function test_the_review_screen_starts_the_build_and_the_page_shows_sections(): void
    {
        config(['services.gemini.key' => 'test-key']);

        $owner = User::factory()->create();
        $site = $this->siteWithFacts($owner);
        $this->fakeAi($this->draft());

        $this->actingAs($owner)
            ->post(route('sites.review.complete', $site))
            ->assertRedirect(route('sites.show', $site));

        $this->assertSame(SiteStatus::Generated, $site->refresh()->status);
        $this->assertSame(4, $site->sections()->count());

        $this->actingAs($owner)
            ->get(route('sites.show', $site))
            ->assertOk();
    }

    /**
     * A site whose facts are all confirmed and which can be built.
     */
    private function siteWithFacts(?User $owner = null): Site
    {
        $site = Site::factory()->for($owner ?? User::factory())->create([
            'name' => 'Blue Bottle Coffee',
            'city' => 'Amman',
            'status' => SiteStatus::Ready,
        ]);

        $website = Source::factory()->for($site)->create([
            'type' => SourceType::Link,
            'url' => 'https://93.184.216.34/',
        ]);

        $this->fact($site, 'business_name', 'Blue Bottle Coffee', $website);
        $this->fact($site, 'phone', '079 123 4567', $website);
        $this->fact($site, 'email', 'hello@bluebottle.example', $website);
        $this->fact($site, 'address', '12 Rainbow Street, Jabal Amman', $website);
        $this->fact($site, 'service', 'Wholesale beans', $website);

        return $site;
    }

    private function fact(
        Site $site,
        string $field,
        string $value,
        ?Source $source = null,
        FactStatus $status = FactStatus::Confirmed,
    ): Fact {
        return $site->facts()->create([
            'field' => $field,
            'value' => $value,
            'status' => $status,
            'source_id' => $source?->id,
        ]);
    }

    /**
     * @param  array<string, mixed>|null  $overrides
     * @return array<string, mixed>
     */
    private function draft(?array $overrides = null): array
    {
        $draft = [
            'hero' => [
                'headline' => 'Fresh coffee, roasted weekly',
                'subheadline' => 'A small roastery in Jabal Amman.',
                'cta' => 'Visit us',
            ],
            'about' => [
                'heading' => 'About us',
                'body' => "We roast every Tuesday.\n\nWholesale beans are our trade.",
            ],
            'services' => [
                'heading' => 'What we do',
                'items' => [
                    ['title' => 'Wholesale beans', 'description' => 'Beans by the bag, roasted to order.'],
                ],
            ],
            'contact' => [
                'heading' => 'Contact',
                'intro' => 'Drop by or send us a note.',
            ],
        ];

        return $overrides === null ? $draft : array_replace_recursive($draft, $overrides);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function fakeAi(array $payload): void
    {
        Http::fake([
            '*generativelanguage.googleapis.com*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [['text' => json_encode($payload)]]],
                ]],
            ], 200),
        ]);
    }
}
