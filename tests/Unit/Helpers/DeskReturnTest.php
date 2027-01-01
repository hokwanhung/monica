<?php

namespace Tests\Unit\Helpers;

use Tests\TestCase;
use App\Helpers\DeskReturn;

class DeskReturnTest extends TestCase
{
    /** @test */
    public function it_allows_the_current_desk_return_urls()
    {
        $this->assertSame(
            'https://desk.hohorizons.com/',
            DeskReturn::allowed('https://desk.hohorizons.com/')
        );
        $this->assertSame(
            'https://desk.hohorizons.com/',
            DeskReturn::allowed('https://desk.hohorizons.com')
        );
        $this->assertSame(
            'https://desk.hohorizons.com/jobs',
            DeskReturn::allowed('https://desk.hohorizons.com/jobs')
        );
        $this->assertSame(
            'https://desk.hohorizons.com/jobs',
            DeskReturn::allowed('https://desk.hohorizons.com/jobs/')
        );
    }

    /** @test */
    public function it_allows_the_apps_dashboard_return_urls()
    {
        $this->assertSame(
            'https://apps.hohorizons.com/',
            DeskReturn::allowed('https://apps.hohorizons.com/')
        );
        $this->assertSame(
            'https://apps.hohorizons.com/',
            DeskReturn::allowed('https://apps.hohorizons.com')
        );
        $this->assertSame(
            'https://apps.hohorizons.com/desk',
            DeskReturn::allowed('https://apps.hohorizons.com/desk')
        );
        $this->assertSame(
            'https://apps.hohorizons.com/desk',
            DeskReturn::allowed('https://apps.hohorizons.com/desk/')
        );
        $this->assertSame(
            'https://apps.hohorizons.com/desk/jobs',
            DeskReturn::allowed('https://apps.hohorizons.com/desk/jobs')
        );
        $this->assertSame(
            'https://apps.hohorizons.com/desk/jobs',
            DeskReturn::allowed('https://apps.hohorizons.com/desk/jobs/')
        );
    }

    /** @test */
    public function it_rejects_other_hosts_query_strings_and_paths()
    {
        $rejected = [
            null,
            '',
            'http://desk.hohorizons.com/',
            'http://apps.hohorizons.com/',
            'https://monica.hohorizons.com/',
            'https://evil.example/',
            'https://desk.hohorizons.com.evil.example/',
            'https://apps.hohorizons.com.evil.example/',
            'https://desk.hohorizons.com/?next=/',
            'https://desk.hohorizons.com/jobs?x=1',
            'https://apps.hohorizons.com/?next=/',
            'https://apps.hohorizons.com/desk?x=1',
            'https://apps.hohorizons.com/desk/jobs?x=1',
            'https://desk.hohorizons.com/#jobs',
            'https://apps.hohorizons.com/#desk',
            'https://desk.hohorizons.com:443/',
            'https://apps.hohorizons.com:443/',
            'https://user:pass@desk.hohorizons.com/',
            'https://user:pass@apps.hohorizons.com/',
            'https://desk.hohorizons.com/desk',
            'https://desk.hohorizons.com/jobs/extra',
            'https://apps.hohorizons.com/monica',
            'https://apps.hohorizons.com/jobs',
            'https://apps.hohorizons.com/desk/jobs/extra',
            'https://apps.hohorizons.com/desk.css',
        ];

        foreach ($rejected as $url) {
            $this->assertNull(DeskReturn::allowed($url), (string) $url);
        }
    }
}
