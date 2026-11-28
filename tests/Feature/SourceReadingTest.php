<?php

namespace Tests\Feature;

use App\Enums\FactStatus;
use App\Enums\FetchStatus;
use App\Enums\SourceType;
use App\Jobs\ExtractFactsJob;
use App\Jobs\ReadSourcesJob;
use App\Jobs\ResearchSiteJob;
use App\Models\Site;
use App\Models\Source;
use App\Models\User;
use App\Services\Ai\FactExtractor;
use App\Services\Facts\FactResolver;
use App\Services\Research\WebSearchService;
use App\Services\Sources\SourceReader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SourceReadingTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_text_file_is_read_into_raw_text(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('sites/1/sources/notes.txt', 'We roast on Tuesdays.');

        $site = Site::factory()->create();
        $source = Source::factory()->for($site)->create([
            'type' => SourceType::File,
            'path' => 'sites/1/sources/notes.txt',
            'mime_type' => 'text/plain',
        ]);

        (new ReadSourcesJob($site))->handle(app(SourceReader::class));

        $source->refresh();

        $this->assertSame(FetchStatus::Ok, $source->fetch_status);
        $this->assertStringContainsString('We roast on Tuesdays.', (string) $source->raw_text);
        $this->assertNull($source->fail_reason);
    }

    public function test_links_to_private_addresses_are_refused(): void
    {
        $site = Site::factory()->create();
        $source = Source::factory()->for($site)->create([
            'type' => SourceType::Link,
            'url' => 'http://127.0.0.1/admin',
        ]);

        (new ReadSourcesJob($site))->handle(app(SourceReader::class));

        $source->refresh();

        $this->assertSame(FetchStatus::Failed, $source->fetch_status);
        $this->assertStringContainsString('private or internal', (string) $source->fail_reason);
    }

    public function test_a_redirect_to_a_metadata_address_is_refused(): void
    {
        Http::fake([
            '*93.184.216.34*' => Http::response('', 302, [
                'Location' => 'http://169.254.169.254/latest/meta-data/',
            ]),
        ]);

        $site = Site::factory()->create();
        $source = Source::factory()->for($site)->create([
            'type' => SourceType::Link,
            'url' => 'https://93.184.216.34/menu',
        ]);

        (new ReadSourcesJob($site))->handle(app(SourceReader::class));

        $source->refresh();

        $this->assertSame(FetchStatus::Failed, $source->fetch_status);
        $this->assertStringContainsString('private or internal', (string) $source->fail_reason);
    }

    public function test_a_login_wall_is_recorded_as_blocked(): void
    {
        Http::fake(['*93.184.216.34*' => Http::response('no', 403)]);

        $site = Site::factory()->create();
        $source = Source::factory()->for($site)->create([
            'type' => SourceType::Link,
            'url' => 'https://93.184.216.34/menu',
        ]);

        (new ReadSourcesJob($site))->handle(app(SourceReader::class));

        $source->refresh();

        $this->assertSame(FetchStatus::Blocked, $source->fetch_status);
        $this->assertStringContainsString('log in or blocks readers', (string) $source->fail_reason);
    }

    public function test_a_normal_page_is_read_and_scripts_are_stripped(): void
    {
        $html = <<<'HTML'
        <html><head><title>Blue Bottle</title><script>alert(1)</script></head>
        <body><h1>Blue Bottle Coffee</h1>
        <p>We are a small roastery in Jabal Amman. We roast every Tuesday and sell beans by the bag.
        Our bar is open Saturday to Thursday from nine in the morning until six in the evening.
        Call us on 079 123 4567 or write to hello@bluebottle.example for wholesale prices.
        We also run a short brewing class on the first Saturday of every month.</p></body></html>
        HTML;

        Http::fake([
            '*93.184.216.34*' => Http::response($html, 200, ['Content-Type' => 'text/html; charset=UTF-8']),
        ]);

        $site = Site::factory()->create();
        $source = Source::factory()->for($site)->create([
            'type' => SourceType::Link,
            'url' => 'https://93.184.216.34/about',
        ]);

        (new ReadSourcesJob($site))->handle(app(SourceReader::class));

        $source->refresh();

        $this->assertSame(FetchStatus::Ok, $source->fetch_status);
        $this->assertStringContainsString('We roast every Tuesday', (string) $source->raw_text);
        $this->assertStringNotContainsString('alert(1)', (string) $source->raw_text);
    }

    public function test_the_read_button_queues_the_pipeline(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        $site = Site::factory()->for($user)->create();
        $source = Source::factory()->for($site)->create([
            'type' => SourceType::Link,
            'url' => 'https://93.184.216.34/',
        ]);

        $this->actingAs($user)
            ->post(route('sites.read', $site))
            ->assertRedirect();

        Queue::assertPushed(ReadSourcesJob::class);

        $this->assertSame(FetchStatus::Pending, $source->refresh()->fetch_status);
    }

    public function test_a_user_cannot_start_reading_someone_elses_site(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();
        $site = Site::factory()->for($owner)->create();

        $this->actingAs($intruder)
            ->post(route('sites.read', $site))
            ->assertForbidden();
    }

    public function test_a_user_note_confirms_the_same_fact_found_in_a_link(): void
    {
        config(['services.gemini.key' => 'test-key']);

        Http::fake([
            '*generativelanguage.googleapis.com*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [['text' => json_encode([
                        'facts' => [
                            ['field' => 'phone', 'value' => '079 123 4567', 'note' => 'Call 079 123 4567'],
                            ['field' => 'invented_field', 'value' => 'nope'],
                        ],
                    ])]]],
                ]],
            ], 200),
        ]);

        $site = Site::factory()->create();
        $note = Source::factory()->for($site)->create([
            'type' => SourceType::User,
            'raw_text' => 'Call 079 123 4567.',
            'fetch_status' => FetchStatus::Ok,
        ]);
        $link = Source::factory()->for($site)->create([
            'type' => SourceType::Link,
            'url' => 'https://93.184.216.34/',
            'raw_text' => 'Call 079 123 4567.',
            'fetch_status' => FetchStatus::Ok,
        ]);

        (new ExtractFactsJob($site))->handle(app(FactExtractor::class), app(FactResolver::class));

        // Phase 4 merges the two rows: same number, two sources, and the
        // owner's own note makes it confirmed.
        $phone = $site->facts()->where('field', 'phone')->firstOrFail();

        $this->assertSame(FactStatus::Confirmed, $phone->status);
        $this->assertSame(
            [$note->id, $link->id],
            $phone->sources()->orderBy('sources.id')->pluck('sources.id')->all(),
        );
        $this->assertDatabaseMissing('facts', ['field' => 'invented_field']);
    }

    public function test_missing_api_key_marks_web_research_failed_with_a_plain_reason(): void
    {
        config(['services.gemini.key' => null]);

        $site = Site::factory()->create();

        (new ResearchSiteJob($site))->handle(app(WebSearchService::class));

        $source = $site->sources()->where('type', SourceType::Search->value)->firstOrFail();

        $this->assertSame(FetchStatus::Failed, $source->fetch_status);
        $this->assertStringContainsString('GEMINI_API_KEY', (string) $source->fail_reason);
    }
}
