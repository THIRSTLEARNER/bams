<?php

namespace App\Http\Controllers;

use Symfony\Component\Mime\MimeTypes;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AssetController extends Controller
{
    public function show(string $path): BinaryFileResponse
    {
        return $this->serve(base_path('assets' . DIRECTORY_SEPARATOR . $path));
    }

    public function favicon(): BinaryFileResponse
    {
        return $this->serve(base_path('favicon.svg'));
    }

    private function serve(string $path): BinaryFileResponse
    {
        $assetRoot = realpath(base_path('assets'));
        $resolvedPath = realpath($path);
        $faviconPath = realpath(base_path('favicon.svg'));

        if (
            $resolvedPath === false
            || !is_file($resolvedPath)
            || ($resolvedPath !== $faviconPath && (
                $assetRoot === false
                || !str_starts_with($resolvedPath, $assetRoot . DIRECTORY_SEPARATOR)
                || !in_array(strtolower(pathinfo($resolvedPath, PATHINFO_EXTENSION)), [
                    'css', 'ico', 'jpg', 'jpeg', 'js', 'mp4', 'png', 'svg', 'webp', 'webm', 'woff', 'woff2',
                ], true)
            ))
        ) {
            abort(404);
        }

        $extension = strtolower(pathinfo($resolvedPath, PATHINFO_EXTENSION));
        $mimeTypes = MimeTypes::getDefault()->getMimeTypes($extension);
        $contentType = match ($extension) {
            'mp4' => 'video/mp4',
            'webm' => 'video/webm',
            default => $mimeTypes[0] ?? 'application/octet-stream',
        };

        return response()->file($resolvedPath, [
            'Cache-Control' => 'public, max-age=3600',
            'Content-Type' => $contentType,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}