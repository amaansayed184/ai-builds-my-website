<?php

namespace Tests\Feature;

use App\Enums\FetchStatus;
use App\Enums\SourceType;
use App\Jobs\ReadSourcesJob;
use App\Models\Site;
use App\Models\Source;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class ReadingRecoveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_failed_job_marks_its_sources_failed_with_a_plain_reason(): void
    {
        $site = Site::factory()->create();

        $read = Source::factory()->for($site)->create([
            'type' => SourceType::User,
            'raw_text' => 'Call 079 123 4567.',
            'fetch_status' => FetchStatus::Ok,
        ]);

        $waiting = Source::factory()->for($site)->create([
            'type' => SourceType::Link,
            'url' => 'https://93.184.216.34/menu',
            'fetch_status' => FetchStatus::Pending,
        ]);

        (new ReadSourcesJob($site))->failed(new RuntimeException('The worker was killed.'));

        $waiting->refresh();

        $this->assertSame(FetchStatus::Failed, $waiting->fetch_status);
        $this->assertStringContainsString('Try again', (string) $waiting->fail_reason);
        $this->assertNotNull($waiting->fetched_at);

        // Work that had already finished is left alone.
        $this->assertSame(FetchStatus::Ok, $read->refresh()->fetch_status);
    }

    public function test_a_read_that_never_finishes_is_marked_failed_when_the_page_opens(): void
    {
        $user = User::factory()->create();
        $site = Site::factory()->for($user)->create();

        $source = Source::factory()->for($site)->create([
            'type' => SourceType::Link,
            'url' => 'https://93.184.216.34/menu',
            'fetch_status' => FetchStatus::Pending,
        ]);

        // Pretend the job was queued half an hour ago and never came back.
        DB::table('sources')
            ->where('id', $source->id)
            ->update(['updated_at' => now()->subMinutes(30)]);

        $this->actingAs($user)
            ->get(route('sites.show', $site))
            ->assertOk();

        $source->refresh();

        $this->assertSame(FetchStatus::Failed, $source->fetch_status);
        $this->assertStringContainsString('Reading stopped', (string) $source->fail_reason);
    }

    public function test_a_read_that_is_still_running_is_left_alone(): void
    {
        $user = User::factory()->create();
        $site = Site::factory()->for($user)->create();

        $source = Source::factory()->for($site)->create([
            'type' => SourceType::Link,
            'url' => 'https://93.184.216.34/menu',
            'fetch_status' => FetchStatus::Pending,
        ]);

        $this->actingAs($user)
            ->get(route('sites.show', $site))
            ->assertOk();

        $this->assertSame(FetchStatus::Pending, $source->refresh()->fetch_status);
    }
}
