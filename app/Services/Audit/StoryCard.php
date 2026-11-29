<?php

namespace App\Services\Audit;

use App\Models\InstagramAudit;
use GdImage;
use RuntimeException;

/**
 * The shareable 1080x1920 story picture for a finished free audit: the
 * business's own photo and handle, its score (or, below 50, the plan --
 * nobody shares a low score, everybody shares "I'm improving"), one thing
 * that is working, and the studio's call to action.
 *
 * Drawn once with GD and kept beside the audit's other pictures. Instagram
 * and WhatsApp cover the top ~250px and bottom ~300px of a story with their
 * own controls, so everything that matters sits between.
 */
class StoryCard
{
    public const WIDTH = 1080;

    public const HEIGHT = 1920;

    /** At or above this the card shows the score; below it, the plan. */
    public const SHOW_SCORE_FROM = 50;

    private const FONTS = [
        'bold' => 'fonts/Poppins-Bold.ttf',
        'semi' => 'fonts/Poppins-SemiBold.ttf',
        'regular' => 'fonts/Poppins-Regular.ttf',
    ];

    /** GD's text sizes are points at 96 dpi; every size below is written in pixels. */
    private const PT = 0.75;

    private GdImage $img;

    /** @var array<string, int> */
    private array $c = [];

    /** The card's path under public/, drawn now if it is missing or older than the audit. */
    public function path(InstagramAudit $audit): string
    {
        if ($audit->status !== InstagramAudit::STATUS_DONE) {
            throw new RuntimeException('Only a finished audit has a story card.');
        }

        $path = 'uploads/audits/'.$audit->token.'-story.jpg';
        $file = public_path($path);
        if (! is_file($file) || filemtime($file) < $audit->updated_at->getTimestamp()) {
            @mkdir(dirname($file), 0755, true);
            imagejpeg($this->draw($audit), $file, 88);
        }

        return $path;
    }

    public static function showsScore(InstagramAudit $audit): bool
    {
        return (int) $audit->score >= self::SHOW_SCORE_FROM;
    }

    public function draw(InstagramAudit $audit): GdImage
    {
        $this->img = imagecreatetruecolor(self::WIDTH, self::HEIGHT);
        imagealphablending($this->img, true);
        imagesavealpha($this->img, false);
        $this->c = [
            'bg' => imagecolorallocate($this->img, 0x13, 0x2A, 0x38),
            'accent' => imagecolorallocate($this->img, 0x67, 0xBC, 0xD4),
            'white' => imagecolorallocate($this->img, 255, 255, 255),
            'muted' => imagecolorallocate($this->img, 0xB8, 0xD4, 0xDE),
            'faint' => imagecolorallocatealpha($this->img, 255, 255, 255, 115),
            'track' => imagecolorallocate($this->img, 0x24, 0x44, 0x55),
            'green' => imagecolorallocate($this->img, 0x6E, 0xE7, 0xB7),
            'amber' => imagecolorallocate($this->img, 0xFC, 0xD3, 0x4D),
            'dark' => imagecolorallocate($this->img, 0x0B, 0x1C, 0x26),
        ];

        $this->background();
        // Instagram's own bars cover roughly the top 220px and bottom 230px.
        $this->logo(330);

        $y = $this->avatar($audit, 390, 220);
        $handle = '@'.$audit->username;
        $this->centred($handle, 'bold', $this->fit($handle, 'bold', 60, 880), $y + 85, 'white');
        $y += 165;

        if (self::showsScore($audit)) {
            $this->centred('My Instagram score', 'semi', 38, $y, 'muted');
            $y = $this->scoreRing((int) $audit->score, $y + 30, 340);
        } else {
            $y = $this->wrapped('I just got a free audit and 3 reel ideas for my business', 'bold', 60, $y + 30, 'white', 860, 78);
            $y += 60;
        }

        $this->highlight($audit, $y + 40);
        $this->callToAction(1410);

        return $this->img;
    }

    private function background(): void
    {
        // A slow vertical fade from the brand ground into a deeper blue, and two soft rings.
        for ($y = 0; $y < self::HEIGHT; $y++) {
            $t = $y / self::HEIGHT;
            $line = imagecolorallocate($this->img, (int) (0x13 - 8 * $t), (int) (0x2A - 10 * $t), (int) (0x38 - 10 * $t));
            imageline($this->img, 0, $y, self::WIDTH, $y, $line);
        }
        imagesetthickness($this->img, 3);
        $ring = imagecolorallocatealpha($this->img, 0x67, 0xBC, 0xD4, 112);
        imageellipse($this->img, 980, 420, 520, 520, $ring);
        imageellipse($this->img, 80, 1500, 640, 640, $ring);
        imagesetthickness($this->img, 1);
    }

    private function logo(int $y): void
    {
        $logo = $this->logoImage();
        if (! $logo) {
            $this->centred('CHAKRA PRODUCTIONS', 'bold', 40, $y, 'accent');

            return;
        }
        imagecopy($this->img, $logo, (int) ((self::WIDTH - imagesx($logo)) / 2), $y - imagesy($logo), 0, 0, imagesx($logo), imagesy($logo));
    }

    /** The two-part SVG wordmark, rendered once with Imagick and kept. */
    private function logoImage(): ?GdImage
    {
        $cache = storage_path('app/story-logo.png');
        if (! is_file($cache) && class_exists(\Imagick::class)) {
            try {
                $parts = [];
                foreach (['chakra' => 230, 'productions' => 260] as $name => $width) {
                    $im = new \Imagick;
                    $im->setBackgroundColor(new \ImagickPixel('transparent'));
                    $im->setResolution(200, 200);
                    $im->readImage(public_path("images/logo/{$name}.svg"));
                    $im->resizeImage($width, 0, \Imagick::FILTER_LANCZOS, 1);
                    $parts[] = $im;
                }
                $height = $parts[0]->getImageHeight() + $parts[1]->getImageHeight() + 8;
                $canvas = new \Imagick;
                $canvas->newImage(270, $height, new \ImagickPixel('transparent'), 'png');
                $canvas->compositeImage($parts[0], \Imagick::COMPOSITE_OVER, (int) ((270 - $parts[0]->getImageWidth()) / 2), 0);
                $canvas->compositeImage($parts[1], \Imagick::COMPOSITE_OVER, (int) ((270 - $parts[1]->getImageWidth()) / 2), $parts[0]->getImageHeight() + 8);
                $canvas->setImageFormat('png32');
                $canvas->writeImage($cache);
            } catch (\Throwable) {
                @unlink($cache);
            }
        }

        $logo = is_file($cache) ? @imagecreatefrompng($cache) : false;
        if (! $logo) {
            $small = @imagecreatefrompng(public_path('images/chakra-logo.png'));
            $logo = $small ? imagescale($small, 228, 120, IMG_BICUBIC) : false;
        }
        if ($logo) {
            imagealphablending($logo, true);
        }

        return $logo ?: null;
    }

    private function avatar(InstagramAudit $audit, int $y, int $size): int
    {
        $x = (int) ((self::WIDTH - $size) / 2);
        $picture = $audit->profile['picture'] ?? null;
        $source = $picture && is_file(public_path($picture)) ? @imagecreatefromwebp(public_path($picture)) : false;

        imagefilledellipse($this->img, $x + $size / 2, $y + $size / 2, $size + 16, $size + 16, $this->c['accent']);

        if ($source) {
            $scaled = imagescale($source, $size, $size, IMG_BICUBIC);
            $r = $size / 2;
            for ($py = 0; $py < $size; $py++) {
                for ($px = 0; $px < $size; $px++) {
                    if (($px - $r) ** 2 + ($py - $r) ** 2 <= ($r - 1) ** 2) {
                        imagesetpixel($this->img, $x + $px, $y + $py, imagecolorat($scaled, $px, $py));
                    }
                }
            }
        } else {
            imagefilledellipse($this->img, $x + $size / 2, $y + $size / 2, $size, $size, $this->c['track']);
            $this->centred(strtoupper(substr($audit->username, 0, 1)), 'bold', 110, $y + (int) ($size * 0.68), 'accent');
        }

        return $y + $size;
    }

    private function scoreRing(int $score, int $top, int $d): int
    {
        $cx = self::WIDTH / 2;
        $cy = $top + $d / 2;
        $colour = $score >= 70 ? $this->c['green'] : $this->c['amber'];

        imagefilledellipse($this->img, $cx, $cy, $d, $d, $this->c['track']);
        if ($score > 0) {
            imagefilledarc($this->img, $cx, $cy, $d, $d, -90, (int) (-90 + 360 * min(100, $score) / 100), $colour, IMG_ARC_PIE);
        }
        imagefilledellipse($this->img, $cx, $cy, $d - 48, $d - 48, $this->c['dark']);

        $number = (string) $score;
        $box = imagettfbbox(130 * self::PT, 0, $this->font('bold'), $number);
        $w = $box[2] - $box[0];
        $small = imagettfbbox(44 * self::PT, 0, $this->font('semi'), '/100');
        $total = $w + 8 + ($small[2] - $small[0]);
        $x = (int) ($cx - $total / 2);
        imagettftext($this->img, 130 * self::PT, 0, $x, $cy + 45, $colour, $this->font('bold'), $number);
        imagettftext($this->img, 44 * self::PT, 0, $x + $w + 8, $cy + 45, $this->c['muted'], $this->font('semi'), '/100');

        return $top + $d;
    }

    private function highlight(InstagramAudit $audit, int $y): void
    {
        $line = self::highlightLine($audit->stats ?? []);

        // A drawn tick: Poppins has no ✓.
        $cx = self::WIDTH / 2;
        imagefilledellipse($this->img, (int) $cx, $y, 64, 64, $this->c['green']);
        imagesetthickness($this->img, 7);
        imageline($this->img, (int) $cx - 15, $y + 1, (int) $cx - 4, $y + 12, $this->c['dark']);
        imageline($this->img, (int) $cx - 4, $y + 12, (int) $cx + 16, $y - 11, $this->c['dark']);
        imagesetthickness($this->img, 1);
        $this->wrapped($line, 'semi', 42, $y + 95, 'white', 860, 56);
    }

    /**
     * One true, flattering line in the business's own voice (it is their
     * story), with a real number from the audit where one is good.
     *
     * @param  array<string, mixed>  $s
     */
    public static function highlightLine(array $s): string
    {
        $short = fn (int $n) => $n >= 1000000 ? round($n / 1000000, 1).'M' : ($n >= 1000 ? round($n / 1000, 1).'K' : (string) $n);

        return match (true) {
            ($s['median_views'] ?? 0) >= 1000 && ($s['views_per_follower'] ?? 0) >= 0.25 => 'My reels reach '.$short((int) $s['median_views']).' views each',
            ($s['engagement_rate'] ?? 0) >= 1.5 => 'My followers really engage — '.$s['engagement_rate'].'% per post',
            ($s['posts_per_week'] ?? 0) >= 3 => 'Posting '.rtrim(rtrim(number_format($s['posts_per_week'], 1), '0'), '.').' times a week',
            ($s['reels_share'] ?? 0) >= 50 => 'Reels-first: '.$s['reels_share'].'% of my posts',
            default => 'Now fixing the 3 things that matter most',
        };
    }

    private function callToAction(int $top): void
    {
        $this->roundedBox(90, $top, self::WIDTH - 90, $top + 270, 36, $this->c['accent']);
        $this->centred('Get YOUR free Instagram audit', 'bold', 46, $top + 85, 'dark');
        $this->centred('chakragroups.in/free-audit', 'bold', 52, $top + 165, 'white');
        $this->centred('Score · what to fix · 3 reel ideas — in 2 minutes', 'regular', 30, $top + 230, 'dark');
    }

    private function roundedBox(int $x1, int $y1, int $x2, int $y2, int $r, int $colour): void
    {
        imagefilledrectangle($this->img, $x1 + $r, $y1, $x2 - $r, $y2, $colour);
        imagefilledrectangle($this->img, $x1, $y1 + $r, $x2, $y2 - $r, $colour);
        foreach ([[$x1 + $r, $y1 + $r], [$x2 - $r, $y1 + $r], [$x1 + $r, $y2 - $r], [$x2 - $r, $y2 - $r]] as [$cx, $cy]) {
            imagefilledellipse($this->img, $cx, $cy, $r * 2, $r * 2, $colour);
        }
    }

    private function font(string $weight): string
    {
        return public_path(self::FONTS[$weight]);
    }

    /** The largest size up to $size at which $text fits $maxWidth. */
    private function fit(string $text, string $weight, int $size, int $maxWidth): int
    {
        while ($size > 28) {
            $box = imagettfbbox($size * self::PT, 0, $this->font($weight), $text);
            if ($box[2] - $box[0] <= $maxWidth) {
                break;
            }
            $size -= 4;
        }

        return $size;
    }

    private function centred(string $text, string $weight, int $size, int $baseline, string $colour): void
    {
        $box = imagettfbbox($size * self::PT, 0, $this->font($weight), $text);
        imagettftext($this->img, $size * self::PT, 0, (int) ((self::WIDTH - ($box[2] - $box[0])) / 2), $baseline, $this->c[$colour], $this->font($weight), $text);
    }

    /** Centred text broken into lines of at most $maxWidth; returns the baseline after the last line. */
    private function wrapped(string $text, string $weight, int $size, int $baseline, string $colour, int $maxWidth, int $lineHeight): int
    {
        $lines = [];
        $line = '';
        foreach (preg_split('/\s+/', trim($text)) as $word) {
            $try = $line === '' ? $word : $line.' '.$word;
            $box = imagettfbbox($size * self::PT, 0, $this->font($weight), $try);
            if ($box[2] - $box[0] > $maxWidth && $line !== '') {
                $lines[] = $line;
                $line = $word;
            } else {
                $line = $try;
            }
        }
        $lines[] = $line;

        foreach (array_slice($lines, 0, 3) as $i => $l) {
            $this->centred($l, $weight, $size, $baseline + $i * $lineHeight, $colour);
        }

        return $baseline + (min(3, count($lines)) - 1) * $lineHeight;
    }
}
