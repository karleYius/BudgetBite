<?php

namespace App\Services;

use App\Models\FoodListing;
use Aws\CommandInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class FoodImages
{
    public function url(?string $key): ?string
    {
        if (! $key || ! str_starts_with($key, 'food/')) {
            return null;
        }

        if (config('filesystems.food_images') === 's3') {
            $base = config('filesystems.disks.s3.url');

            return $base ? rtrim($base, '/').'/'.$key : null;
        }

        return Storage::disk(config('filesystems.food_images'))->url($key);
    }

    public function store(UploadedFile $file, int $stall): string
    {
        $disk = config('filesystems.food_images');
        if (app()->isProduction() && ($disk !== 's3' || ! config('filesystems.disks.s3.url'))) {
            throw ValidationException::withMessages(['image' => 'Food image storage is not configured.']);
        }

        try {
            $options = $disk === 's3' ? [
                'before_upload' => static function (CommandInterface $command): void {
                    unset($command['ACL']);
                },
            ] : [];
            $key = Storage::disk($disk)->putFileAs('food/'.$stall, $file, Str::uuid().'.'.$file->extension(), $options);
            if ($key !== false) {
                return $key;
            }
        } catch (Throwable) {
            // Storage errors can contain connection details.
        }

        throw ValidationException::withMessages(['image' => 'The image could not be uploaded. Try again.']);
    }

    public function removeUnused(?string $key, int $stall): void
    {
        if (! $key || ! str_starts_with($key, 'food/'.$stall.'/')) {
            return;
        }

        try {
            if (! FoodListing::withTrashed()->where('image_object_key', $key)->exists()) {
                Storage::disk(config('filesystems.food_images'))->delete($key);
            }
        } catch (Throwable) {
            logger()->warning('Food image cleanup failed.');
        }
    }
}
