<?php

namespace App\Console\Commands;

use App\Integrations\Storage\CloudinaryService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class UploadFoodsToCloudinary extends Command
{
    protected $signature = 'trovjet:upload-foods';

    protected $description = 'Upload public/foods/white-bg images to Cloudinary and update cloudinary_food_images.json';

    public function handle(CloudinaryService $cloudinary): int
    {
        $directory = public_path('foods/white-bg');

        if (! File::isDirectory($directory)) {
            $this->error("Missing directory: {$directory}");

            return self::FAILURE;
        }

        $folder = (string) config('trovjet.cloudinary.food_folder', 'image_food24kh/foods/white-bg');
        $files = collect(File::files($directory))
            ->filter(static fn (\SplFileInfo $file): bool => in_array(
                strtolower($file->getExtension()),
                ['png', 'jpg', 'jpeg', 'webp'],
                true
            ))
            ->sortBy(static fn (\SplFileInfo $file): string => $file->getFilename());

        $mapping = [];

        foreach ($files as $file) {
            $filename = $file->getFilename();
            $basename = pathinfo($filename, PATHINFO_FILENAME);
            $publicId = "{$folder}/{$basename}";

            $this->info("Uploading {$filename} -> {$publicId}");
            $secureUrl = $cloudinary->uploadImage($file->getPathname(), $publicId);

            $mapping[$filename] = $secureUrl;
            $mapping["/foods/white-bg/{$filename}"] = $secureUrl;
        }

        $target = database_path('seeders/data/cloudinary_food_images.json');
        File::ensureDirectoryExists(dirname($target));
        File::put($target, json_encode($mapping, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL);

        $this->info('Wrote '.(count($mapping) / 2)." assets to {$target}");

        return self::SUCCESS;
    }
}
