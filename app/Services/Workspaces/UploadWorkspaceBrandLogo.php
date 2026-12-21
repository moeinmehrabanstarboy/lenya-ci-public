<?php

namespace App\Services\Workspaces;

use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceBrand;
use App\Models\WorkspaceBrandAsset;
use App\Services\Audit\RecordAuditEvent;
use App\Services\Storage\ServerUploadQuota;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspaceAuthorization;
use finfo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

final class UploadWorkspaceBrandLogo
{
    private const MAX_UPLOAD_BYTES = 5_242_880;
    private const MAX_EDGE = 8192;
    private const MAX_PIXELS = 16_000_000;
    private const MAX_OUTPUT_EDGE = 2048;

    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly WorkspaceAuthorization $authorization,
        private readonly ServerUploadQuota $uploadQuota,
        private readonly RecordAuditEvent $audit,
    ) {}

    public function execute(
        Workspace $workspace,
        User $actor,
        UploadedFile $file,
        string $variant,
    ): WorkspaceBrandAsset {
        $tenant = $this->currentTenant->require();

        if ((int) $workspace->tenant_id !== (int) $tenant->getKey()) {
            abort(404);
        }

        if (! in_array($variant, ['primary', 'light', 'dark', 'symbol'], true)) {
            throw ValidationException::withMessages([
                'variant' => 'نوع لوگو معتبر نیست.',
            ]);
        }

        $image = $this->reencode($file);
        $path = sprintf(
            'workspaces/%d/%d/branding/%s/%s.%s',
            $tenant->getKey(),
            $workspace->getKey(),
            $variant,
            Str::uuid(),
            $image['extension'],
        );
        $stored = false;

        try {
            return DB::transaction(function () use (
                $workspace,
                $actor,
                $tenant,
                $variant,
                $image,
                $path,
                &$stored,
            ): WorkspaceBrandAsset {
                $lockedWorkspace = Workspace::query()
                    ->where('tenant_id', $tenant->getKey())
                    ->whereKey($workspace->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();

                $this->authorization->assertCanManage($lockedWorkspace, $tenant, $actor, true);
                $this->uploadQuota->assertCanStore($image['size_bytes']);

                $brand = WorkspaceBrand::query()
                    ->where('workspace_id', $lockedWorkspace->getKey())
                    ->lockForUpdate()
                    ->first();

                if (! $brand) {
                    $brand = WorkspaceBrand::query()->create([
                        'tenant_id' => $tenant->getKey(),
                        'workspace_id' => $lockedWorkspace->getKey(),
                        'revision' => 1,
                        'created_by' => $actor->getKey(),
                        'updated_by' => $actor->getKey(),
                    ]);
                }

                $latestRevision = (int) WorkspaceBrandAsset::query()
                    ->where('workspace_id', $lockedWorkspace->getKey())
                    ->where('variant', $variant)
                    ->max('revision');
                $revision = $latestRevision + 1;

                $stored = Storage::disk('local')->put($path, $image['contents']);

                if (! $stored) {
                    throw new RuntimeException('Workspace logo storage failed.');
                }

                $asset = WorkspaceBrandAsset::query()->create([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $lockedWorkspace->getKey(),
                    'variant' => $variant,
                    'revision' => $revision,
                    'disk' => 'local',
                    'path' => $path,
                    'mime_type' => $image['mime_type'],
                    'size_bytes' => $image['size_bytes'],
                    'sha256' => $image['sha256'],
                    'original_name' => mb_substr(basename($image['original_name']), 0, 255),
                    'width' => $image['width'],
                    'height' => $image['height'],
                    'created_by' => $actor->getKey(),
                ]);

                $logoField = match ($variant) {
                    'primary' => 'primary_logo_asset_id',
                    'light' => 'light_logo_asset_id',
                    'dark' => 'dark_logo_asset_id',
                    'symbol' => 'symbol_logo_asset_id',
                };

                $brand->forceFill([
                    $logoField => $asset->getKey(),
                    'revision' => (int) $brand->revision + 1,
                    'updated_by' => $actor->getKey(),
                ])->save();

                $this->audit->execute(
                    $tenant,
                    $lockedWorkspace,
                    $actor,
                    'workspace.brand.logo_uploaded',
                    (int) $asset->getKey(),
                    [
                        'variant' => $variant,
                        'mime_type' => $asset->mime_type,
                        'size_bytes' => $asset->size_bytes,
                    ],
                );

                return $asset;
            }, 3);
        } catch (Throwable $exception) {
            if ($stored) {
                Storage::disk('local')->delete($path);
            }

            throw $exception;
        }
    }

    /**
     * Validate actual image bytes and re-encode to strip metadata and reject polyglot uploads.
     *
     * @return array{contents:string,size_bytes:int,mime_type:string,extension:string,sha256:string,width:int,height:int,original_name:string}
     */
    private function reencode(UploadedFile $file): array
    {
        $realPath = $file->getRealPath();
        $size = $file->getSize();

        if (! $file->isValid() || ! is_string($realPath) || ! is_file($realPath)
            || ! is_int($size) || $size < 1 || $size > self::MAX_UPLOAD_BYTES) {
            throw ValidationException::withMessages([
                'file' => 'فایل لوگو نامعتبر است یا از اندازه مجاز بیشتر است.',
            ]);
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($realPath);
        $imageInfo = @getimagesize($realPath);

        if (! is_string($mime)
            || ! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)
            || ! is_array($imageInfo)
            || ($imageInfo['mime'] ?? null) !== $mime) {
            throw ValidationException::withMessages([
                'file' => 'فقط تصویر معتبر JPEG، PNG یا WebP پذیرفته می‌شود.',
            ]);
        }

        $width = (int) ($imageInfo[0] ?? 0);
        $height = (int) ($imageInfo[1] ?? 0);

        if ($width < 1 || $height < 1 || $width > self::MAX_EDGE || $height > self::MAX_EDGE
            || ($width * $height) > self::MAX_PIXELS) {
            throw ValidationException::withMessages([
                'file' => 'ابعاد تصویر از محدوده مجاز بیشتر است.',
            ]);
        }

        $sourceBytes = file_get_contents($realPath);

        if (! is_string($sourceBytes)) {
            throw ValidationException::withMessages([
                'file' => 'خواندن تصویر ناموفق بود.',
            ]);
        }

        $encoderAvailable = match ($mime) {
            'image/jpeg' => function_exists('imagejpeg'),
            'image/png' => function_exists('imagepng'),
            'image/webp' => function_exists('imagewebp'),
        };
        $gdAvailable = function_exists('imagecreatefromstring')
            && function_exists('imagecreatetruecolor')
            && function_exists('imagecopyresampled')
            && function_exists('imagealphablending')
            && function_exists('imagesavealpha')
            && $encoderAvailable;

        // Some supported PHP deployments do not ship GD. The bytes are still
        // accepted only after finfo + image-header + dimension validation,
        // restricted to inert raster formats, stored privately and streamed
        // with nosniff + a sandbox CSP. GD deployments additionally re-encode
        // files to strip metadata and normalize their dimensions.
        if (! $gdAvailable) {
            return [
                'contents' => $sourceBytes,
                'size_bytes' => strlen($sourceBytes),
                'mime_type' => $mime,
                'extension' => match ($mime) {
                    'image/jpeg' => 'jpg',
                    'image/png' => 'png',
                    'image/webp' => 'webp',
                },
                'sha256' => hash('sha256', $sourceBytes),
                'width' => $width,
                'height' => $height,
                'original_name' => $file->getClientOriginalName(),
            ];
        }

        $source = @imagecreatefromstring($sourceBytes);

        if ($source === false) {
            throw ValidationException::withMessages([
                'file' => 'ساختار تصویر قابل پردازش نیست.',
            ]);
        }

        $scale = min(1, self::MAX_OUTPUT_EDGE / max($width, $height));
        $targetWidth = max(1, (int) floor($width * $scale));
        $targetHeight = max(1, (int) floor($height * $scale));
        $canvas = imagecreatetruecolor($targetWidth, $targetHeight);

        if ($canvas === false) {
            imagedestroy($source);

            throw ValidationException::withMessages([
                'file' => 'ساخت تصویر خروجی ناموفق بود.',
            ]);
        }

        if ($mime !== 'image/jpeg') {
            imagealphablending($canvas, false);
            imagesavealpha($canvas, true);
            $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
            imagefilledrectangle($canvas, 0, 0, $targetWidth - 1, $targetHeight - 1, $transparent);
        } else {
            $white = imagecolorallocate($canvas, 255, 255, 255);
            imagefilledrectangle($canvas, 0, 0, $targetWidth - 1, $targetHeight - 1, $white);
        }

        $resampled = imagecopyresampled(
            $canvas,
            $source,
            0,
            0,
            0,
            0,
            $targetWidth,
            $targetHeight,
            $width,
            $height,
        );

        $temporaryPath = tempnam(sys_get_temp_dir(), 'lenya-brand-');

        try {
            if (! $resampled || ! is_string($temporaryPath)) {
                throw ValidationException::withMessages([
                    'file' => 'تبدیل تصویر ناموفق بود.',
                ]);
            }

            $encoded = match ($mime) {
                'image/jpeg' => imagejpeg($canvas, $temporaryPath, 88),
                'image/png' => imagepng($canvas, $temporaryPath, 6),
                'image/webp' => function_exists('imagewebp') && imagewebp($canvas, $temporaryPath, 85),
            };

            if (! $encoded) {
                throw ValidationException::withMessages([
                    'file' => 'قالب تصویر در این سرور پشتیبانی نمی‌شود.',
                ]);
            }

            $contents = file_get_contents($temporaryPath);
            $outputSize = filesize($temporaryPath);

            if (! is_string($contents) || ! is_int($outputSize)
                || $outputSize < 1 || $outputSize > self::MAX_UPLOAD_BYTES) {
                throw ValidationException::withMessages([
                    'file' => 'اندازه تصویر پردازش‌شده معتبر نیست.',
                ]);
            }

            return [
                'contents' => $contents,
                'size_bytes' => $outputSize,
                'mime_type' => $mime,
                'extension' => match ($mime) {
                    'image/jpeg' => 'jpg',
                    'image/png' => 'png',
                    'image/webp' => 'webp',
                },
                'sha256' => hash('sha256', $contents),
                'width' => $targetWidth,
                'height' => $targetHeight,
                'original_name' => $file->getClientOriginalName(),
            ];
        } finally {
            if (is_string($temporaryPath) && is_file($temporaryPath)) {
                @unlink($temporaryPath);
            }

            imagedestroy($canvas);
            imagedestroy($source);
        }
    }
}
