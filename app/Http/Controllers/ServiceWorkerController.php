<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\File;

/**
 * Serves the service worker from the site root (so its scope is "/") with the
 * current Vite build's asset list and a version hash baked in. A new deploy
 * changes the hash, which is what triggers the "New version available" prompt.
 */
class ServiceWorkerController extends Controller
{
    public function __invoke()
    {
        $manifestPath = public_path('build/manifest.json');
        $assets = [];
        $version = 'dev';

        if (File::exists($manifestPath) && ! File::exists(public_path('hot'))) {
            $manifest = json_decode(File::get($manifestPath), true) ?: [];
            foreach ($manifest as $key => $entry) {
                if (str_contains($key, 'html2pdf')) {
                    continue; // ~1 MB, only for "Download PDF" — fetched on demand, not precached
                }
                $assets[] = '/build/'.$entry['file'];
                foreach (array_merge($entry['css'] ?? [], $entry['assets'] ?? []) as $file) {
                    $assets[] = '/build/'.$file;
                }
            }
            $version = substr(md5(File::get($manifestPath).File::get(resource_path('sw/sw.js'))), 0, 12);
        }

        $script = strtr(File::get(resource_path('sw/sw.js')), [
            '__VERSION__' => $version,
            '__ASSETS__' => json_encode(array_values(array_unique($assets)), JSON_UNESCAPED_SLASHES),
        ]);

        return response($script, 200, [
            'Content-Type' => 'application/javascript; charset=utf-8',
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
            'Service-Worker-Allowed' => '/',
        ]);
    }
}
