<?php

namespace Tests\Feature;

use App\Enums\FactStatus;
use App\Enums\QuestionStatus;
use App\Enums\SiteStatus;
use App\Enums\SourceType;
use App\Models\Fact;
use App\Models\Site;
use App\Models\Source;
use App\Models\User;
use App\Services\Facts\FactResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class FactReviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_same_phone_number_in_two_formats_is_one_fact_with_two_sources(): void
    {
        $site = Site::factory()->create();
        $website = $this->source($site, SourceType::Link);
        $notes = $this->source($site, SourceType::User);

        $this->fact($site, 'phone', '+962 79 123 4567', FactStatus::Unverified, $website);
        $this->fact($site, 'phone', '079 123 4567', FactStatus::Confirmed, $notes);

        app(FactResolver::class)->resolve($site);

        $phones = $site->facts()->where('field', 'phone')->get();

        $this->assertCount(1, $phones);
        $this->assertSame('+962791234567', $phones->first()?->normalized);
        $this->assertSame(FactStatus::Confirmed, $phones->first()?->status);
        $this->assertCount(2, $phones->first()?->sources);
        $this->assertSame(0, $this->openQuestions($site, 'phone'));
    }

    public function test_two_different_phone_numbers_become_a_conflict_with_a_question(): void
    {
        $site = Site::factory()->create();
        $website = $this->source($site, SourceType::Link);
        $notes = $this->source($site, SourceType::User);

        $this->fact($site, 'phone', '079 123 4567', FactStatus::Unverified, $website);
        $this->fact($site, 'phone', '078 999 0000', FactStatus::Confirmed, $notes);

        app(FactResolver::class)->resolve($site);

        $this->assertSame(2, $site->facts()->where('field', 'phone')->where('status', FactStatus::Conflict->value)->count());
        $this->assertSame(1, $this->openQuestions($site, 'phone'));
        $this->assertSame(SiteStatus::NeedsInput, $site->refresh()->status);
    }

    public function test_choosing_one_value_rejects_the_other_and_answers_the_question(): void
    {
        $owner = User::factory()->create();
        $site = Site::factory()->for($owner)->create();
        $website = $this->source($site, SourceType::Link);
        $notes = $this->source($site, SourceType::User);

        $chosen = $this->fact($site, 'phone', '079 123 4567', FactStatus::Unverified, $website);
        $other = $this->fact($site, 'phone', '078 999 0000', FactStatus::Confirmed, $notes);

        app(FactResolver::class)->resolve($site);

        $this->actingAs($owner)
            ->patch(route('sites.facts.update', [$site, $chosen]), ['status' => 'confirmed'])
            ->assertRedirect();

        $this->assertSame(FactStatus::Confirmed, $chosen->refresh()->status);
        $this->assertSame(FactStatus::Rejected, $other->refresh()->status);

        $question = $site->questions()->where('field', 'phone')->firstOrFail();

        $this->assertSame(QuestionStatus::Answered, $question->status);
        $this->assertSame('079 123 4567', $question->answer);
        $this->assertSame(SiteStatus::Draft, $site->refresh()->status);
    }

    public function test_a_repeated_value_inside_a_conflict_still_keeps_both_sources(): void
    {
        $site = Site::factory()->create();
        $website = $this->source($site, SourceType::Link);
        $notes = $this->source($site, SourceType::User);

        $this->fact($site, 'phone', '079 123 4567', FactStatus::Unverified, $website);
        $this->fact($site, 'phone', '+962 79 123 4567', FactStatus::Unverified, $notes);
        $this->fact($site, 'phone', '078 999 0000', FactStatus::Unverified, $website);

        app(FactResolver::class)->resolve($site);

        $phones = $site->facts()->where('field', 'phone')->orderBy('id')->get();

        // The two matching numbers become one row, the third stays separate.
        $this->assertCount(2, $phones);
        $this->assertSame(FactStatus::Conflict, $phones[0]->status);
        $this->assertSame('+962791234567', $phones[0]->normalized);
        $this->assertCount(2, $phones[0]->sources);
        $this->assertCount(1, $phones[1]->sources);
    }

    public function test_services_are_not_treated_as_a_conflict(): void
    {
        $site = Site::factory()->create();
        $website = $this->source($site, SourceType::Link);

        $this->fact($site, 'service', 'Espresso drinks', FactStatus::Unverified, $website);
        $this->fact($site, 'service', 'Brewing classes', FactStatus::Unverified, $website);

        app(FactResolver::class)->resolve($site);

        $this->assertSame(2, $site->facts()->where('field', 'service')->count());
        $this->assertSame(0, $site->facts()->where('status', FactStatus::Conflict->value)->count());
        $this->assertSame(0, $this->openQuestions($site, 'service'));
    }

    public function test_the_review_page_shows_facts_sources_and_blockers(): void
    {
        $owner = User::factory()->create();
        $site = Site::factory()->for($owner)->create();
        $website = $this->source($site, SourceType::Link, 'Our website');

        $this->fact($site, 'phone', '079 123 4567', FactStatus::Unverified, $website);

        app(FactResolver::class)->resolve($site);

        $this->actingAs($owner)
            ->get(route('sites.review', $site))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('sites/review')
                ->where('summary.unverified', 1)
                ->where('gate.ready', false)
                ->where('fields.1.field', 'phone')
                ->where('fields.1.facts.0.value', '079 123 4567')
                ->where('fields.1.facts.0.sources.0.label', 'Our website'));
    }

    public function test_a_site_cannot_be_confirmed_while_a_required_fact_is_unchecked(): void
    {
        $owner = User::factory()->create();
        $site = Site::factory()->for($owner)->create();
        $website = $this->source($site, SourceType::Link, 'Our website');
        $phone = $this->fact($site, 'phone', '079 123 4567', FactStatus::Unverified, $website);

        $this->actingAs($owner)
            ->post(route('sites.review.complete', $site))
            ->assertRedirect();

        $this->assertSame(SiteStatus::Draft, $site->refresh()->status);

        $this->actingAs($owner)
            ->patch(route('sites.facts.update', [$site, $phone]), ['status' => 'confirmed'])
            ->assertRedirect();

        $this->actingAs($owner)
            ->post(route('sites.review.complete', $site))
            ->assertRedirect(route('sites.show', $site));

        $this->assertSame(SiteStatus::Ready, $site->refresh()->status);
    }

    public function test_typing_your_own_value_confirms_it_and_replaces_the_others(): void
    {
        $owner = User::factory()->create();
        $site = Site::factory()->for($owner)->create();
        $website = $this->source($site, SourceType::Link);

        $found = $this->fact($site, 'email', 'hello@old.example', FactStatus::Unverified, $website);

        $this->actingAs($owner)
            ->post(route('sites.facts.store', $site), [
                'field' => 'email',
                'value' => 'hello@bluebottle.example',
            ])
            ->assertRedirect();

        $this->assertSame(FactStatus::Rejected, $found->refresh()->status);
        $this->assertDatabaseHas('facts', [
            'site_id' => $site->id,
            'field' => 'email',
            'value' => 'hello@bluebottle.example',
            'status' => FactStatus::Confirmed->value,
        ]);
    }

    public function test_a_user_cannot_review_someone_elses_site(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();
        $site = Site::factory()->for($owner)->create();
        $fact = $this->fact($site, 'phone', '079 123 4567', FactStatus::Unverified);

        $this->actingAs($intruder)
            ->get(route('sites.review', $site))
            ->assertForbidden();

        $this->actingAs($intruder)
            ->patch(route('sites.facts.update', [$site, $fact]), ['status' => 'confirmed'])
            ->assertForbidden();

        $this->assertSame(FactStatus::Unverified, $fact->refresh()->status);
    }

    private function source(Site $site, SourceType $type, ?string $label = null): Source
    {
        return Source::factory()->for($site)->create([
            'type' => $type,
            'label' => $label,
        ]);
    }

    private function fact(
        Site $site,
        string $field,
        string $value,
        FactStatus $status,
        ?Source $source = null,
    ): Fact {
        return $site->facts()->create([
            'field' => $field,
            'value' => $value,
            'status' => $status,
            'source_id' => $source?->id,
        ]);
    }

    private function openQuestions(Site $site, string $field): int
    {
        return $site->questions()
            ->where('field', $field)
            ->where('status', QuestionStatus::Open->value)
            ->count();
    }
}
