<?php

namespace App\Actions;

use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class ProcessPropertyImage
{
    public function execute(UploadedFile $file): array
    {
        if (! function_exists('imagewebp') || ! function_exists('exif_read_data') || ! (imagetypes() & IMG_WEBP)) {
            abort(503, 'Image processing is unavailable.');
        }

        if (! $file->isValid() || $file->getSize() > config('property-media.max_kilobytes') * 1024) {
            throw ValidationException::withMessages(['image' => 'The image exceeds the upload limit or could not be uploaded.']);
        }
        $bytes = file_get_contents($file->getRealPath());
        $info = is_string($bytes) ? @getimagesizefromstring($bytes) : false;
        $mime = $file->getMimeType();

        if ($info === false || ! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)
            || $mime !== $info['mime'] || min($info[0], $info[1]) < 1
            || max($info[0], $info[1]) > config('property-media.max_dimension')
            || config('property-media.max_pixels') < $info[0] * $info[1]) {
            throw ValidationException::withMessages(['image' => 'Select a supported image within the dimension and pixel limits.']);
        }

        $jpegWarnings = $mime === 'image/jpeg' ? ini_set('gd.jpeg_ignore_warning', '0') : false;
        try {
            $image = @imagecreatefromstring($bytes);
        } finally {
            if ($jpegWarnings !== false) {
                ini_set('gd.jpeg_ignore_warning', $jpegWarnings);
            }
        }
        if (! $image || imagesx($image) !== $info[0] || imagesy($image) !== $info[1]) {
            throw ValidationException::withMessages(['image' => 'The image could not be decoded.']);
        }
        $orientation = $this->orientation($bytes, $mime);
        unset($bytes);

        $display = $this->orient($this->resize($image, config('property-media.display_dimension')), $orientation);
        $thumb = $this->orient($this->resize($image, config('property-media.thumbnail_dimension')), $orientation);

        return [
            'display' => $this->encode($display, 85), 'thumbnail' => $this->encode($thumb, 80),
            'width' => imagesx($display), 'height' => imagesy($display),
        ];
    }

    private function resize(GdImage $image, int $limit): GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $scale = min(1, $limit / max($width, $height));
        $target = imagecreatetruecolor(max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)));
        imagealphablending($target, false);
        imagesavealpha($target, true);
        imagecopyresampled($target, $image, 0, 0, 0, 0, imagesx($target), imagesy($target), $width, $height);

        return $target;
    }

    private function encode(GdImage $image, int $quality): string
    {
        ob_start();
        try {
            $ok = imagewebp($image, null, $quality);
            $bytes = ob_get_contents();
        } finally {
            ob_end_clean();
        }
        if (! $ok || ! is_string($bytes) || ! str_starts_with($bytes, 'RIFF') || substr($bytes, 8, 4) !== 'WEBP') {
            throw new RuntimeException('Image encoding failed.');
        }

        return $bytes;
    }

    private function orient(GdImage $image, int $orientation): GdImage
    {
        if (in_array($orientation, [2, 5, 7], true)) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        } elseif ($orientation === 4) {
            imageflip($image, IMG_FLIP_VERTICAL);
        }
        $angle = match ($orientation) {
            3 => 180, 5, 8 => 90, 6, 7 => -90, default => 0,
        };
        if ($angle === 0) {
            return $image;
        }
        $rotated = imagerotate($image, $angle, imagecolorallocatealpha($image, 0, 0, 0, 127));
        if ($rotated === false) {
            throw new RuntimeException('Image rotation failed.');
        }
        imagesavealpha($rotated, true);

        return $rotated;
    }

    private function orientation(string $bytes, string $mime): int
    {
        if ($mime === 'image/jpeg') {
            $stream = fopen('php://temp', 'w+b');
            try {
                fwrite($stream, $bytes);
                rewind($stream);
                $data = @exif_read_data($stream, 'IFD0');
            } finally {
                fclose($stream);
            }

            return (int) ($data['Orientation'] ?? 1);
        }

        $png = $mime === 'image/png';
        for ($offset = $png ? 8 : 12; $offset + 8 <= strlen($bytes);) {
            $length = unpack($png ? 'N' : 'V', substr($bytes, $offset + ($png ? 0 : 4), 4))[1];
            $type = substr($bytes, $offset + ($png ? 4 : 0), 4);
            $offset += 8;
            if ($length > strlen($bytes) - $offset) {
                break;
            }
            if ($type === ($png ? 'eXIf' : 'EXIF')) {
                return $this->tiffOrientation(substr($bytes, $offset, $length));
            }
            $offset += $length + ($png ? 4 : $length % 2);
        }

        return 1;
    }

    private function tiffOrientation(string $data): int
    {
        if (str_starts_with($data, "Exif\0\0")) {
            $data = substr($data, 6);
        }
        $order = substr($data, 0, 2);
        if (strlen($data) < 8 || ! in_array($order, ['II', 'MM'], true)) {
            return 1;
        }
        $short = $order === 'II' ? 'v' : 'n';
        $long = $order === 'II' ? 'V' : 'N';
        $offset = unpack($long, substr($data, 4, 4))[1];
        if ($offset < 8 || $offset + 2 > strlen($data)) {
            return 1;
        }
        $entries = unpack($short, substr($data, $offset, 2))[1];
        for ($position = $offset + 2; $entries-- > 0 && $position + 12 <= strlen($data); $position += 12) {
            $entry = unpack($short.'tag/'.$short.'type/'.$long.'count/'.$short.'value', substr($data, $position, 12));
            if ($entry['tag'] === 274 && $entry['type'] === 3 && $entry['count'] === 1) {
                return $entry['value'];
            }
        }

        return 1;
    }
}
