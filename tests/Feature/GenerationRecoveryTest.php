<?php

namespace Tests\Feature;

use App\Enums\FactStatus;
use App\Enums\SiteStatus;
use App\Jobs\GenerateSiteJob;
use App\Models\Site;
use App\Models\User;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\TestCase;

class GenerationRecoveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_build_that_cannot_be_queued_returns_the_site_to_ready(): void
    {
        config(['services.gemini.key' => 'test-key']);

        $owner = User::factory()->create();
        $site = $this->buildableSite($owner);

        $this->mock(Dispatcher::class, function ($mock): void {
            $mock->shouldReceive('dispatch')->andThrow(new RuntimeException('The queue is down.'));
        });

        $this->actingAs($owner)
            ->post(route('sites.generate', $site))
            ->assertRedirect();

        $site->refresh();

        $this->assertSame(SiteStatus::Ready, $site->status);
        $this->assertNotNull($site->generation_error);
        $this->assertStringContainsString('could not start', (string) $site->generation_error);
        $this->assertSame(0, $site->sections()->count());
    }

    public function test_a_build_that_dies_is_reset_to_ready_when_the_page_is_opened(): void
    {
        $owner = User::factory()->create();
        $site = $this->buildableSite($owner);

        // Pretend the build started half an hour ago and its worker vanished.
        DB::table('sites')
            ->where('id', $site->id)
            ->update([
                'status' => SiteStatus::Generating->value,
                'updated_at' => now()->subMinutes(30),
            ]);

        $this->actingAs($owner)
            ->get(route('sites.show', $site))
            ->assertOk();

        $site->refresh();

        $this->assertSame(SiteStatus::Ready, $site->status);
        $this->assertStringContainsString('stopped', (string) $site->generation_error);
    }

    public function test_a_build_that_is_still_running_is_left_alone(): void
    {
        $owner = User::factory()->create();
        $site = $this->buildableSite($owner);

        $site->update(['status' => SiteStatus::Generating]);

        $this->actingAs($owner)
            ->get(route('sites.show', $site))
            ->assertOk();

        $site->refresh();

        $this->assertSame(SiteStatus::Generating, $site->status);
        $this->assertNull($site->generation_error);
    }

    public function test_a_stalled_build_can_be_started_again_from_the_page(): void
    {
        config(['services.gemini.key' => 'test-key']);
        Queue::fake();

        $owner = User::factory()->create();
        $site = $this->buildableSite($owner);

        DB::table('sites')
            ->where('id', $site->id)
            ->update([
                'status' => SiteStatus::Generating->value,
                'updated_at' => now()->subMinutes(30),
            ]);

        $this->actingAs($owner)
            ->post(route('sites.generate', $site))
            ->assertRedirect();

        // The retry was accepted, so the site is generating again.
        $this->assertSame(SiteStatus::Generating, $site->refresh()->status);
        $this->assertNull($site->generation_error);
        Queue::assertPushed(GenerateSiteJob::class);
    }

    /**
     * A site with one confirmed fact: past the review gate, ready to build.
     */
    private function buildableSite(User $owner): Site
    {
        $site = Site::factory()->for($owner)->create(['status' => SiteStatus::Ready]);

        $site->facts()->create([
            'field' => 'phone',
            'value' => '079 123 4567',
            'status' => FactStatus::Confirmed,
        ]);

        return $site;
    }
}
