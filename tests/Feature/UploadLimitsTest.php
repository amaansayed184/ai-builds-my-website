<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\IniSize;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * PHP discards the body of a request larger than post_max_size before any PHP
 * code runs, so the wizard has to know the server's limits up front.
 */
class UploadLimitsTest extends TestCase
{
    use RefreshDatabase;

    public function test_php_ini_sizes_are_read(): void
    {
        $this->assertSame(8388608, IniSize::bytes('8M'));
        $this->assertSame(524288, IniSize::bytes('512K'));
        $this->assertSame(1073741824, IniSize::bytes('1G'));
        $this->assertSame(4096, IniSize::bytes('4096'));
        $this->assertSame(0, IniSize::bytes('-1'));
        $this->assertSame(0, IniSize::bytes('0'));
    }

    public function test_the_intake_form_is_told_what_php_accepts(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('sites.create'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('sites/create')
                ->where('uploadLimits.file', IniSize::bytes((string) ini_get('upload_max_filesize')))
                ->where('uploadLimits.request', IniSize::bytes((string) ini_get('post_max_size'))));
    }
}
