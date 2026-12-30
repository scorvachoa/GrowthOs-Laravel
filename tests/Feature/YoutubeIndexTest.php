<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\Organization;
use App\Models\User;
use App\Services\YouTube\YouTubeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Mockery\MockInterface;
use Tests\TestCase;

class YoutubeIndexTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('db:seed', ['--class' => 'RolesAndPermissionsSeeder']);

        Cache::flush();

        $this->org = Organization::factory()->create();
        $this->admin = User::factory()->create(['organization_id' => $this->org->id]);
        $this->admin->assignRole('Admin');
    }

    public function test_youtube_index_defers_channel_data_and_renders_it_on_reload(): void
    {
        $channel = Channel::factory()->create([
            'organization_id' => $this->org->id,
            'name' => 'Canal Principal',
            'youtube_channel_id' => 'UC123',
        ]);

        $this->mock(YouTubeService::class, function (MockInterface $mock) {
            $mock->shouldReceive('available')->andReturn(true);
            $mock->shouldReceive('channelStats')
                ->once()
                ->with('UC123')
                ->andReturn([
                    'title' => 'Canal Principal',
                    'thumbnail' => 'https://example.com/channel.jpg',
                    'custom_url' => '@canal',
                    'subscriber_count' => 123,
                    'video_count' => 4,
                    'view_count' => 5000,
                    'country' => 'PE',
                ]);
            $mock->shouldReceive('recentVideos')
                ->once()
                ->with('UC123', 10)
                ->andReturn([['id' => 'video-1', 'title' => 'Video 1']]);
        });

        $this->actingAs($this->admin)
            ->get('/youtube')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Youtube/Index')
                ->missing('channels')
                ->missing('stats')
                ->loadDeferredProps('youtube', fn ($page) => $page
                    ->has('channels', 1)
                    ->where('channels.0.id', $channel->id)
                    ->where('channels.0.name', 'Canal Principal')
                    ->where('channels.0.subscriber_count', 123)
                    ->has('channels.0.videos', 1)
                    ->where('stats.total_channels', 1)
                    ->where('stats.api_connected', true)
                    ->has('recent_published', 0)));
    }
}
