<?php

namespace Tests\Feature;

use App\Enums\FactStatus;
use App\Enums\SiteStatus;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * One pass through the whole product with a faked Gemini: intake, fact
 * extraction, a conflict the owner settles, generation, publishing and the
 * public page. Nothing here touches the network.
 */
class EndToEndTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_business_goes_from_intake_to_a_public_page(): void
    {
        config(['services.gemini.key' => 'test-key']);
        $this->fakeGemini();

        $owner = User::factory()->create();

        // 1. Intake: a name, a city and the owner's own notes.
        $this->actingAs($owner)
            ->post(route('sites.store'), [
                'name' => 'Blue Bottle Coffee',
                'city' => 'Amman',
                'notes' => 'Blue Bottle Coffee, 12 Rainbow Street, Jabal Amman. '
                    .'Phone 079 123 4567 or 078 765 4321. Open Saturday to Thursday, 8am to 6pm.',
            ])
            ->assertRedirect();

        $site = Site::firstWhere('name', 'Blue Bottle Coffee');
        $this->assertNotNull($site);

        // 2. Read the sources and pull facts out of them.
        $this->actingAs($owner)->post(route('sites.read', $site))->assertRedirect();

        $phones = $site->facts()->where('field', 'phone')->get();

        // 3. Two different numbers for one field is a conflict, never a silent pick.
        $this->assertGreaterThanOrEqual(2, $phones->count());
        $this->assertTrue($phones->every(
            fn ($fact): bool => $fact->status === FactStatus::Conflict,
        ));

        $chosen = $phones->firstWhere('value', '079 123 4567');
        $this->assertNotNull($chosen);

        $this->actingAs($owner)
            ->patch(route('sites.facts.update', [$site, $chosen]), ['status' => 'confirmed'])
            ->assertRedirect();

        $this->assertSame(FactStatus::Confirmed, $chosen->refresh()->status);
        $this->assertSame(
            1,
            $site->facts()->where('field', 'phone')->where('status', FactStatus::Rejected->value)->count(),
        );

        // 4. Finishing the review writes the site from the confirmed facts.
        $this->actingAs($owner)
            ->post(route('sites.review.complete', $site))
            ->assertRedirect(route('sites.show', $site));

        $site->refresh();

        $this->assertSame(SiteStatus::Generated, $site->status);
        $this->assertSame(4, $site->sections()->count());

        // 5. Publish, then read the page as a visitor would.
        $this->actingAs($owner)
            ->post(route('sites.publish', $site))
            ->assertRedirect();

        $site->refresh();

        $this->assertSame(SiteStatus::Published, $site->status);
        $this->assertNotNull($site->slug);

        $this->get(route('sites.public', $site))
            ->assertOk()
            ->assertSee('Fresh coffee, roasted weekly')
            ->assertSee('079 123 4567')
            // The rejected number and anything unconfirmed never reach the page.
            ->assertDontSee('078 765 4321');
    }

    private function fakeGemini(): void
    {
        Http::fake(function ($request) {
            $body = (string) $request->body();

            // The web search call carries the Google Search tool.
            if (str_contains($body, 'google_search')) {
                return Http::response([
                    'candidates' => [[
                        'content' => ['parts' => [['text' => 'Blue Bottle Coffee is a roastery in Jabal Amman, Amman.']]],
                    ]],
                ], 200);
            }

            // The site-writing schema is the one that asks for a hero.
            if (str_contains($body, '"hero"')) {
                return Http::response([
                    'candidates' => [[
                        'content' => ['parts' => [['text' => json_encode($this->draft())]]],
                    ]],
                ], 200);
            }

            return Http::response([
                'candidates' => [[
                    'content' => ['parts' => [['text' => json_encode($this->facts())]]],
                ]],
            ], 200);
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function facts(): array
    {
        return [
            'facts' => [
                ['field' => 'business_name', 'value' => 'Blue Bottle Coffee'],
                ['field' => 'phone', 'value' => '079 123 4567'],
                ['field' => 'phone', 'value' => '078 765 4321'],
                ['field' => 'address', 'value' => '12 Rainbow Street, Jabal Amman'],
                ['field' => 'hours', 'value' => 'Saturday to Thursday, 8am to 6pm'],
                ['field' => 'service', 'value' => 'Wholesale beans'],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function draft(): array
    {
        return [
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
    }
}
