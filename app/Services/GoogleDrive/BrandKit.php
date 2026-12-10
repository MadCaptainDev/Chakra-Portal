<?php

namespace App\Services\GoogleDrive;

use App\Models\BrandAsset;
use App\Models\Client;
use App\Models\GoogleDriveSetting;
use App\Models\User;
use App\Support\PublicUpload;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * A client's brand kit, kept in the studio's Google Drive:
 *
 *   Chakra Portal / Clients / <client> / Logo | Wordmark | Brand guidelines | Fonts | Colours | Other
 *
 * Uploads from the portal go straight into the right sub-folder. Files the team drops into
 * those folders in Drive itself are picked up by sync(); a file loose in the client's folder,
 * or in a folder of another name, is "Other". The portal keeps a row and a small preview;
 * downloads stream through the portal, so the team never needs access to the Drive itself.
 */
class BrandKit
{
    public const THUMBS = 'uploads/brand-thumbs';

    private const THUMB_WIDTH = 400;

    public function __construct(private ?DriveClient $drive = null)
    {
        $this->drive ??= new DriveClient;
    }

    public static function ready(): bool
    {
        return GoogleDriveSetting::current()->isConnected();
    }

    /** "Chakra Portal / Clients", made on first use. */
    public function root(): string
    {
        $settings = GoogleDriveSetting::current();
        if ($settings->root_folder_id && $this->alive($settings->root_folder_id)) {
            return $settings->root_folder_id;
        }
        $id = $this->drive->folder('Clients', $this->drive->folder('Chakra Portal'));
        $settings->forceFill(['root_folder_id' => $id])->save();

        return $id;
    }

    public function clientFolder(Client $client): string
    {
        if ($client->drive_folder_id && $this->alive($client->drive_folder_id)) {
            return $client->drive_folder_id;
        }
        $id = $this->drive->folder(self::folderName($client), $this->root());
        $client->forceFill(['drive_folder_id' => $id])->saveQuietly();

        return $id;
    }

    public static function folderName(Client $client): string
    {
        return trim(str_replace(['/', '\\'], '-', $client->name)) ?: 'Client '.$client->id;
    }

    private function alive(string $id): bool
    {
        try {
            return ! ($this->drive->file($id)['trashed'] ?? false);
        } catch (\Throwable) {
            return false;
        }
    }

    public function upload(Client $client, string $category, UploadedFile $file, ?User $by): BrandAsset
    {
        $category = array_key_exists($category, BrandAsset::CATEGORIES) ? $category : 'other';
        $folder = $this->drive->folder(BrandAsset::CATEGORIES[$category], $this->clientFolder($client));
        $mime = $file->getMimeType() ?: 'application/octet-stream';
        $name = $file->getClientOriginalName() ?: 'file';

        $meta = $this->drive->upload($file->getRealPath(), $name, $mime, $folder);

        $asset = BrandAsset::updateOrCreate(['drive_file_id' => $meta['id']], [
            'client_id' => $client->id, 'category' => $category, 'drive_folder_id' => $folder,
            'uploaded_by_id' => $by?->id,
        ] + self::fields($meta));

        // A preview straight from the upload when GD can read it; otherwise Drive's own thumbnail
        // (PDF, SVG...), which may take a moment to exist -- sync() fills it in later.
        $thumb = self::shrink((string) @file_get_contents($file->getRealPath()), $asset)
            ?? self::shrink((string) $this->drive->thumbnail($meta['thumbnailLink'] ?? null), $asset);
        if ($thumb) {
            $asset->update(['thumb_path' => $thumb]);
        }

        return $asset;
    }

    /**
     * Bring the portal in line with the client's Drive folder: new files added, renamed or
     * moved ones updated, ones deleted in Drive removed here. Returns [added, updated, removed].
     */
    public function sync(Client $client): array
    {
        $root = $this->clientFolder($client);
        $byName = array_flip(array_map('mb_strtolower', BrandAsset::CATEGORIES));

        $seen = [];
        foreach ($this->drive->files($root) as $f) {
            $seen[] = [$f, 'other', $root];
        }
        foreach ($this->drive->files($root, foldersOnly: true) as $folder) {
            $cat = $byName[mb_strtolower(trim($folder['name']))] ?? 'other';
            foreach ($this->drive->files($folder['id']) as $f) {
                $seen[] = [$f, $cat, $folder['id']];
            }
        }

        $added = $updated = 0;
        $ids = [];
        foreach ($seen as [$meta, $cat, $folderId]) {
            $ids[] = $meta['id'];
            $asset = BrandAsset::firstOrNew(['drive_file_id' => $meta['id']]);
            $new = ! $asset->exists;
            $asset->fill(['client_id' => $client->id, 'category' => $cat, 'drive_folder_id' => $folderId] + self::fields($meta));
            $changed = $asset->isDirty(['name', 'category', 'modified_at']);
            if ($new || $changed || ! $asset->thumb_path) {
                $asset->save();
                $old = $asset->thumb_path;
                if ($thumb = self::shrink((string) $this->drive->thumbnail($meta['thumbnailLink'] ?? null), $asset)) {
                    $asset->update(['thumb_path' => $thumb]);
                    if ($old && $old !== $thumb) {
                        PublicUpload::delete($old);
                    }
                }
                $new ? $added++ : ($changed ? $updated++ : null);
            }
        }

        $gone = BrandAsset::where('client_id', $client->id)->whereNotIn('drive_file_id', $ids)->get();
        foreach ($gone as $asset) {
            PublicUpload::delete($asset->thumb_path);
            $asset->delete();
        }
        GoogleDriveSetting::current()->forceFill(['last_synced_at' => now()])->save();

        return [$added, $updated, $gone->count()];
    }

    /** Another category: the file moves to that sub-folder in Drive too. */
    public function move(BrandAsset $asset, string $category): void
    {
        if ($asset->category === $category) {
            return;
        }
        $to = $this->drive->folder(BrandAsset::CATEGORIES[$category], $this->clientFolder($asset->client));
        $this->drive->moveFile($asset->drive_file_id, $asset->drive_folder_id, $to);
        $asset->update(['category' => $category, 'drive_folder_id' => $to]);
    }

    public function remove(BrandAsset $asset): void
    {
        $this->drive->trash($asset->drive_file_id);
        PublicUpload::delete($asset->thumb_path);
        $asset->delete();
    }

    /** Copy an image from the kit to be the client's logo across the portal (invoices, planner...). */
    public function useAsLogo(BrandAsset $asset): void
    {
        $bytes = (string) $this->drive->download($asset->drive_file_id)->body();
        $ext = Str::lower(pathinfo($asset->name, PATHINFO_EXTENSION)) ?: 'png';
        if (! in_array($ext, ['png', 'jpg', 'jpeg', 'webp', 'gif'], true) || @imagecreatefromstring($bytes) === false) {
            throw new \RuntimeException('Only a PNG, JPG, WebP or GIF image can be the client logo.');
        }
        $relative = 'uploads/logos/'.Str::random(16).'-'.Str::slug(pathinfo($asset->name, PATHINFO_FILENAME)).'.'.$ext;
        if (! is_dir(public_path('uploads/logos'))) {
            mkdir(public_path('uploads/logos'), 0755, true);
        }
        file_put_contents(public_path($relative), $bytes);
        $client = $asset->client;
        $previous = $client->logo_path;
        $client->update(['logo_path' => $relative]);
        PublicUpload::delete($previous);
    }

    /** @return Collection<string, Collection<int, BrandAsset>> category => files, in kit order */
    public static function grouped(Client $client): Collection
    {
        $all = BrandAsset::where('client_id', $client->id)->orderBy('name')->get()->groupBy('category');

        return collect(BrandAsset::CATEGORIES)->map(fn ($label, $key) => $all->get($key, collect()));
    }

    private static function fields(array $meta): array
    {
        return [
            'name' => $meta['name'] ?? 'file',
            'mime_type' => $meta['mimeType'] ?? null,
            'size' => isset($meta['size']) ? (int) $meta['size'] : null,
            'web_view_link' => $meta['webViewLink'] ?? null,
            'modified_at' => isset($meta['modifiedTime']) ? \Illuminate\Support\Carbon::parse($meta['modifiedTime'])->setTimezone(config('app.timezone')) : null,
        ];
    }

    /** A 400px WebP preview that keeps a logo's transparency. */
    private static function shrink(string $bytes, BrandAsset $asset): ?string
    {
        if ($bytes === '' || ! function_exists('imagewebp') || ! ($image = @imagecreatefromstring($bytes))) {
            return null;
        }
        [$w, $h] = [imagesx($image), imagesy($image)];
        $scale = min(1, self::THUMB_WIDTH / max(1, $w));
        [$nw, $nh] = [max(1, (int) round($w * $scale)), max(1, (int) round($h * $scale))];

        $small = imagecreatetruecolor($nw, $nh);
        imagealphablending($small, false);
        imagesavealpha($small, true);
        imagefill($small, 0, 0, imagecolorallocatealpha($small, 0, 0, 0, 127));
        // imagecopyresampled: imagescale() fails on this host's GD.
        imagecopyresampled($small, $image, 0, 0, 0, 0, $nw, $nh, $w, $h);
        imagedestroy($image);

        $relative = self::THUMBS.'/'.$asset->id.'-'.substr(sha1($bytes), 0, 10).'.webp';
        if (! is_dir(public_path(self::THUMBS))) {
            mkdir(public_path(self::THUMBS), 0755, true);
        }
        $ok = imagewebp($small, public_path($relative), 85);
        imagedestroy($small);

        return $ok ? $relative : null;
    }
}
