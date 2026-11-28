<?php

namespace App\Services\Instagram;

use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * A reel link in, a direct link to its video out -- through yt-dlp
 * (github.com/yt-dlp/yt-dlp), for reels Instagram's API will not hand over:
 * anybody else's reel, and client reels with licensed music.
 *
 * The standalone Linux build lives in ~/bin (no system Python new enough).
 * It unpacks itself to a temp folder on every run, and this host's /tmp
 * will not run programs, so it gets its own (YTDLP_TMP). There is no
 * ffmpeg here either, so only a ready-made file is asked for -- video and
 * sound together, or the sound alone -- never one that needs joining.
 *
 * Off unless YTDLP_BINARY is set. Instagram changes break yt-dlp now and
 * then; `~/bin/yt-dlp -U` updates it in place.
 */
class YtDlp
{
    private const TIMEOUT_SECONDS = 60;

    public function ready(): bool
    {
        $binary = config('services.ytdlp.binary');

        return $binary && is_file($binary) && is_executable($binary);
    }

    /** @return array{video: string, caption: ?string, seconds: ?int} */
    public function find(string $url): array
    {
        if (! $this->ready()) {
            throw new RuntimeException('yt-dlp is not installed on this server.');
        }

        $tmp = (string) config('services.ytdlp.tmp');
        if ($tmp !== '' && ! is_dir($tmp)) {
            @mkdir($tmp, 0700, true);
        }

        $result = Process::timeout(self::TIMEOUT_SECONDS)
            ->env($tmp !== '' ? ['TMPDIR' => $tmp] : [])
            ->run([
                config('services.ytdlp.binary'),
                '--dump-json', '--no-warnings', '--no-playlist', '--no-cache-dir',
                '--format', 'b[vcodec!=none][acodec!=none]/b/ba',
                $url,
            ]);

        $info = $result->successful() ? json_decode($result->output(), true) : null;
        $video = is_array($info) ? ($info['url'] ?? null) : null;

        if (! $video) {
            throw new RuntimeException($this->why($result->errorOutput()));
        }

        return [
            'video' => $video,
            'caption' => isset($info['description']) ? (string) $info['description'] : null,
            'seconds' => isset($info['duration']) ? (int) round($info['duration']) : null,
        ];
    }

    /** yt-dlp's own last ERROR line is the diagnosis; the rest is noise. */
    private function why(string $stderr): string
    {
        preg_match_all('/ERROR: (.+)/', $stderr, $m);
        $last = trim((string) end($m[1]));

        if (stripos($last, 'login') !== false || stripos($last, 'cookies') !== false) {
            return 'Instagram wants a login to show that reel (private, age-limited, or this server is being rate limited). Upload the video instead.';
        }

        return 'Could not fetch that reel'.($last !== '' ? ': '.mb_substr($last, 0, 200) : '.');
    }
}
