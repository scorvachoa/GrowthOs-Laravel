<?php

namespace App\Services\YouTube;

use App\Services\Integrations\IntegrationKeyResolver;
use Google\Client;
use Google\Service\YouTube;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class YouTubeService
{
    protected ?YouTube $service = null;

    protected ?int $organizationId = null;

    public function __construct(protected IntegrationKeyResolver $keys) {}

    /**
     * Fija la empresa con la que se resuelve la clave (procesos de consola que
     * recorren tareas de varias empresas).
     */
    public function forOrganization(?int $organizationId): static
    {
        $this->organizationId = $organizationId;
        $this->service = null;

        return $this;
    }

    public function available(): bool
    {
        return $this->youtube() !== null;
    }

    /**
     * Cliente construido en diferido: la clave puede venir de la empresa activa
     * (panel), del .env o del contexto de consola.
     */
    protected function youtube(): ?YouTube
    {
        if ($this->service) {
            return $this->service;
        }

        $apiKey = $this->keys->value('youtube', 'api_key', null, $this->organizationId);

        if (! $apiKey) {
            return null;
        }

        $client = new Client;
        $client->setDeveloperKey($apiKey);

        return $this->service = new YouTube($client);
    }

    public static function extractVideoId(string $url): ?string
    {
        if (preg_match('~(?:youtube\.com/(?:watch\?v=|shorts/|embed/|live/)|youtu\.be/)([a-zA-Z0-9_-]{11})~', $url, $matches)) {
            return $matches[1];
        }

        return null;
    }

    public function liveVideoIds(array $videoIds): array
    {
        if (! $this->available() || empty($videoIds)) {
            return [];
        }

        $live = [];

        foreach (array_chunk($videoIds, 50) as $chunk) {
            try {
                $response = $this->youtube()->videos->listVideos('status', [
                    'id' => implode(',', $chunk),
                ]);

                foreach ($response->getItems() as $video) {
                    $privacy = $video->getStatus()->getPrivacyStatus();
                    if (in_array($privacy, ['public', 'unlisted'], true)) {
                        $live[] = $video->getId();
                    }
                }
            } catch (\Exception $e) {
                Log::warning("YouTube API error checking video status: {$e->getMessage()}");
            }
        }

        return $live;
    }

    public function channelStats(string $channelId): ?array
    {
        if (! $this->available()) {
            return null;
        }

        $cacheKey = "youtube_channel_{$channelId}";

        return Cache::remember($cacheKey, 3600, function () use ($channelId) {
            try {
                $response = $this->youtube()->channels->listChannels('snippet,statistics', [
                    'id' => $channelId,
                ]);

                if (empty($response->getItems())) {
                    return null;
                }

                $channel = $response->getItems()[0];
                $stats = $channel->getStatistics();

                return [
                    'title' => $channel->getSnippet()->getTitle(),
                    'description' => $channel->getSnippet()->getDescription(),
                    'thumbnail' => $channel->getSnippet()->getThumbnails()->getDefault()->getUrl(),
                    'custom_url' => $channel->getSnippet()->getCustomUrl(),
                    'subscriber_count' => (int) $stats->getSubscriberCount(),
                    'video_count' => (int) $stats->getVideoCount(),
                    'view_count' => (int) $stats->getViewCount(),
                    'country' => $channel->getSnippet()->getCountry(),
                ];
            } catch (\Exception $e) {
                Log::warning("YouTube API error for channel {$channelId}: {$e->getMessage()}");

                return null;
            }
        });
    }

    public function uploadsPlaylistId(string $channelId): ?string
    {
        if (! $this->available()) {
            return null;
        }

        $cacheKey = "youtube_uploads_playlist_{$channelId}";

        return Cache::remember($cacheKey, 86400, function () use ($channelId) {
            try {
                $response = $this->youtube()->channels->listChannels('contentDetails', [
                    'id' => $channelId,
                ]);

                if (empty($response->getItems())) {
                    return null;
                }

                return $response->getItems()[0]
                    ->getContentDetails()
                    ->getRelatedPlaylists()
                    ->getUploads();
            } catch (\Exception $e) {
                Log::warning("YouTube API error getting uploads playlist for {$channelId}: {$e->getMessage()}");

                return null;
            }
        });
    }

    public function recentVideos(string $channelId, int $max = 10): array
    {
        if (! $this->available()) {
            return [];
        }

        $cacheKey = "youtube_videos_{$channelId}_{$max}";

        return Cache::remember($cacheKey, 1800, function () use ($channelId, $max) {
            try {
                $playlistId = $this->uploadsPlaylistId($channelId);

                if (! $playlistId) {
                    return [];
                }

                $playlistItems = $this->youtube()->playlistItems->listPlaylistItems('snippet', [
                    'playlistId' => $playlistId,
                    'maxResults' => $max,
                ]);

                $videoIds = [];
                $items = $playlistItems->getItems();

                foreach ($items as $item) {
                    $videoIds[] = $item->getSnippet()->getResourceId()->getVideoId();
                }

                $statsMap = [];
                if (! empty($videoIds)) {
                    $videoResponse = $this->youtube()->videos->listVideos('statistics', [
                        'id' => implode(',', $videoIds),
                    ]);
                    foreach ($videoResponse->getItems() as $video) {
                        $stats = $video->getStatistics();
                        $statsMap[$video->getId()] = [
                            'view_count' => (int) $stats->getViewCount(),
                            'comment_count' => (int) $stats->getCommentCount(),
                            'like_count' => (int) $stats->getLikeCount(),
                        ];
                    }
                }

                $videos = [];
                foreach ($items as $item) {
                    $snippet = $item->getSnippet();
                    $videoId = $snippet->getResourceId()->getVideoId();
                    $stats = $statsMap[$videoId] ?? null;
                    $videos[] = [
                        'id' => $videoId,
                        'title' => $snippet->getTitle(),
                        'description' => $snippet->getDescription(),
                        'thumbnail' => $snippet->getThumbnails()->getDefault()->getUrl(),
                        'medium_thumbnail' => $snippet->getThumbnails()->getMedium()->getUrl(),
                        'high_thumbnail' => $snippet->getThumbnails()->getHigh()->getUrl(),
                        'published_at' => $snippet->getPublishedAt(),
                        'url' => "https://youtube.com/watch?v={$videoId}",
                        'view_count' => $stats['view_count'] ?? 0,
                        'comment_count' => $stats['comment_count'] ?? 0,
                        'like_count' => $stats['like_count'] ?? 0,
                    ];
                }

                return $videos;
            } catch (\Exception $e) {
                Log::warning("YouTube API error fetching videos for {$channelId}: {$e->getMessage()}");

                return [];
            }
        });
    }
}
